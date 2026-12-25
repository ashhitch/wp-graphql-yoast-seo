<?php
/**
 * Helper functions for the plugin
 *
 * @package WP_Graphql_YOAST_SEO
 */

if (!defined('ABSPATH')) {
    exit();
}

use WPGraphQL\AppContext;

/**
 * Format string for GraphQL.
 *
 * @param string $string String to format.
 * @return string|null
 */
function wp_gql_seo_format_string($string)
{
    return isset($string) ? html_entity_decode(trim($string)) : null;
}

/**
 * Replace variables in string.
 *
 * @param string $string String with variables.
 * @param array  $args   Optional additional arguments (e.g. post_type) for variable replacement.
 * @return string|null
 */
function wp_gql_seo_replace_vars($string, $args = [])
{
    static $objects = null;
    if (null === $objects) {
        // Merge registered post types and taxonomies together and pass them through.
        $objects = array_merge(get_post_types(), get_taxonomies());
    }
    $replace_args = !empty($args) && is_array($args) ? array_merge($objects, $args) : $objects;
    return isset($string) ? wpseo_replace_vars($string, $replace_args) : null;
}

/**
 * Ensure the global main query is set up for a custom taxonomy term.
 *
 * WPGraphQL's Term::setup() only re-parses $wp_query for 'category' and 'post_tag'.
 * For custom taxonomies, conditional flags from an ancestor or previous node (such as
 * is_singular or is_attachment) would otherwise remain set on $wp_query while Yoast
 * builds the term's presentation.
 *
 * The caller's main query is preserved by swapping in a fresh WP_Query rather
 * than mutating the shared object: WPGraphQL's Term::tear_down() only restores
 * $wp_query on versions with node-scoped restoration, so mutations would leak
 * into a surrounding template loop when graphql() runs inside one.
 * Call wp_gql_seo_restore_term_query() once the term's meta has been built.
 *
 * @param int    $term_id       The term ID.
 * @param string $taxonomy_name Optional taxonomy name.
 * @return void
 */
function wp_gql_seo_setup_term_query($term_id, $taxonomy_name = '')
{
    global $wp_query;

    if (!($wp_query instanceof \WP_Query)) {
        return;
    }

    $term_obj = !empty($taxonomy_name) ? get_term((int) $term_id, $taxonomy_name) : get_term((int) $term_id);
    if (!($term_obj instanceof \WP_Term)) {
        return;
    }

    if (in_array($term_obj->taxonomy, ['category', 'post_tag'], true)) {
        return;
    }

    // Preserve the caller's query and post globals (only once, so nested calls
    // still restore the outermost originals); parse_query() below only ever
    // mutates the swapped-in query object.
    if (!isset($GLOBALS['wp_gql_seo_preserved_query'])) {
        $GLOBALS['wp_gql_seo_preserved_query'] = $wp_query;
        $GLOBALS['wp_gql_seo_preserved_post'] = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
    }
    $wp_query = new \WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

    // Mirrors WPGraphQL's Term::setup(): get_post(0) resolves to the current
    // global $post (or null), keeping $post populated during meta building.
    $GLOBALS['post'] = get_post(0); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

    // parse_query() sets the conditional flags (is_tax etc.) Yoast reads while
    // building the term presentation; no posts are fetched, so $wp_query->posts
    // stays empty by design.
    $taxonomy_obj = get_taxonomy($term_obj->taxonomy);
    if ($taxonomy_obj && !empty($taxonomy_obj->query_var)) {
        $wp_query->parse_query([
            $taxonomy_obj->query_var => $term_obj->slug,
        ]);
    } else {
        $wp_query->parse_query([
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
            'tax_query' => [
                [
                    'taxonomy' => $term_obj->taxonomy,
                    'field' => 'term_id',
                    'terms' => (int) $term_obj->term_id,
                ],
            ],
        ]);
    }

    $wp_query->queried_object = $term_obj;
    $wp_query->queried_object_id = (int) $term_obj->term_id;
}

/**
 * Restore the query and post globals preserved by wp_gql_seo_setup_term_query().
 *
 * Must be called after the term's Yoast meta has been built; lazy SEO field
 * resolvers operate on that built meta and do not need the term query to
 * remain in place.
 *
 * @return void
 */
function wp_gql_seo_restore_term_query()
{
    if (!isset($GLOBALS['wp_gql_seo_preserved_query'])) {
        return;
    }

    $GLOBALS['wp_query'] = $GLOBALS['wp_gql_seo_preserved_query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
    $GLOBALS['post'] = $GLOBALS['wp_gql_seo_preserved_post']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

    unset($GLOBALS['wp_gql_seo_preserved_query'], $GLOBALS['wp_gql_seo_preserved_post']);
}

/**
 * Get OG image ID from Yoast SEO.
 *
 * @param array $images Array of images from Yoast SEO.
 * @return string|null
 */
function wp_gql_seo_get_og_image($images)
{
    if (empty($images)) {
        return __return_empty_string();
    }

    $image = reset($images);

    if (empty($image)) {
        return __return_empty_string();
    }

    if (!isset($image['url'])) {
        return __return_empty_string();
    }
    // Remove image sizes from url
    $url = preg_replace('/(.*)-\d+x\d+\.(jpg|png|gif)$/', '$1.$2', $image['url']);
    // If the image is equal as the original and the original has an id, return this ID
    if (isset($image['id']) && $url === $image['url']) {
        return $image['id'];
    }
    return wp_gql_seo_attachment_url_to_postid($url);
}

/**
 * Normalize field key names for GraphQL.
 *
 * @param string $field_key Field key to normalize.
 * @return string
 */
function wp_gql_seo_get_field_key($field_key)
{
    $field_key = lcfirst(preg_replace('/[^a-zA-Z0-9 \-]/', ' ', $field_key));
    $field_key = lcfirst(str_replace('_', ' ', ucwords($field_key, '_')));
    $field_key = lcfirst(str_replace('-', ' ', ucwords($field_key, '_')));
    $field_key = lcfirst(str_replace(' ', '', ucwords($field_key, ' ')));

    return $field_key;
}

/**
 * Generate cache key for attachment URL.
 * Only declare if not already defined (e.g., by VIP platform).
 *
 * @param string $url URL to generate cache key for.
 * @return string
 */
if (!function_exists('wpcom_vip_attachment_cache_key')) {
    function wpcom_vip_attachment_cache_key($url)
    {
        return 'wpcom_vip_attachment_url_post_id_' . md5($url);
    }
}

/**
 * Get post ID from attachment URL with caching.
 * Only declare if not already defined (e.g., by VIP platform).
 *
 * @param string $url URL to get post ID for.
 * @return int|null
 */
if (!function_exists('wpcom_vip_attachment_url_to_postid')) {
    function wpcom_vip_attachment_url_to_postid($url)
    {
        $cache_key = wpcom_vip_attachment_cache_key($url);
        $id = wp_cache_get($cache_key);
        if (false === $id) {
            $id = attachment_url_to_postid($url); // phpcs:ignore
            if (empty($id)) {
                wp_cache_set(
                    $cache_key,
                    'not_found',
                    'default',
                    12 * HOUR_IN_SECONDS + mt_rand(0, 4 * HOUR_IN_SECONDS) // phpcs:ignore
                );
                $id = null; // Set $id to null instead of false
            } else {
                wp_cache_set(
                    $cache_key,
                    $id,
                    'default',
                    24 * HOUR_IN_SECONDS + mt_rand(0, 12 * HOUR_IN_SECONDS) // phpcs:ignore
                );
            }
        } elseif ('not_found' === $id) {
            return false;
        }

        return $id;
    }
}

/**
 * Wrapper for wpcom_vip_attachment_url_to_postid that returns null instead of false.
 * This is needed for GraphQL compatibility - fixes
 * "Cannot return null for non-nullable field 'MediaItem.id'" errors.
 *
 * @see https://github.com/ashhitch/wp-graphql-yoast-seo/issues/132
 * @param string $url URL to get post ID for.
 * @return int|null
 */
function wp_gql_seo_attachment_url_to_postid($url)
{
    static $memo = [];
    if (!array_key_exists($url, $memo)) {
        $id = wpcom_vip_attachment_url_to_postid($url);
        $memo[$url] = false === $id || empty($id) ? null : $id;
    }
    return $memo[$url];
}

/**
 * Build content types data array for GraphQL schema.
 *
 * @param array $types Post types.
 * @return array
 */
function wp_gql_seo_build_content_types($types)
{
    $carry = [];
    foreach ($types as $type) {
        $post_type_object = get_post_type_object($type);
        if ($post_type_object->graphql_single_name) {
            $carry[wp_gql_seo_get_field_key($post_type_object->graphql_single_name)] = ['type' => 'SEOContentType'];
        }
    }
    return $carry;
}

/**
 * Build taxonomy types data array for GraphQL schema.
 *
 * @param array $taxonomies Taxonomies.
 * @return array
 */
function wp_gql_seo_build_taxonomy_types($taxonomies)
{
    $carry = [];
    foreach ($taxonomies as $taxonomy) {
        $taxonomy_object = get_taxonomy($taxonomy);
        if ($taxonomy_object->graphql_single_name) {
            $carry[wp_gql_seo_get_field_key($taxonomy_object->graphql_single_name)] = ['type' => 'SEOTaxonomyType'];
        }
    }
    return $carry;
}

/**
 * Get full head content from Yoast SEO.
 *
 * Delegates to wp_gql_seo_get_head_obj to avoid calling get_head() twice
 * when both fullHead and head are requested for the same meta object.
 *
 * @param \Yoast\WP\SEO\Surfaces\Values\Meta|bool $metaForPost Meta object.
 * @return string
 */
function wp_gql_seo_get_full_head($metaForPost)
{
    return wp_gql_seo_get_head_obj($metaForPost)['html'];
}

/**
 * Get structured head (html + json) from Yoast SEO.
 *
 * @param \Yoast\WP\SEO\Surfaces\Values\Meta|bool $metaForPost Meta object.
 * @return array
 */
function wp_gql_seo_get_head_obj($metaForPost)
{
    static $memo = [];
    if ($metaForPost !== false) {
        $key = spl_object_hash($metaForPost);
        if (!isset($memo[$key])) {
            $head = $metaForPost->get_head();
            $html = is_string($head) ? $head : $head->html;
            $json = is_object($head) && isset($head->json) ? $head->json : [];

            // Keep the meta object referenced so its hash cannot be reused.
            $memo[$key] = [
                'meta' => $metaForPost,
                'data' => [
                    'html' => $html,
                    'json' => wp_json_encode($json, JSON_UNESCAPED_SLASHES),
                ],
            ];
        }
        return $memo[$key]['data'];
    }

    return [
        'html' => '',
        'json' => wp_json_encode([], JSON_UNESCAPED_SLASHES),
    ];
}

/**
 * Safely read a property from a Yoast Indexable (or any object/array).
 *
 * @param mixed  $indexable The indexable object (or null/false).
 * @param string $key       The property key.
 * @return mixed|null
 */
function wp_gql_seo_indexable_prop($indexable, $key)
{
    if (!is_object($indexable) || !isset($indexable->{$key})) {
        return null;
    }

    return $indexable->{$key};
}

/**
 * Build the SEOAnalysis data array from an Indexable.
 *
 * @param mixed $indexable The indexable object (or null/false).
 * @return array
 */
function wp_gql_seo_build_analysis($indexable)
{
    if (!is_object($indexable)) {
        return [
            'keywordScore' => null,
            'readabilityScore' => null,
            'inclusiveLanguageScore' => null,
            'linkCount' => null,
            'incomingLinkCount' => null,
        ];
    }

    return [
        'keywordScore' => isset($indexable->primary_focus_keyword_score)
            ? (int) $indexable->primary_focus_keyword_score
            : null,
        'readabilityScore' => isset($indexable->readability_score) ? (int) $indexable->readability_score : null,
        'inclusiveLanguageScore' => isset($indexable->inclusive_language_score)
            ? (int) $indexable->inclusive_language_score
            : null,
        'linkCount' => isset($indexable->link_count) ? (int) $indexable->link_count : null,
        'incomingLinkCount' => isset($indexable->incoming_link_count) ? (int) $indexable->incoming_link_count : null,
    ];
}

/**
 * Build the SEORobots data array from Yoast robots array and Indexable.
 *
 * @param array $robots   The robots array from Meta (index/follow keys).
 * @param mixed $indexable The indexable object (or null/false).
 * @return array
 */
function wp_gql_seo_build_robots($robots, $indexable)
{
    return [
        'noindex' => isset($robots['index']) ? wp_gql_seo_format_string($robots['index']) : null,
        'nofollow' => isset($robots['follow']) ? wp_gql_seo_format_string($robots['follow']) : null,
        'noarchive' => boolval(wp_gql_seo_indexable_prop($indexable, 'is_robots_noarchive')),
        'noimageindex' => boolval(wp_gql_seo_indexable_prop($indexable, 'is_robots_noimageindex')),
        'nosnippet' => boolval(wp_gql_seo_indexable_prop($indexable, 'is_robots_nosnippet')),
    ];
}

/**
 * Build the Premium social archive data from Yoast SEO Premium options.
 *
 * Returns null for title/description and null for image when the Premium
 * option keys are absent (graceful free-tier fallback).
 *
 * @param string     $option_prefix The option prefix (e.g. 'ptarchive-post', 'tax-category', 'author-wpseo', 'archive-wpseo').
 * @param array      $all           All Yoast SEO options.
 * @param AppContext $context       The GraphQL AppContext for deferred image loading.
 * @param array      $replace_args  Optional additional arguments for variable replacement.
 * @return array
 */
function wp_gql_seo_get_premium_social($option_prefix, $all, $context, $replace_args = [])
{
    $title_key = 'social-title-' . $option_prefix;
    $desc_key = 'social-description-' . $option_prefix;
    $image_id_key = 'social-image-id-' . $option_prefix;

    $has_premium = isset($all[$title_key]) || isset($all[$desc_key]) || isset($all[$image_id_key]);

    if (!$has_premium) {
        return [
            'title' => null,
            'description' => null,
            'image' => null,
        ];
    }

    return [
        'title' => wp_gql_seo_format_string(wp_gql_seo_replace_vars($all[$title_key] ?? null, $replace_args)),
        'description' => wp_gql_seo_format_string(wp_gql_seo_replace_vars($all[$desc_key] ?? null, $replace_args)),
        'image' => $context->get_loader('post')->load_deferred(absint($all[$image_id_key] ?? 0)),
    ];
}

/**
 * Build content type data for GraphQL schema.
 *
 * @param array      $types   Post types.
 * @param array      $all     All Yoast SEO options.
 * @param AppContext $context The GraphQL AppContext for deferred image loading.
 * @return array
 */
function wp_gql_seo_build_content_type_data($types, $all, $context)
{
    $carry = [];

    // Validate input parameters
    if (!is_array($types) || empty($types) || !is_array($all) || empty($all)) {
        return $carry;
    }

    foreach ($types as $type) {
        $post_type_object = get_post_type_object($type);

        // Validate post type object
        if (!$post_type_object || !$post_type_object->graphql_single_name) {
            continue;
        }

        $tag = wp_gql_seo_get_field_key($post_type_object->graphql_single_name);

        $meta_cache = false;
        $get_meta = function () use ($type, &$meta_cache) {
            if (false === $meta_cache) {
                $meta_cache = ['v' => YoastSEO()->meta->for_post_type_archive($type)];
            }
            return $meta_cache['v'];
        };

        $replace_args = ['post_type' => $type];

        $carry[$tag] = [
            'title' => wp_gql_seo_format_string(wp_gql_seo_replace_vars($all['title-' . $type] ?? null, $replace_args)),
            'metaDesc' => wp_gql_seo_format_string(
                wp_gql_seo_replace_vars($all['metadesc-' . $type] ?? null, $replace_args)
            ),
            'metaRobotsNoindex' => boolval($all['noindex-' . $type] ?? false),
            'schemaType' => $all['schema-page-type-' . $type] ?? null,
            'articleType' => $all['schema-article-type-' . $type] ?? null,
            'schema' => function () use ($get_meta) {
                return [
                    'raw' => function () use ($get_meta) {
                        $meta = $get_meta();
                        return !empty($meta) && !empty($meta->schema)
                            ? wp_json_encode($meta->schema, JSON_UNESCAPED_SLASHES)
                            : null;
                    },
                ];
            },
            'archive' => function () use ($get_meta, $post_type_object, $type, $all, $context, $replace_args) {
                $meta = $get_meta();
                return [
                    'hasArchive' => boolval($post_type_object->has_archive),
                    'archiveLink' => apply_filters('wp_gql_seo_archive_link', get_post_type_archive_link($type), $type),
                    'title' => wp_gql_seo_format_string($meta !== false ? $meta->title : null),
                    'metaDesc' => wp_gql_seo_format_string($all['metadesc-ptarchive-' . $type] ?? null),
                    'metaRobotsNoindex' =>
                        $meta !== false && !empty($meta->robots['index']) && $meta->robots['index'] === 'index'
                            ? false
                            : true,
                    'metaRobotsNofollow' =>
                        $meta !== false && !empty($meta->robots['follow']) && $meta->robots['follow'] === 'follow'
                            ? false
                            : true,
                    'metaRobotsIndex' => $meta !== false ? ($meta->robots['index'] ?? 'noindex') : 'noindex',
                    'metaRobotsFollow' => $meta !== false ? ($meta->robots['follow'] ?? 'nofollow') : 'nofollow',
                    'breadcrumbTitle' => wp_gql_seo_format_string($all['bctitle-ptarchive-' . $type] ?? null),
                    'fullHead' => function () use ($meta) {
                        return wp_gql_seo_get_full_head($meta);
                    },
                    'head' => function () use ($meta) {
                        return wp_gql_seo_get_head_obj($meta);
                    },
                    'social' => wp_gql_seo_get_premium_social('ptarchive-' . $type, $all, $context, $replace_args),
                ];
            },
        ];
    }

    return $carry;
}

/**
 * Build taxonomy data for GraphQL schema.
 *
 * @param array      $taxonomies Taxonomies.
 * @param array      $all        All Yoast SEO options.
 * @param AppContext $context    The GraphQL AppContext for deferred image loading.
 * @return array
 */
function wp_gql_seo_build_taxonomy_data($taxonomies, $all, $context)
{
    $carry = [];

    // Validate input parameters
    if (!is_array($taxonomies) || empty($taxonomies) || !is_array($all) || empty($all)) {
        return $carry;
    }

    foreach ($taxonomies as $taxonomy) {
        $taxonomy_object = get_taxonomy($taxonomy);

        // Validate taxonomy object
        if (!$taxonomy_object || !$taxonomy_object->graphql_single_name) {
            continue;
        }

        $tag = wp_gql_seo_get_field_key($taxonomy_object->graphql_single_name);
        $carry[$tag] = [
            'archive' => [
                'title' => wp_gql_seo_format_string(wp_gql_seo_replace_vars($all['title-tax-' . $taxonomy] ?? null)),
                'metaDesc' => wp_gql_seo_format_string(
                    wp_gql_seo_replace_vars($all['metadesc-tax-' . $taxonomy] ?? null)
                ),
                'metaRobotsNoindex' => boolval($all['noindex-tax-' . $taxonomy] ?? false),
                'social' => wp_gql_seo_get_premium_social('tax-' . $taxonomy, $all, $context),
            ],
        ];
    }

    return $carry;
}

/**
 * Request one of Yoast's schema aggregator REST endpoints internally.
 *
 * Going through the REST route keeps Yoast's own validation, noindex checks and
 * caching. Yoast changes the post and query globals while it collects schema, so
 * it is given a throwaway query and the caller's globals are always put back.
 *
 * @param string $path Path below `/yoast/v1/schema-aggregator/`.
 * @return WP_REST_Response
 */
function wp_gql_seo_request_schema_aggregator($path)
{
    $names = [
        'wp_query',
        'post',
        'id',
        'authordata',
        'currentday',
        'currentmonth',
        'page',
        'pages',
        'multipage',
        'more',
        'numpages',
    ];

    $saved = [];
    foreach ($names as $name) {
        if (array_key_exists($name, $GLOBALS)) {
            $saved[$name] = $GLOBALS[$name];
        }
    }

    try {
        $GLOBALS['wp_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        return rest_do_request(new WP_REST_Request('GET', '/yoast/v1/schema-aggregator/' . $path));
    } finally {
        foreach ($names as $name) {
            if (array_key_exists($name, $saved)) {
                $GLOBALS[$name] = $saved[$name]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            } else {
                unset($GLOBALS[$name]);
            }
        }
    }
}

/**
 * Get the post type and page number from a schema map URL.
 *
 * Matches on the REST route rather than the URL structure, so it works with pretty
 * and plain permalinks and with a filtered REST prefix.
 *
 * @param string $url The URL.
 * @return array|null Array with `post_type` and `page`, or null if the URL is not a schema page.
 */
function wp_gql_seo_parse_schema_aggregation_url($url)
{
    $pattern = '~schema-aggregator/get-schema/([a-z0-9_-]+)(?:/(\d+))?(?:[/?&#]|$)~';
    if (!preg_match($pattern, rawurldecode($url), $matches)) {
        return null;
    }

    return [
        'post_type' => $matches[1],
        'page' => !empty($matches[2]) ? (int) $matches[2] : 1,
    ];
}

/**
 * Get the pages of aggregated schema listed in Yoast's schema map.
 *
 * @param \WPGraphQL\AppContext $context The GraphQL AppContext, used to cache per request.
 * @return array
 * @throws \GraphQL\Error\UserError If the schema map cannot be read.
 */
function wp_gql_seo_get_schema_aggregation_map($context)
{
    // Holding the context, not its hash, means a later request can't match a reused ID.
    static $cached_context = null;
    static $map = null;

    if ($cached_context !== $context) {
        $cached_context = $context;
        // Stays false if reading fails, so aliases don't repeat a failing request.
        $map = false;
        $map = wp_gql_seo_read_schema_aggregation_map();
    }

    if (false === $map) {
        throw new \GraphQL\Error\UserError(
            esc_html__('The Yoast SEO schema map could not be read.', 'wp-graphql-yoast-seo')
        );
    }

    return $map;
}

/**
 * Read and parse Yoast's schema map, leaving out post types that aren't in GraphQL.
 *
 * @return array|false The map entries, or false if the map cannot be read.
 */
function wp_gql_seo_read_schema_aggregation_map()
{
    $response = wp_gql_seo_request_schema_aggregator('get-xml');
    $xml = $response->get_data();
    $loaded = false;

    if (!$response->is_error() && is_string($xml) && '' !== $xml && class_exists('DOMDocument')) {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
    }

    if (!$loaded) {
        return false;
    }

    $allowed_post_types = \WPGraphQL::get_allowed_post_types();
    $entries = [];

    foreach ($document->getElementsByTagName('url') as $node) {
        $loc = $node->getElementsByTagName('loc')->item(0);
        $lastmod = $node->getElementsByTagName('lastmod')->item(0);
        $url = $loc ? trim($loc->textContent) : '';
        $parsed = wp_gql_seo_parse_schema_aggregation_url($url);

        if (null === $parsed || !in_array($parsed['post_type'], $allowed_post_types, true)) {
            continue;
        }

        $entries[] = [
            'contentType' => $parsed['post_type'],
            'page' => $parsed['page'],
            'url' => $url,
            'lastModified' => $lastmod ? trim($lastmod->textContent) : null,
        ];
    }

    return $entries;
}

/**
 * Get a page of Yoast's aggregated schema as JSON.
 *
 * @param string                $post_type Post type name.
 * @param int                   $page      Page number, starting at 1.
 * @param \WPGraphQL\AppContext $context   The GraphQL AppContext, used to cache per request.
 * @return string|null JSON, or null if Yoast excludes the post type from search results.
 * @throws \GraphQL\Error\UserError If the page is invalid, too many pages are requested or Yoast fails.
 */
function wp_gql_seo_get_schema_aggregation_raw($post_type, $page, $context)
{
    static $cached_context = null;
    static $results = [];

    if ($page < 1) {
        throw new \GraphQL\Error\UserError(
            esc_html__('The schema aggregation page must be 1 or higher.', 'wp-graphql-yoast-seo')
        );
    }

    if ($cached_context !== $context) {
        $cached_context = $context;
        $results = [];
    }

    $key = $post_type . '/' . $page;

    if (!array_key_exists($key, $results)) {
        /**
         * Filters how many different pages of aggregated schema one GraphQL request can
         * read. Each page can hold schema for up to 1000 posts, so aliases add up quickly.
         *
         * @param int $max_pages Maximum number of pages. Default 5.
         */
        $max_pages = (int) apply_filters('wp_gql_seo_schema_aggregation_max_pages', 5);

        if (count($results) >= $max_pages) {
            throw new \GraphQL\Error\UserError(
                sprintf(
                    /* translators: %d: maximum number of pages. */
                    esc_html__('A request can read at most %d pages of aggregated schema.', 'wp-graphql-yoast-seo'),
                    (int) $max_pages
                )
            );
        }

        // Stays false if generation fails, so aliases don't repeat a failing request.
        $results[$key] = false;
        $response = wp_gql_seo_request_schema_aggregator('get-schema/' . $key);

        if (!$response->is_error()) {
            $results[$key] = wp_json_encode($response->get_data(), JSON_UNESCAPED_SLASHES);
        } elseif ('wpseo_post_type_not_indexable' === $response->as_error()->get_error_code()) {
            $results[$key] = null;
        }
    }

    if (false === $results[$key]) {
        throw new \GraphQL\Error\UserError(
            esc_html__('The Yoast SEO aggregated schema could not be generated.', 'wp-graphql-yoast-seo')
        );
    }

    return $results[$key];
}

/**
 * Normalize a directory path so that paths can be compared.
 *
 * @param string $directory The directory.
 * @return string The path with forward slashes and a trailing slash.
 */
function wp_gql_seo_normalize_directory($directory)
{
    return trailingslashit(wp_normalize_path($directory));
}

/**
 * List the directories that can hold the site's llms.txt file.
 *
 * Yoast uses get_home_path(), or the document root if that isn't writable. The former
 * relies on the running script being in wp-admin when the home and site URLs differ,
 * so the home directory is worked out from the URLs here instead.
 *
 * A directory is trusted if a llms.txt file in it is served at this site's home URL.
 * In any other directory the file could belong to a different site.
 *
 * @param string $home          The home URL.
 * @param string $siteurl       The site URL.
 * @param string $abspath       The WordPress directory.
 * @param string $document_root The server's document root, or an empty string.
 * @return array Map of directory => whether it is trusted, in order of preference.
 */
function wp_gql_seo_get_llms_txt_directories($home, $siteurl, $abspath, $document_root)
{
    $home = untrailingslashit(set_url_scheme($home, 'http'));
    $siteurl = untrailingslashit(set_url_scheme($siteurl, 'http'));
    $abspath = wp_gql_seo_normalize_directory($abspath);
    $directories = [];

    if (0 === strcasecmp($home, $siteurl)) {
        $directories[$abspath] = true;
    } elseif (0 === stripos($siteurl, $home . '/')) {
        // WordPress is in its own directory, e.g. example.com and example.com/wp.
        $sub_path = trailingslashit(substr($siteurl, strlen($home)));
        if (strtolower(substr($abspath, -strlen($sub_path))) === strtolower($sub_path)) {
            $directories[trailingslashit(substr($abspath, 0, -strlen($sub_path)))] = true;
        }
    }

    if ('' !== $document_root) {
        $document_root = wp_gql_seo_normalize_directory($document_root);
        $home_path = trim((string) wp_parse_url($home, PHP_URL_PATH), '/');
        $directories[$document_root] = !empty($directories[$document_root]) || '' === $home_path;
    }

    if (!isset($directories[$abspath])) {
        $directories[$abspath] = false;
    }

    return $directories;
}

/**
 * Find the site's llms.txt file and read it.
 *
 * @param array  $directories Map of directory => whether it is trusted.
 * @param string $hash        MD5 hash of the file Yoast last wrote for this site, or an empty string.
 * @return string|null The file Yoast wrote, else a file in a trusted directory, else null.
 */
function wp_gql_seo_find_llms_txt(array $directories, $hash)
{
    $fallback = null;

    foreach ($directories as $directory => $trusted) {
        $file = $directory . 'llms.txt';

        // Directories outside open_basedir raise a warning, which would end up in the response.
        // phpcs:disable Generic.PHP.NoSilencedErrors, WordPressVIPMinimum.Performance.FetchingRemoteData
        $content = @is_file($file) ? @file_get_contents($file) : false;
        // phpcs:enable

        if (false === $content) {
            continue;
        }

        if ('' !== $hash && md5($content) === $hash) {
            return $content;
        }

        if ($trusted && null === $fallback) {
            $fallback = $content;
        }
    }

    return $fallback;
}

/**
 * Get the content of the site's llms.txt file.
 *
 * @return string|null
 */
function wp_gql_seo_get_llms_txt_content()
{
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- A server path, used as Yoast does.
    $document_root = !empty($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : '';
    $candidates = wp_gql_seo_get_llms_txt_directories(
        get_option('home'),
        get_option('siteurl'),
        ABSPATH,
        $document_root
    );

    $directories = [];
    foreach ($candidates as $candidate => $trusted) {
        // Yoast's own filter for the directory it writes the file to.
        $directory = apply_filters('wpseo_llmstxt_filesystem_path', $candidate);
        if (!is_string($directory) || '' === $directory) {
            continue;
        }

        // A directory set through the filter was chosen for this site.
        $directory = wp_gql_seo_normalize_directory($directory);
        $trusted = $trusted || $directory !== $candidate;

        // Sites in a network share these directories, so only the hash tells their files apart.
        $directories[$directory] = !is_multisite() && ($trusted || !empty($directories[$directory]));
    }

    // Matches Populate_File_Command_Handler::CONTENT_HASH_OPTION in Yoast.
    $content = wp_gql_seo_find_llms_txt($directories, (string) get_option('wpseo_llms_txt_content_hash', ''));
    if (null === $content) {
        return null;
    }

    // Yoast starts the file with a byte order mark, which is only useful in a file.
    if (0 === strpos($content, "\xEF\xBB\xBF")) {
        $content = substr($content, 3);
    }

    // Invalid UTF-8 can't be encoded as JSON and would break the whole response, so drop it.
    if (!preg_match('//u', $content)) {
        $content = htmlspecialchars_decode(
            htmlspecialchars($content, ENT_NOQUOTES | ENT_IGNORE, 'UTF-8'),
            ENT_NOQUOTES
        );
    }

    return $content;
}

/**
 * Build the publishing policy pages for GraphQL schema.
 *
 * @param array      $all     All Yoast SEO options.
 * @param AppContext $context The GraphQL AppContext for deferred loading.
 * @return array Map of field name => closure that loads the page.
 */
function wp_gql_seo_build_schema_policies($all, $context)
{
    $options = [
        'publishingPrinciples' => 'publishing_principles_id',
        'ownershipFundingInfo' => 'ownership_funding_info_id',
        'actionableFeedback' => 'actionable_feedback_policy_id',
        'corrections' => 'corrections_policy_id',
        'ethics' => 'ethics_policy_id',
        'diversity' => 'diversity_policy_id',
        'diversityStaffingReport' => 'diversity_staffing_report_id',
    ];

    $policies = [];
    foreach ($options as $field => $option) {
        $post_id = absint($all[$option] ?? 0);
        $policies[$field] = function () use ($post_id, $context) {
            return wp_gql_seo_load_public_post($post_id, $context);
        };
    }

    return $policies;
}

/**
 * Load a post for GraphQL, only if everyone can read it.
 *
 * Yoast leaves out policy pages that are unpublished or password protected, so they are
 * left out here for every user, including those who could otherwise read them. WPGraphQL's
 * loader doesn't check that the post type is exposed, so that is checked as well.
 *
 * @param int        $post_id The post ID, or 0 for none.
 * @param AppContext $context The GraphQL AppContext for deferred loading.
 * @return \GraphQL\Deferred|null
 */
function wp_gql_seo_load_public_post($post_id, $context)
{
    // get_post(0) returns the current post.
    $post = $post_id ? get_post($post_id) : null;

    if (
        !$post ||
        'publish' !== $post->post_status ||
        '' !== $post->post_password ||
        !in_array($post->post_type, \WPGraphQL::get_allowed_post_types(), true)
    ) {
        return null;
    }

    return $context->get_loader('post')->load_deferred($post_id);
}

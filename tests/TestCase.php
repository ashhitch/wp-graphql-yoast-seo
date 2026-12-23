<?php
/**
 * Base test case for GraphQL integration tests.
 *
 * Note on the plugin's function-level static caches, which cannot be reset
 * between tests and survive the per-test database rollback:
 * - wp_gql_seo_replace_vars() caches only the list of registered post type and
 *   taxonomy names, which is fixed once the bootstrap has registered them.
 * - wp_gql_seo_get_head_obj() keys by spl_object_hash() and keeps the meta
 *   object referenced, so a hash is never reused for a different object.
 * - The isPrimary cache (keyed by taxonomy + post ID) and
 *   wp_gql_seo_attachment_url_to_postid() (keyed by attachment URL) use IDs and
 *   upload URLs, and InnoDB auto-increment values are not rolled back, so no ID
 *   is reused within a run.
 * Keep new tests creating fresh fixtures rather than hard-coding IDs or URLs.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Base class for the plugin's tests.
 */
abstract class WP_GQL_SEO_TestCase extends WP_UnitTestCase
{
    /**
     * Reset the GraphQL schema so each test sees fresh type registrations.
     */
    public function set_up()
    {
        parent::set_up();
        \WPGraphQL::clear_schema();
    }

    /**
     * Reset the GraphQL schema and current user.
     */
    public function tear_down()
    {
        \WPGraphQL::clear_schema();
        wp_set_current_user(0);
        parent::tear_down();
    }

    /**
     * Execute a GraphQL query and assert it produced no errors.
     *
     * @param string $query     The query.
     * @param array  $variables Query variables.
     * @return array The `data` portion of the response.
     */
    protected function graphql_query($query, array $variables = [])
    {
        $result = graphql([
            'query' => $query,
            'variables' => $variables,
        ]);

        $this->assertArrayNotHasKey(
            'errors',
            $result,
            'GraphQL errors: ' . wp_json_encode(isset($result['errors']) ? $result['errors'] : null)
        );

        return $result['data'];
    }

    /**
     * Create a post with Yoast meta set at insert time, so Yoast's save_post
     * watcher builds the indexable with that meta.
     *
     * @param array $yoast_meta Map of Yoast meta suffix (e.g. 'title') to value.
     * @param array $args       Extra wp_insert_post() args.
     * @return int Post ID.
     */
    protected function create_post_with_yoast_meta(array $yoast_meta, array $args = [])
    {
        $meta_input = [];
        foreach ($yoast_meta as $key => $value) {
            $meta_input['_yoast_wpseo_' . $key] = $value;
        }

        return self::factory()->post->create(
            array_merge(
                [
                    'post_status' => 'publish',
                    'meta_input' => $meta_input,
                ],
                $args
            )
        );
    }

    /**
     * Create a term with Yoast term meta saved.
     *
     * @param string $taxonomy   Taxonomy name.
     * @param array  $yoast_meta Map of Yoast term meta key (e.g. 'wpseo_title') to value.
     * @return int Term ID.
     */
    protected function create_term_with_yoast_meta($taxonomy, array $yoast_meta)
    {
        $term_id = self::factory()->term->create(['taxonomy' => $taxonomy]);

        WPSEO_Taxonomy_Meta::set_values($term_id, $taxonomy, $yoast_meta);

        // Rebuild the indexable now the meta is saved; Yoast's term watcher only
        // fires on edited_term, which set_values() does not trigger.
        wp_update_term($term_id, $taxonomy, []);

        return $term_id;
    }
}

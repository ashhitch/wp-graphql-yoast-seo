<?php
/**
 * Tests for the `seo` field on taxonomy terms, including the term query
 * global swap done for custom taxonomies.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Taxonomy SEO resolver tests.
 */
class TermSeoTest extends WP_GQL_SEO_TestCase
{
    /**
     * Globals captured right after each `seo` field resolved.
     *
     * @var array
     */
    private $captured = [];

    public function test_category_returns_yoast_meta()
    {
        $term_id = $this->create_term_with_yoast_meta('category', [
            'wpseo_title' => 'Custom Category SEO Title',
            'wpseo_desc' => 'Custom category meta description',
        ]);

        $data = $this->graphql_query(
            'query ($id: ID!) { category(id: $id, idType: DATABASE_ID) { seo { title metaDesc } } }',
            ['id' => $term_id]
        );

        $this->assertSame('Custom Category SEO Title', $data['category']['seo']['title']);
        $this->assertSame('Custom category meta description', $data['category']['seo']['metaDesc']);
    }

    public function test_custom_taxonomy_returns_yoast_meta()
    {
        $term_id = $this->create_term_with_yoast_meta('genre', [
            'wpseo_title' => 'Custom Genre SEO Title',
            'wpseo_desc' => 'Custom genre meta description',
        ]);

        $data = $this->graphql_query(
            'query ($id: ID!) { genre(id: $id, idType: DATABASE_ID) { seo { title metaDesc } } }',
            ['id' => $term_id]
        );

        $this->assertSame('Custom Genre SEO Title', $data['genre']['seo']['title']);
        $this->assertSame('Custom genre meta description', $data['genre']['seo']['metaDesc']);
    }

    /**
     * Regression: resolving `seo` on a custom taxonomy term swaps in a fresh
     * $wp_query for Yoast; the caller's $wp_query and $post must be restored
     * as soon as the resolver finishes, for single and repeated swaps.
     */
    public function test_custom_taxonomy_seo_restores_query_and_post_globals()
    {
        $term_ids = [];
        foreach (['First', 'Second', 'Third'] as $name) {
            $term_ids[] = $this->create_term_with_yoast_meta('genre', ['wpseo_title' => $name . ' Genre']);
        }

        // Seed real, non-null globals so the assertions cannot pass vacuously.
        // Note: wp_gql_seo_setup_term_query() sets $post to get_post(0), which is
        // the current $post itself, so the $post checks guard against future
        // changes to that swap rather than a leak the current code could cause.
        $original_post = get_post(self::factory()->post->create());
        $original_query = new WP_Query();
        $GLOBALS['post'] = $original_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        $GLOBALS['wp_query'] = $original_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        // WPGraphQL restores $post after the whole request, which would hide a
        // leak, so check the globals right after each `seo` field resolves.
        add_action(
            'graphql_after_resolve_field',
            function ($source, $args, $context, $info, $field_resolver, $type_name, $field_key) {
                if ('seo' === $field_key && 'Genre' === $type_name) {
                    $this->captured[] = [
                        'wp_query' => $GLOBALS['wp_query'],
                        'post' => isset($GLOBALS['post']) ? $GLOBALS['post'] : null,
                    ];
                }
            },
            10,
            7
        );

        $data = $this->graphql_query(
            'query ($id: ID!) {
                genre(id: $id, idType: DATABASE_ID) { seo { title } }
                genres(where: { hideEmpty: false }) { nodes { databaseId seo { title } } }
            }',
            ['id' => $term_ids[0]]
        );

        $this->assertSame('First Genre', $data['genre']['seo']['title']);
        $this->assertCount(3, $data['genres']['nodes']);

        $this->assertCount(4, $this->captured, 'Expected one capture per resolved Genre.seo field.');
        foreach ($this->captured as $i => $globals) {
            $this->assertSame($original_query, $globals['wp_query'], "\$wp_query not restored after seo #{$i}.");
            $this->assertSame($original_post, $globals['post'], "\$post not restored after seo #{$i}.");
        }

        // WPGraphQL itself resets $wp_query to $wp_the_query after the request,
        // so only $post is checked once the request has finished.
        $this->assertSame($original_post, $GLOBALS['post']);
        $this->assertArrayNotHasKey('wp_gql_seo_preserved_query', $GLOBALS);
    }
}

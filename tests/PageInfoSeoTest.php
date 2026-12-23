<?php
/**
 * Tests for the `seo` field on connection `pageInfo`, which exposes the Yoast
 * schema of the connection's post type archive.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * PageInfo SEO resolver tests.
 */
class PageInfoSeoTest extends WP_GQL_SEO_TestCase
{
    /**
     * Decode `pageInfo.seo.schema.raw` from a connection query.
     *
     * @param string $connection Root connection field, e.g. `books`.
     * @return array|null Decoded schema, or null when `seo` itself is null.
     */
    private function page_info_schema($connection)
    {
        $data = $this->graphql_query("{ {$connection}(first: 1) { pageInfo { seo { schema { raw } } } } }");
        $seo = $data[$connection]['pageInfo']['seo'];

        return null === $seo ? null : json_decode($seo['schema']['raw'], true);
    }

    public function test_page_info_returns_archive_schema_of_connection_post_type()
    {
        self::factory()->post->create(['post_type' => 'book', 'post_status' => 'publish']);

        $schema = $this->page_info_schema('books');

        $this->assertIsArray($schema);
        $this->assertStringContainsString(
            get_post_type_archive_link('book'),
            wp_json_encode($schema, JSON_UNESCAPED_SLASHES),
            'books.pageInfo.seo should describe the Book archive.'
        );
    }

    public function test_page_info_seo_is_null_for_non_post_type_connections()
    {
        self::factory()->user->create();
        self::factory()->post->create(['post_status' => 'publish']);

        $this->assertNull($this->page_info_schema('users'));
        $this->assertNull($this->page_info_schema('categories'));
        $this->assertNull($this->page_info_schema('contentNodes'));
    }

    public function test_page_info_matches_yoast_archive_schema_for_posts_and_pages()
    {
        self::factory()->post->create(['post_status' => 'publish']);
        self::factory()->post->create(['post_type' => 'page', 'post_status' => 'publish']);

        foreach (['posts' => 'post', 'pages' => 'page'] as $connection => $post_type) {
            $meta = YoastSEO()->meta->for_post_type_archive($post_type);
            $expected = $meta !== false ? $meta->schema : [];

            $this->assertSame(
                wp_json_encode($expected, JSON_UNESCAPED_SLASHES),
                wp_json_encode($this->page_info_schema($connection), JSON_UNESCAPED_SLASHES),
                "{$connection}.pageInfo.seo should be the {$post_type} archive schema."
            );
        }
    }

    public function test_nested_connection_page_info_uses_connection_post_type()
    {
        $term_id = self::factory()->term->create(['taxonomy' => 'genre']);
        $book_id = self::factory()->post->create(['post_type' => 'book', 'post_status' => 'publish']);
        wp_set_object_terms($book_id, [$term_id], 'genre');

        $data = $this->graphql_query(
            'query ($id: ID!) {
                genre(id: $id, idType: DATABASE_ID) { books { pageInfo { seo { schema { raw } } } } }
            }',
            ['id' => $term_id]
        );

        $this->assertStringContainsString(
            get_post_type_archive_link('book'),
            $data['genre']['books']['pageInfo']['seo']['schema']['raw']
        );
    }
}

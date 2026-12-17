<?php
/**
 * Tests for the `seo` field on posts, pages and custom post types.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Post type SEO resolver tests.
 */
class PostSeoTest extends WP_GQL_SEO_TestCase
{
    /**
     * Query the SEO fields of a content node by database ID.
     *
     * @param int $id Post ID.
     * @return array|null
     */
    private function query_node_seo($id)
    {
        $data = $this->graphql_query(
            'query ($id: ID!) {
                contentNode(id: $id, idType: DATABASE_ID) {
                    seo { title metaDesc focuskw canonical opengraphType }
                }
            }',
            ['id' => $id]
        );

        return $data['contentNode']['seo'];
    }

    public function test_post_returns_yoast_meta()
    {
        $post_id = $this->create_post_with_yoast_meta([
            'title' => 'Custom Post SEO Title',
            'metadesc' => 'Custom post meta description',
            'focuskw' => 'custom keyword',
        ]);

        $seo = $this->query_node_seo($post_id);

        $this->assertSame('Custom Post SEO Title', $seo['title']);
        $this->assertSame('Custom post meta description', $seo['metaDesc']);
        $this->assertSame('custom keyword', $seo['focuskw']);
        $this->assertSame(get_permalink($post_id), $seo['canonical']);
        $this->assertSame('article', $seo['opengraphType']);
    }

    public function test_page_returns_yoast_meta()
    {
        $page_id = $this->create_post_with_yoast_meta(
            [
                'title' => 'Custom Page SEO Title',
                'metadesc' => 'Custom page meta description',
            ],
            ['post_type' => 'page']
        );

        $seo = $this->query_node_seo($page_id);

        $this->assertSame('Custom Page SEO Title', $seo['title']);
        $this->assertSame('Custom page meta description', $seo['metaDesc']);
    }

    public function test_custom_post_type_returns_yoast_meta()
    {
        $book_id = $this->create_post_with_yoast_meta(['title' => 'Custom Book SEO Title'], ['post_type' => 'book']);

        $seo = $this->query_node_seo($book_id);

        $this->assertSame('Custom Book SEO Title', $seo['title']);
    }

    public function test_static_front_page_uses_home_page_meta()
    {
        $page_id = $this->create_post_with_yoast_meta(
            ['title' => 'Front Page SEO Title'],
            ['post_type' => 'page']
        );
        update_option('show_on_front', 'page');
        update_option('page_on_front', $page_id);

        $seo = $this->query_node_seo($page_id);

        $this->assertSame('Front Page SEO Title', $seo['title']);
        // for_home_page() uses Yoast's Static_Home_Page presentation (og:type
        // "website"); for_post() would use the post type one ("article").
        $this->assertSame('website', $seo['opengraphType']);
    }
}

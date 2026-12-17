<?php
/**
 * Tests for the `seo` field on users.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * User SEO resolver tests.
 */
class UserSeoTest extends WP_GQL_SEO_TestCase
{
    public function test_author_seo_resolves()
    {
        $user_id = self::factory()->user->create(['role' => 'author', 'display_name' => 'Jane Author']);
        self::factory()->post->create(['post_author' => $user_id, 'post_status' => 'publish']);

        $data = $this->graphql_query(
            'query ($id: ID!) { user(id: $id, idType: DATABASE_ID) { seo { title canonical } } }',
            ['id' => $user_id]
        );

        $this->assertStringContainsString('Jane Author', $data['user']['seo']['title']);
        $this->assertSame(get_author_posts_url($user_id), $data['user']['seo']['canonical']);
    }
}

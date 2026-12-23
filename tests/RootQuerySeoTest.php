<?php
/**
 * Tests for the global `RootQuery.seo` field.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Root query SEO resolver tests.
 */
class RootQuerySeoTest extends WP_GQL_SEO_TestCase
{
    public function test_root_seo_settings_resolve()
    {
        $data = $this->graphql_query(
            '{
                seo {
                    meta { homepage { title } config { separator } }
                    schema { siteName siteUrl }
                    contentTypes { post { title } page { title } }
                }
            }'
        );

        $seo = $data['seo'];
        $this->assertNotEmpty($seo['meta']['config']['separator']);
        $this->assertSame(get_site_url(), $seo['schema']['siteUrl']);
        $this->assertNotEmpty($seo['contentTypes']['post']['title']);
        $this->assertNotEmpty($seo['contentTypes']['page']['title']);
    }
}

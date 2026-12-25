<?php
/**
 * Tests for the site identity and policy fields of `RootQuery.seo.schema`.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Site identity and publishing policy tests.
 */
class SiteIdentityTest extends WP_GQL_SEO_TestCase
{
    const POLICIES = [
        'publishingPrinciples' => 'publishing_principles_id',
        'ownershipFundingInfo' => 'ownership_funding_info_id',
        'actionableFeedback' => 'actionable_feedback_policy_id',
        'corrections' => 'corrections_policy_id',
        'ethics' => 'ethics_policy_id',
        'diversity' => 'diversity_policy_id',
        'diversityStaffingReport' => 'diversity_staffing_report_id',
    ];

    /**
     * Drop Yoast's in-memory options.
     */
    public function tear_down()
    {
        parent::tear_down();
        WPSEO_Options::clear_cache();
    }

    /**
     * Query fields of seo.schema, expecting no errors.
     *
     * @param string $fields Selection set.
     * @return array
     */
    private function query_schema($fields)
    {
        $data = $this->graphql_query('{ seo { schema { ' . $fields . ' } } }');

        return $data['seo']['schema'];
    }

    /**
     * Query every policy.
     *
     * @return array Map of field name => page data or null.
     */
    private function query_policies()
    {
        $selection = implode(' { databaseId uri } ', array_keys(self::POLICIES)) . ' { databaseId uri }';
        $schema = $this->query_schema('policies { ' . $selection . ' }');

        return $schema['policies'];
    }

    public function test_defaults()
    {
        $schema = $this->query_schema('enabled alternateSiteName companyAlternateName');

        $this->assertSame(['enabled' => true, 'alternateSiteName' => '', 'companyAlternateName' => ''], $schema);
        $this->assertSame(array_fill_keys(array_keys(self::POLICIES), null), $this->query_policies());
    }

    public function test_schema_setting()
    {
        WPSEO_Options::set('enable_schema', false);

        $this->assertSame(['enabled' => false], $this->query_schema('enabled'));
    }

    public function test_schema_is_enabled_without_the_setting()
    {
        // Remove the key after Yoast adds its defaults, as in versions without the setting.
        add_filter(
            'option_wpseo',
            function ($options) {
                unset($options['enable_schema']);
                return $options;
            },
            99
        );
        WPSEO_Options::clear_cache();
        $this->assertArrayNotHasKey('enable_schema', WPSEO_Options::get_all());

        $this->assertSame(['enabled' => true], $this->query_schema('enabled'));
    }

    public function test_alternate_names()
    {
        WPSEO_Options::set('alternate_website_name', 'Site &amp; Co');
        WPSEO_Options::set('company_alternate_name', 'Company &amp; Co');

        $this->assertSame(
            ['alternateSiteName' => 'Site & Co', 'companyAlternateName' => 'Company & Co'],
            $this->query_schema('alternateSiteName companyAlternateName')
        );
    }

    public function test_each_policy_returns_its_own_page()
    {
        $expected = [];
        foreach (self::POLICIES as $field => $option) {
            $page_id = self::factory()->post->create(['post_type' => 'page']);
            WPSEO_Options::set($option, $page_id);
            $expected[$field] = [
                'databaseId' => $page_id,
                'uri' => str_replace(home_url(), '', get_permalink($page_id)),
            ];
        }

        $this->assertSame($expected, $this->query_policies());
    }

    /**
     * @dataProvider unavailable_page_provider
     *
     * @param array $args Post arguments.
     */
    public function test_unavailable_pages_are_null_for_everyone(array $args)
    {
        register_post_type('not_in_graphql', ['public' => true]);
        $page_id = self::factory()->post->create(array_merge(['post_type' => 'page'], $args));
        WPSEO_Options::set('ethics_policy_id', $page_id);

        $visitor = $this->query_policies();
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $administrator = $this->query_policies();
        unregister_post_type('not_in_graphql');

        $this->assertNull($visitor['ethics']);
        $this->assertNull($administrator['ethics']);
    }

    public function unavailable_page_provider()
    {
        return [
            'draft' => [['post_status' => 'draft']],
            'private' => [['post_status' => 'private']],
            'trashed' => [['post_status' => 'trash']],
            'password protected' => [['post_password' => 'secret']],
            'post type not in GraphQL' => [['post_type' => 'not_in_graphql']],
        ];
    }

    public function test_deleted_page_is_null()
    {
        $page_id = self::factory()->post->create(['post_type' => 'page']);
        WPSEO_Options::set('ethics_policy_id', $page_id);
        wp_delete_post($page_id, true);

        $policies = $this->query_policies();
        $this->assertNull($policies['ethics']);
    }

    public function test_unset_policy_does_not_return_the_current_post()
    {
        $GLOBALS['post'] = self::factory()->post->create_and_get(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        $policies = $this->query_policies();
        unset($GLOBALS['post']);

        $this->assertNull($policies['ethics']);
    }

    public function test_private_organization_details_are_not_exposed()
    {
        // WPGraphQL only allows introspection for administrators by default.
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator']));
        $data = $this->graphql_query('{ __type(name: "SEOSchema") { fields { name } } }');
        $names = implode(' ', array_column($data['__type']['fields'], 'name'));

        $this->assertStringContainsString('companyAlternateName', $names);
        $this->assertDoesNotMatchRegularExpression('/email|phone|vat|tax/i', $names);
    }
}

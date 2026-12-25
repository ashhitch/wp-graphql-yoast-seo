<?php
/**
 * Tests for `RootQuery.seo.schemaAggregation`.
 *
 * @package WP_Graphql_YOAST_SEO
 */

/**
 * Schema aggregation tests. These run against Yoast's real endpoints unless a
 * test needs a failure Yoast can't be made to produce.
 */
class SchemaAggregationTest extends WP_GQL_SEO_TestCase
{
    /**
     * Enable the feature with Yoast's own cache off, so results reflect the fixtures.
     */
    public function set_up()
    {
        parent::set_up();
        add_filter('wpseo_schema_aggregator_cache_enabled', '__return_false');
        $this->set_enabled(true);
    }

    /**
     * Drop the REST server and Yoast's in-memory options.
     */
    public function tear_down()
    {
        $GLOBALS['wp_rest_server'] = null;
        parent::tear_down();
        WPSEO_Options::clear_cache();
    }

    /**
     * Toggle the feature. Yoast registers its routes according to the option when
     * the REST server starts, so the server is dropped too.
     *
     * @param bool $enabled Whether to enable the feature.
     */
    private function set_enabled($enabled)
    {
        WPSEO_Options::set('enable_schema_aggregation_endpoint', $enabled);
        $GLOBALS['wp_rest_server'] = null;
    }

    /**
     * Query fields of schemaAggregation, expecting no errors.
     *
     * @param string $fields Selection set.
     * @return array
     */
    private function query_aggregation($fields)
    {
        $data = $this->graphql_query('{ seo { schemaAggregation { ' . $fields . ' } } }');

        return $data['seo']['schemaAggregation'];
    }

    /**
     * Query fields of schemaAggregation, expecting exactly one error.
     *
     * @param string $fields  Selection set.
     * @param string $message Text the error must contain.
     * @return array
     */
    private function query_aggregation_error($fields, $message)
    {
        $result = graphql(['query' => '{ seo { schemaAggregation { ' . $fields . ' } } }']);

        $this->assertArrayHasKey('errors', $result);
        $this->assertCount(1, $result['errors']);
        $this->assertStringContainsString($message, $result['errors'][0]['message']);

        return $result['data']['seo']['schemaAggregation'];
    }

    /**
     * Get the headlines of the articles in a JSON schema string.
     *
     * @param string $json Raw schema.
     * @return array
     */
    private function headlines($json)
    {
        $headlines = array_column(json_decode($json, true), 'headline');
        sort($headlines);

        return $headlines;
    }

    public function test_disabled_returns_null_fields()
    {
        $this->set_enabled(false);
        self::factory()->post->create();

        $this->assertSame(
            ['enabled' => false, 'map' => null, 'raw' => null],
            $this->query_aggregation('enabled map { page } raw(contentType: POST)')
        );
    }

    public function test_map_and_raw_return_yoast_data()
    {
        self::factory()->post->create(['post_title' => 'Aggregated post']);
        self::factory()->post->create(['post_type' => 'page']);

        $data = $this->query_aggregation('enabled map { contentType page url lastModified } raw(contentType: POST)');

        $this->assertTrue($data['enabled']);
        $this->assertSame(['Aggregated post'], $this->headlines($data['raw']));

        $entries = array_column($data['map'], null, 'contentType');
        $this->assertArrayHasKey('PAGE', $entries);
        $this->assertSame(1, $entries['POST']['page']);
        $this->assertSame(rest_url('yoast/v1/schema-aggregator/get-schema/post'), $entries['POST']['url']);
        $this->assertNotFalse(strtotime($entries['POST']['lastModified']));
    }

    public function test_multiple_pages()
    {
        add_filter('wpseo_schema_aggregator_per_page', function () {
            return 1;
        });
        self::factory()->post->create(['post_title' => 'First']);
        self::factory()->post->create(['post_title' => 'Second']);

        $data = $this->query_aggregation(
            'map { contentType page }
            one: raw(contentType: POST, page: 1)
            two: raw(contentType: POST, page: 2)
            three: raw(contentType: POST, page: 3)'
        );

        $this->assertSame(
            [['contentType' => 'POST', 'page' => 1], ['contentType' => 'POST', 'page' => 2]],
            $data['map']
        );
        $headlines = array_merge($this->headlines($data['one']), $this->headlines($data['two']));
        sort($headlines);
        $this->assertSame(['First', 'Second'], $headlines);
        $this->assertSame('[]', $data['three']);
    }

    public function test_page_argument_validation()
    {
        self::factory()->post->create(['post_title' => 'Only']);

        $this->query_aggregation_error('raw(contentType: POST, page: 0)', 'must be 1 or higher');
        $this->query_aggregation_error('raw(contentType: POST, page: -1)', 'must be 1 or higher');

        $data = $this->query_aggregation('raw(contentType: POST, page: null)');
        $this->assertSame(['Only'], $this->headlines($data['raw']));
    }

    public function test_invalid_page_does_not_count_towards_limit()
    {
        add_filter('wp_gql_seo_schema_aggregation_max_pages', function () {
            return 1;
        });
        self::factory()->post->create(['post_title' => 'Only']);

        $data = $this->query_aggregation_error(
            'a: raw(contentType: POST, page: 0) b: raw(contentType: POST)',
            'must be 1 or higher'
        );

        $this->assertNull($data['a']);
        $this->assertSame(['Only'], $this->headlines($data['b']));
    }

    /**
     * @dataProvider repeated_failure_provider
     *
     * @param string $fields Two aliases of the same failing field.
     */
    public function test_failures_are_not_requested_again($fields)
    {
        $calls = 0;
        add_filter('rest_pre_dispatch', function () use (&$calls) {
            $calls++;
            return new WP_Error('broken', 'Broken', ['status' => 500]);
        });

        $result = graphql(['query' => '{ seo { schemaAggregation { ' . $fields . ' } } }']);

        $this->assertCount(2, $result['errors']);
        $this->assertSame(1, $calls);
    }

    public function repeated_failure_provider()
    {
        return [
            'raw' => ['a: raw(contentType: POST) b: raw(contentType: POST)'],
            'map' => ['a: map { page } b: map { page }'],
        ];
    }

    public function test_map_skips_unknown_entries()
    {
        register_post_type('not_in_graphql', ['public' => true]);
        self::factory()->post->create();
        self::factory()->post->create(['post_type' => 'not_in_graphql']);

        // Yoast lists the post type; add an unrelated URL to its real output as well.
        $xml = null;
        add_filter('rest_request_after_callbacks', function ($response) use (&$xml) {
            $xml = str_replace(
                '</urlset>',
                '<url><loc>https://a.test/other</loc></url></urlset>',
                $response->get_data()
            );
            $response->set_data($xml);
            return $response;
        });

        $data = $this->query_aggregation('map { contentType page }');
        unregister_post_type('not_in_graphql');

        $this->assertStringContainsString('get-schema/not_in_graphql', $xml);
        $this->assertStringContainsString('https://a.test/other', $xml);
        $this->assertSame([['contentType' => 'POST', 'page' => 1]], $data['map']);
    }

    public function test_noindexed_post_type_is_null()
    {
        WPSEO_Options::set('noindex-post', true);
        self::factory()->post->create();

        $data = $this->query_aggregation('map { contentType } raw(contentType: POST)');

        $this->assertNull($data['raw']);
        $this->assertNotContains('POST', array_column($data['map'], 'contentType'));
    }

    public function test_missing_route_is_an_error()
    {
        // Start the REST server while the feature is off, so Yoast's routes are missing.
        $this->set_enabled(false);
        rest_get_server();
        WPSEO_Options::set('enable_schema_aggregation_endpoint', true);

        $this->query_aggregation_error('raw(contentType: POST)', 'could not be generated');
        $this->query_aggregation_error('map { page }', 'could not be read');
    }

    /**
     * @dataProvider unreadable_map_provider
     *
     * @param mixed $data Response returned in place of Yoast's XML.
     */
    public function test_unreadable_map_is_an_error($data)
    {
        add_filter('rest_pre_dispatch', function () use ($data) {
            return $data;
        });
        $previous = libxml_use_internal_errors(false);

        $this->query_aggregation_error('map { page }', 'could not be read');

        $this->assertFalse(libxml_use_internal_errors($previous));
    }

    public function unreadable_map_provider()
    {
        return [
            'error' => [new WP_Error('broken', 'Broken', ['status' => 500])],
            'malformed XML' => ['<urlset><url>'],
        ];
    }

    public function test_unencodable_schema_is_an_error()
    {
        add_filter('rest_pre_dispatch', function () {
            return [['name' => NAN]];
        });

        $this->query_aggregation_error('raw(contentType: POST)', 'could not be generated');
    }

    /**
     * @dataProvider url_provider
     *
     * @param string     $url      Schema map URL.
     * @param array|null $expected Expected post type and page.
     */
    public function test_url_parsing($url, $expected)
    {
        $this->assertSame($expected, wp_gql_seo_parse_schema_aggregation_url($url));
    }

    public function url_provider()
    {
        $route = 'yoast/v1/schema-aggregator/get-schema/';
        $first = ['post_type' => 'my-book_2', 'page' => 1];
        $third = ['post_type' => 'my-book_2', 'page' => 3];

        return [
            'pretty' => ['https://a.test/wp-json/' . $route . 'my-book_2', $first],
            'pretty with page' => ['https://a.test/wp-json/' . $route . 'my-book_2/3', $third],
            'trailing slash' => ['https://a.test/wp-json/' . $route . 'my-book_2/3/', $third],
            'query string' => ['https://a.test/wp-json/' . $route . 'my-book_2?lang=en', $first],
            'plain' => ['https://a.test/index.php?rest_route=/' . $route . 'my-book_2/3', $third],
            'plain with more args' => ['https://a.test/?rest_route=/' . $route . 'my-book_2&lang=en', $first],
            'encoded' => ['https://a.test/?rest_route=' . rawurlencode('/' . $route . 'my-book_2/3'), $third],
            'index.php' => ['https://a.test/index.php/wp-json/' . $route . 'my-book_2/3', $third],
            'custom prefix' => ['https://a.test/api/' . $route . 'my-book_2', $first],
            'other route' => ['https://a.test/wp-json/yoast/v1/schema-aggregator/get-xml', null],
            'empty' => ['', null],
        ];
    }

    public function test_map_with_plain_permalinks()
    {
        $this->set_permalink_structure('');
        self::factory()->post->create();

        $data = $this->query_aggregation('map { contentType page url }');

        $this->assertStringContainsString('rest_route=', $data['map'][0]['url']);
        $this->assertSame('POST', $data['map'][0]['contentType']);
        $this->assertSame(1, $data['map'][0]['page']);
    }

    public function test_page_limit_ignores_repeats_and_resets_per_request()
    {
        add_filter('wp_gql_seo_schema_aggregation_max_pages', function () {
            return 1;
        });
        $calls = 0;
        add_filter('rest_pre_dispatch', function ($result) use (&$calls) {
            $calls++;
            return $result;
        });
        self::factory()->post->create(['post_title' => 'Before']);

        $data = $this->query_aggregation('a: raw(contentType: POST) b: raw(contentType: POST, page: 1)');
        $this->assertSame($data['a'], $data['b']);
        $this->assertSame(1, $calls);

        // A new request starts a fresh count and sees changed data.
        self::factory()->post->create(['post_title' => 'After']);
        $data = $this->query_aggregation('raw(contentType: POST)');
        $this->assertSame(['After', 'Before'], $this->headlines($data['raw']));
        $this->assertSame(2, $calls);

        $data = $this->query_aggregation_error(
            'a: raw(contentType: POST) b: raw(contentType: PAGE) c: raw(contentType: POST)',
            'at most 1 pages'
        );
        $this->assertNull($data['b']);
        $this->assertSame($data['a'], $data['c']);
    }

    /**
     * @dataProvider globals_provider
     *
     * @param string $field The field that triggers a Yoast request.
     * @param bool   $fail  Whether the request fails.
     */
    public function test_globals_are_restored_during_resolution($field, $fail)
    {
        $current = self::factory()->post->create_and_get();
        $other = self::factory()->post->create_and_get();

        // Leave the globals changed in the middle of the request, as a failure in Yoast could.
        add_filter('rest_pre_dispatch', function ($result) use ($other, $fail) {
            $GLOBALS['post'] = $other; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            $GLOBALS['wp_query']->is_singular = true;
            $GLOBALS['wp_query']->queried_object = $other;
            $GLOBALS['authordata'] = 'changed'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            return $fail ? new WP_Error('broken', 'Broken') : $result;
        });

        $before = null;
        $after = null;
        $snapshot = function () {
            return [
                'post' => $GLOBALS['post'],
                'query' => $GLOBALS['wp_query'],
                'is_singular' => $GLOBALS['wp_query']->is_singular,
                'queried_object' => $GLOBALS['wp_query']->queried_object,
                'has_authordata' => array_key_exists('authordata', $GLOBALS),
            ];
        };
        add_action(
            'graphql_after_resolve_field',
            function ($source, $args, $context, $info) use (&$before, &$after, $snapshot, $current) {
                if ('schemaAggregation' === $info->fieldName) {
                    $GLOBALS['post'] = $current; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
                    unset($GLOBALS['authordata']);
                    $before = $snapshot();
                } elseif ('enabled' === $info->fieldName) {
                    // Resolves straight after the field under test, even if that field failed.
                    $after = $snapshot();
                }
            },
            10,
            4
        );

        $result = graphql(['query' => '{ seo { schemaAggregation { ' . $field . ' enabled } } }']);

        $this->assertSame($fail, isset($result['errors']));
        $this->assertNotNull($before);
        $this->assertSame($before, $after);
    }

    public function globals_provider()
    {
        return [
            'raw' => ['raw(contentType: POST)', false],
            'raw failing' => ['raw(contentType: POST)', true],
            'map' => ['map { page }', false],
            'map failing' => ['map { page }', true],
        ];
    }
}

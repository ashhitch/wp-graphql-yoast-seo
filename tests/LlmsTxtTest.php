<?php
/**
 * Tests for `RootQuery.seo.llmsTxt`.
 *
 * @package WP_Graphql_YOAST_SEO
 */

// The tests need real files, which are only written to a temporary directory.
// phpcs:disable WordPressVIPMinimum.Functions.RestrictedFunctions
// phpcs:disable WordPressVIPMinimum.Performance.FetchingRemoteData
// phpcs:disable WordPress.WP.AlternativeFunctions

/**
 * Tests for the llms.txt fields. Yoast really generates the file, in a temporary directory.
 */
class LlmsTxtTest extends WP_GQL_SEO_TestCase
{
    const HASH_OPTION = 'wpseo_llms_txt_content_hash';

    /**
     * Temporary directory, with a trailing slash.
     *
     * @var string
     */
    private $directory;

    /**
     * The original document root, or null if it was not set.
     *
     * @var string|null
     */
    private $document_root;

    /**
     * Create the temporary directories.
     */
    public function set_up()
    {
        parent::set_up();
        $this->document_root = isset($_SERVER['DOCUMENT_ROOT']) ? $_SERVER['DOCUMENT_ROOT'] : null; // phpcs:ignore
        $this->directory = trailingslashit(get_temp_dir()) . uniqid('wp-gql-seo-', true) . '/';
        mkdir($this->directory . 'blog', 0777, true);
        add_filter('filesystem_method', function () {
            return 'direct';
        });
    }

    /**
     * Remove the temporary directories and restore the document root.
     */
    public function tear_down()
    {
        foreach ([$this->directory . 'blog/', $this->directory] as $directory) {
            if (file_exists($directory . 'llms.txt')) {
                unlink($directory . 'llms.txt');
            }
            rmdir($directory);
        }

        if (null === $this->document_root) {
            unset($_SERVER['DOCUMENT_ROOT']);
        } else {
            $_SERVER['DOCUMENT_ROOT'] = $this->document_root;
        }

        parent::tear_down();
        WPSEO_Options::clear_cache();
    }

    /**
     * Send Yoast's file to the temporary directory.
     */
    private function use_temporary_directory()
    {
        add_filter('wpseo_llmstxt_filesystem_path', function () {
            return $this->directory;
        });
    }

    /**
     * Enable the feature, which makes Yoast generate the file.
     */
    private function generate_file()
    {
        $this->use_temporary_directory();
        WPSEO_Options::set('enable_llms_txt', true);

        // Check the setup, so a failure here isn't mistaken for one in the resolver.
        $this->assertFileExists($this->directory . 'llms.txt');
        $this->assertSame(md5_file($this->directory . 'llms.txt'), get_option(self::HASH_OPTION));
    }

    /**
     * Change the home and site URLs. wp-env sets the WP_HOME and WP_SITEURL constants,
     * which override the options, so this filters them after WordPress applies those.
     *
     * @param string $home    Home URL.
     * @param string $siteurl Site URL.
     */
    private function set_urls($home, $siteurl)
    {
        foreach (['option_home' => $home, 'option_siteurl' => $siteurl] as $filter => $url) {
            add_filter(
                $filter,
                function () use ($url) {
                    return $url;
                },
                20
            );
        }
    }

    /**
     * Query the llmsTxt fields.
     *
     * @return array
     */
    private function query_llms_txt()
    {
        $data = $this->graphql_query('{ seo { llmsTxt { enabled url content } } }');

        return $data['seo']['llmsTxt'];
    }

    public function test_disabled_returns_null_fields()
    {
        $this->use_temporary_directory();
        file_put_contents($this->directory . 'llms.txt', 'Not enabled');

        $this->assertSame(['enabled' => false, 'url' => null, 'content' => null], $this->query_llms_txt());
    }

    public function test_returns_the_file_yoast_generates()
    {
        self::factory()->post->create(['post_title' => 'Listed in llms']);
        $this->generate_file();
        $file = file_get_contents($this->directory . 'llms.txt');
        $this->assertStringStartsWith("\xEF\xBB\xBF", $file);

        $data = $this->query_llms_txt();

        $this->assertTrue($data['enabled']);
        $this->assertSame(home_url('llms.txt'), $data['url']);
        $this->assertStringContainsString('Listed in llms', $data['content']);
        $this->assertSame(substr($file, 3), $data['content']);
    }

    public function test_missing_file_is_null()
    {
        $this->generate_file();
        unlink($this->directory . 'llms.txt');

        $data = $this->query_llms_txt();

        $this->assertTrue($data['enabled']);
        $this->assertNull($data['content']);
    }

    public function test_edited_file_is_returned()
    {
        $this->generate_file();
        file_put_contents($this->directory . 'llms.txt', '# Edited by hand');

        $data = $this->query_llms_txt();
        $this->assertSame('# Edited by hand', $data['content']);
    }

    public function test_invalid_utf8_is_dropped()
    {
        $this->generate_file();
        file_put_contents($this->directory . 'llms.txt', "Caf\xE9 & <b> &amp;lt; \"é\" end");

        $data = $this->query_llms_txt();

        $this->assertSame('Caf & <b> &amp;lt; "é" end', $data['content']);
        $this->assertNotFalse(json_encode($data));
    }

    /**
     * @dataProvider unusable_path_provider
     *
     * @param mixed $path Filter result.
     */
    public function test_unusable_filter_results_are_skipped($path)
    {
        $this->generate_file();
        add_filter(
            'wpseo_llmstxt_filesystem_path',
            function () use ($path) {
                return $path;
            },
            20
        );

        $data = $this->query_llms_txt();
        $this->assertNull($data['content']);
    }

    public function unusable_path_provider()
    {
        return ['empty' => [''], 'null' => [null], 'false' => [false], 'array' => [[]]];
    }

    public function test_filter_is_used_without_a_known_directory()
    {
        $this->generate_file();
        $this->set_urls('https://front.test', get_option('siteurl'));
        unset($_SERVER['DOCUMENT_ROOT']);

        $this->assertSame(
            [wp_gql_seo_normalize_directory(ABSPATH) => false],
            wp_gql_seo_get_llms_txt_directories(get_option('home'), get_option('siteurl'), ABSPATH, '')
        );
        $data = $this->query_llms_txt();
        $this->assertNotEmpty($data['content']);
        $this->assertSame('https://front.test/llms.txt', $data['url']);
    }

    public function test_document_root_of_another_site_needs_a_matching_hash()
    {
        // The site is at /blog, so the file in the document root is served for a different site.
        $home = home_url('blog');
        $this->generate_file();
        remove_all_filters('wpseo_llmstxt_filesystem_path');
        // Removing only the trailing slash must not count as choosing a directory.
        add_filter('wpseo_llmstxt_filesystem_path', 'untrailingslashit');
        $this->set_urls($home, $home . '/wp');
        $_SERVER['DOCUMENT_ROOT'] = $this->directory;

        $data = $this->query_llms_txt();
        $this->assertNotEmpty($data['content']);

        file_put_contents($this->directory . 'llms.txt', 'Another site');
        $data = $this->query_llms_txt();
        $this->assertNull($data['content']);
    }

    /**
     * @dataProvider directory_provider
     *
     * @param array $args     Home URL, site URL, WordPress directory and document root.
     * @param array $expected Expected directories.
     */
    public function test_directories(array $args, array $expected)
    {
        $this->assertSame($expected, wp_gql_seo_get_llms_txt_directories(...$args));
    }

    public function directory_provider()
    {
        return [
            'same URL' => [['https://a.test', 'https://a.test', '/www/', '/www'], ['/www/' => true]],
            'different scheme and case' => [['https://a.test', 'http://A.test/', '/www/', ''], ['/www/' => true]],
            'site in a sub path' => [
                ['https://a.test/blog', 'https://a.test/blog', '/www/blog/', '/www'],
                ['/www/blog/' => true, '/www/' => false],
            ],
            'WordPress in its own directory' => [
                ['https://a.test', 'https://a.test/wp', '/www/wp/', '/www'],
                ['/www/' => true, '/www/wp/' => false],
            ],
            'both in sub paths' => [
                ['https://a.test/blog', 'https://a.test/blog/wp', '/www/blog/wp/', '/www'],
                ['/www/blog/' => true, '/www/' => false, '/www/blog/wp/' => false],
            ],
            'sub path that is not a directory' => [
                ['https://a.test', 'https://a.test/wp', '/srv/core/', '/www'],
                ['/www/' => true, '/srv/core/' => false],
            ],
            'front end on another domain' => [
                ['https://front.test', 'https://cms.test', '/www/', '/www'],
                ['/www/' => true],
            ],
            'domain with the same start' => [
                ['https://a.test', 'https://a.test.example', '/www/', ''],
                ['/www/' => false],
            ],
            'another domain without a document root' => [
                ['https://front.test', 'https://cms.test', '/www/', ''],
                ['/www/' => false],
            ],
        ];
    }

    public function test_find_prefers_the_file_yoast_wrote()
    {
        $blog = $this->directory . 'blog/';
        file_put_contents($this->directory . 'llms.txt', 'Other');
        file_put_contents($blog . 'llms.txt', 'Ours');
        $hash = md5('Ours');

        $this->assertSame('Ours', wp_gql_seo_find_llms_txt([$this->directory => true, $blog => false], $hash));
        $this->assertSame('Other', wp_gql_seo_find_llms_txt([$blog => false, $this->directory => true], ''));

        // On multisite no directory is trusted.
        $untrusted = [$this->directory => false, $blog => false];
        $this->assertSame('Ours', wp_gql_seo_find_llms_txt($untrusted, $hash));
        $this->assertNull(wp_gql_seo_find_llms_txt($untrusted, md5('Something else')));
        $this->assertNull(wp_gql_seo_find_llms_txt($untrusted, ''));
    }
}

<?php
/**
 * PHPUnit bootstrap: loads the WordPress core test library with WPGraphQL,
 * Yoast SEO and this plugin active.
 *
 * Run inside wp-env's tests-cli container (see `pnpm test`), which provides
 * the core test library at WP_TESTS_DIR and a dedicated tests database.
 *
 * @package WP_Graphql_YOAST_SEO
 */

$wp_gql_seo_tests_dir = getenv('WP_TESTS_DIR');
if (!$wp_gql_seo_tests_dir) {
    $wp_gql_seo_tests_dir = '/wordpress-phpunit';
}

if (!file_exists($wp_gql_seo_tests_dir . '/includes/functions.php')) {
    fwrite(
        STDERR,
        "Could not find the WordPress test library in {$wp_gql_seo_tests_dir}.\n" .
            "Run the suite through wp-env: `pnpm test:env:start && pnpm test`.\n"
    );
    exit(1);
}

define('WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname(__DIR__) . '/vendor/yoast/phpunit-polyfills');

require_once $wp_gql_seo_tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', function () {
    global $wpdb;

    // The core test installer only drops core tables. Drop Yoast's leftovers from
    // a previous run so its migrations (re-run because the installer wiped the
    // `yoast_migrations_free` option) start from a clean slate.
    $yoast_tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'yoast_') . '%'));
    foreach ($yoast_tables as $table) {
        $wpdb->query("DROP TABLE IF EXISTS `{$table}`"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    require WP_PLUGIN_DIR . '/wp-graphql/wp-graphql.php';
    require WP_PLUGIN_DIR . '/wordpress-seo/wp-seo.php';
    require dirname(__DIR__) . '/wp-graphql-yoast-seo.php';
});

// wp-env is not a production environment, where Yoast skips saving indexables
// by default. The surfaces API reads indexables, so force them on.
tests_add_filter('Yoast\WP\SEO\should_index_indexables', '__return_true');

// Test-only content types exposed to GraphQL. Custom taxonomies exercise the
// term query global swap (category/post_tag are skipped by it).
tests_add_filter('init', function () {
    register_post_type('book', [
        'public' => true,
        'has_archive' => true,
        'label' => 'Books',
        'show_in_graphql' => true,
        'graphql_single_name' => 'book',
        'graphql_plural_name' => 'books',
    ]);

    register_taxonomy('genre', ['post', 'book'], [
        'public' => true,
        'hierarchical' => true,
        'label' => 'Genres',
        'show_in_graphql' => true,
        'graphql_single_name' => 'genre',
        'graphql_plural_name' => 'genres',
    ]);
});

require $wp_gql_seo_tests_dir . '/includes/bootstrap.php';

// Yoast runs its migrations while initialising; run them again in case its
// initialiser was skipped, then make sure the indexable table really exists.
do_action('_yoast_run_migrations');

$wp_gql_seo_indexable_table = $GLOBALS['wpdb']->prefix . 'yoast_indexable';
if ($GLOBALS['wpdb']->get_var($GLOBALS['wpdb']->prepare('SHOW TABLES LIKE %s', $wp_gql_seo_indexable_table)) !== $wp_gql_seo_indexable_table) {
    fwrite(STDERR, "Yoast's {$wp_gql_seo_indexable_table} table is missing; its migrations did not run.\n");
    exit(1);
}

require_once __DIR__ . '/TestCase.php';

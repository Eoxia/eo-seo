<?php
/**
 * Bootstrap of the PHPUnit tests: loads the WordPress test suite, then EO SEO.
 *
 * @package EoSeo
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Test bootstrap.

require dirname( __DIR__ ) . '/vendor/autoload.php';

if ( false === getenv( 'WP_PHPUNIT__TESTS_CONFIG' ) ) {
	putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' );
}

$eo_seo_tests_dir = getenv( 'WP_PHPUNIT__DIR' );
if ( false === $eo_seo_tests_dir ) {
	$eo_seo_tests_dir = dirname( __DIR__ ) . '/vendor/wp-phpunit/wp-phpunit';
}

require_once $eo_seo_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__ ) . '/eo-seo.php';
	}
);

// Tables of the plugin, created once: each test then runs in a transaction that is rolled back.
tests_add_filter(
	'plugins_loaded',
	static function () {
		EoSeo\Installer::install();
	},
	20
);

require $eo_seo_tests_dir . '/includes/bootstrap.php';

require __DIR__ . '/class-testcase.php';

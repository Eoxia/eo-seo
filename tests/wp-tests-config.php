<?php
/**
 * Configuration of the WordPress test suite.
 *
 * The suite empties its database on every run: it must never be the database of a real site.
 * Values come from environment variables, with defaults for a local WAMP / MAMP setup.
 *
 * @package EoSeo
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Constants and variables of the WordPress test suite.

$eo_seo_env = static fn( string $name, string $fallback ): string => false !== getenv( $name ) ? (string) getenv( $name ) : $fallback;

// WordPress core to test against: the site this plugin is installed in, unless WP_CORE_DIR says otherwise.
define( 'ABSPATH', rtrim( str_replace( '\\', '/', $eo_seo_env( 'WP_CORE_DIR', dirname( __DIR__, 4 ) ) ), '/' ) . '/' );

define( 'DB_NAME', $eo_seo_env( 'WP_TESTS_DB_NAME', 'eo_seo_tests' ) );
define( 'DB_USER', $eo_seo_env( 'WP_TESTS_DB_USER', 'root' ) );
define( 'DB_PASSWORD', $eo_seo_env( 'WP_TESTS_DB_PASSWORD', '' ) );
define( 'DB_HOST', $eo_seo_env( 'WP_TESTS_DB_HOST', 'localhost' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

if ( ! str_contains( DB_NAME, 'test' ) ) {
	echo 'The test database name must contain "test": the suite deletes its tables.' . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit( 1 );
}

$table_prefix = 'wptests_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

define( 'WP_TESTS_DOMAIN', 'example.org' );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'EO SEO tests' );
define( 'WP_PHP_BINARY', PHP_BINARY );
define( 'WPLANG', '' );
define( 'WP_DEBUG', true );

// The must-use plugins of the local site must not run in the tests.
define( 'WPMU_PLUGIN_DIR', __DIR__ . '/mu-plugins' );

/*
 * The test suite rolls each test back in a transaction: the tables must be InnoDB,
 * even when the server creates MyISAM tables by default.
 */
$GLOBALS['wp_filter']['dbdelta_create_queries'][10][] = array(
	'function'      => static fn( array $queries ): array => array_map(
		static fn( string $query ): string => preg_match( '/^\s*CREATE TABLE/i', $query ) && ! preg_match( '/ENGINE\s*=/i', $query ) ? rtrim( $query, "; \n\r\t" ) . ' ENGINE=InnoDB' : $query,
		$queries
	),
	'accepted_args' => 1,
);

<?php
/**
 * Multisite: one set of tables and settings per site.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Installer;
use EoSeo\Redirections;
use EoSeo\Settings;

/**
 * Multisite (run with tests/phpunit-multisite.xml.dist).
 *
 * @group ms-required
 */
final class MultisiteTest extends TestCase {

	/**
	 * Whether the tables of the current site answer.
	 */
	private static function tables_exist(): bool {
		global $wpdb;

		$wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = null !== $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Redirections::table() ) );
		$wpdb->suppress_errors( false );

		return $ok;
	}

	/**
	 * A network activation installs the plugin on every site.
	 */
	public function test_network_activation(): void {
		$site_id = self::factory()->blog->create();

		Installer::activate( true );

		switch_to_blog( $site_id );
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_OPTION ) );
		$this->assertTrue( self::tables_exist() );
		$this->assertNotFalse( wp_next_scheduled( Installer::CRON_HOOK ) );
		restore_current_blog();
	}

	/**
	 * A site created after a network activation is installed at once.
	 */
	public function test_new_site_after_network_activation(): void {
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( EO_SEO_FILE ) => time() ) );

		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::DB_OPTION ) );
		$this->assertTrue( self::tables_exist() );
		restore_current_blog();
	}

	/**
	 * Without a network activation, a new site is left alone.
	 */
	public function test_new_site_without_network_activation(): void {
		update_site_option( 'active_sitewide_plugins', array() );

		$site_id = self::factory()->blog->create();

		switch_to_blog( $site_id );
		$this->assertFalse( get_option( Installer::DB_OPTION ) );
		restore_current_blog();
	}

	/**
	 * Redirections and settings belong to one site.
	 */
	public function test_data_per_site(): void {
		$site_id = self::factory()->blog->create();
		Installer::activate( true );

		Redirections::save( Redirections::validate( '/old/', '/new/' ) );
		Settings::update( array( 'separator' => '|' ) );

		switch_to_blog( $site_id );
		Settings::flush();
		$this->assertSame( 0, Redirections::count() );
		$this->assertNull( Redirections::find( '/old' ) );
		$this->assertSame( '–', Settings::get( 'separator' ) );
		restore_current_blog();
		Settings::flush();

		$this->assertSame( 1, Redirections::count() );
	}
}

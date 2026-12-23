<?php
/**
 * Uninstallation.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Fields;
use EoSeo\Proposals;
use EoSeo\Settings;

/**
 * uninstall.php (included once: it declares a function).
 */
final class UninstallTest extends TestCase {

	/**
	 * Whether an option is in the database (get_option() gives the registered default when it is not).
	 *
	 * @param string $name Option.
	 */
	private static function option_stored( string $name ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) );
	}

	/**
	 * Data is deleted only on the sites that asked for it.
	 */
	public function test_uninstall(): void {
		$page = $this->publish();
		Fields::save( 'post', $page->ID, array( 'description' => 'Kept or not.' ) );
		Proposals::propose_fields( 'post', $page->ID, array( 'title' => 'Proposed' ) );
		update_user_meta( self::$admin_id, 'eo_seo_compat_notice', time() );
		Settings::update( array( 'separator' => '|' ) );

		$other_site = 0;
		if ( is_multisite() ) {
			// Another site that did not ask for the deletion.
			$other_site = self::factory()->blog->create();
			switch_to_blog( $other_site );
			$other_page = $this->publish();
			Fields::save( 'post', $other_page->ID, array( 'description' => 'Kept.' ) );
			update_option( Settings::OPTION, array( 'separator' => '|' ) );
			restore_current_blog();
		}

		// "Delete all EO SEO data" is checked by a person, on the settings screen.
		update_option( Settings::OPTION, array_merge( (array) get_option( Settings::OPTION ), array( 'delete_data' => true ) ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', plugin_basename( EO_SEO_FILE ) );
		}
		require dirname( __DIR__, 2 ) . '/uninstall.php';

		wp_cache_flush();
		$this->assertFalse( self::option_stored( Settings::OPTION ) );
		$this->assertSame( '', get_post_meta( $page->ID, '_eo_seo_description', true ) );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => Proposals::POST_TYPE,
					'post_status' => 'any',
				)
			)
		);
		$this->assertSame( '', get_user_meta( self::$admin_id, 'eo_seo_compat_notice', true ) );
		$this->assertNotNull( get_post( $page->ID ), 'Contents are never deleted.' );

		if ( $other_site ) {
			switch_to_blog( $other_site );
			$this->assertSame( 'Kept.', get_post_meta( $other_page->ID, '_eo_seo_description', true ) );
			$this->assertTrue( self::option_stored( Settings::OPTION ) );
			restore_current_blog();
		}
	}
}

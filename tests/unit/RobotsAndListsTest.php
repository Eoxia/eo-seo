<?php
/**
 * Return to the default robots.txt, and contents in noindex left out of the lists.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Robots_File;
use EoSeo\Settings;
use EoSeo\Sitemaps;

/**
 * Robots_File and Noindex_Lists.
 */
final class RobotsAndListsTest extends TestCase {

	/**
	 * Temporary folder standing for the root of the site.
	 *
	 * @var string
	 */
	private string $folder = '';

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->folder = trailingslashit( get_temp_dir() ) . 'eo-seo-' . wp_generate_password( 12, false );
		wp_mkdir_p( $this->folder );
		add_filter( 'eo_seo_robots_path', fn() => $this->folder . '/robots.txt' );
		if ( is_multisite() ) {
			grant_super_admin( self::$admin_id );
		}
	}

	/**
	 * Runs after each test.
	 */
	public function tear_down(): void {
		wp_delete_file( $this->folder . '/robots.txt' );
		rmdir( $this->folder ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Folder of the test.
		parent::tear_down();
	}

	/**
	 * The physical file is deleted and the rules emptied, after a copy of both.
	 */
	public function test_reset(): void {
		file_put_contents( $this->folder . '/robots.txt', "User-agent: *\nDisallow: /old/" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test.
		Settings::update( array( 'robots_rules' => 'Disallow: /private/' ) );
		$this->assertStringContainsString( '/old/', Robots_File::served() );

		$this->assertTrue( Robots_File::reset() );

		$this->assertFileDoesNotExist( $this->folder . '/robots.txt' );
		$this->assertSame( '', Settings::get( 'robots_rules' ) );
		$this->assertFalse( Robots_File::is_customized() );
		$this->assertStringNotContainsString( '/private/', Robots_File::served() );
		$this->assertStringContainsString( 'Sitemap: ' . get_sitemap_url( 'index' ), Robots_File::served() );

		$backup = Robots_File::backups()[0];
		$this->assertStringContainsString( '/old/', $backup['file'] );
		$this->assertSame( 'Disallow: /private/', $backup['rules'] );

		// Nothing left to remove: the copy is not pushed out by an empty one.
		$this->assertTrue( Robots_File::reset() );
		$this->assertCount( 1, Robots_File::backups() );
	}

	/**
	 * A file the server refuses to delete is explained, and nothing changes.
	 */
	public function test_reset_when_the_file_cannot_be_deleted(): void {
		file_put_contents( $this->folder . '/robots.txt', 'Disallow: /old/' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test.
		Settings::update( array( 'robots_rules' => 'Disallow: /private/' ) );
		add_filter( 'wp_delete_file', '__return_empty_string' );

		$this->assertWPError( Robots_File::reset() );
		$this->assertFileExists( $this->folder . '/robots.txt' );
		$this->assertSame( 'Disallow: /private/', Settings::get( 'robots_rules' ) );
		$this->assertSame( array(), Robots_File::backups() );
		remove_filter( 'wp_delete_file', '__return_empty_string' );

		// Neither may an editor.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertWPError( Robots_File::reset() );
	}

	/**
	 * Titles listed on the current page.
	 *
	 * @return string[]
	 */
	private function listed(): array {
		return wp_list_pluck( $GLOBALS['wp_query']->posts, 'post_title' );
	}

	/**
	 * Hidden from the lists once the option is on, with a right pagination; the content keeps its page.
	 */
	public function test_noindex_contents_leave_the_lists(): void {
		update_option( 'posts_per_page', 2 );
		$ids = array();
		foreach ( array( 'Apple one', 'Apple two', 'Apple three', 'Apple hidden' ) as $i => $title ) {
			$ids[ $title ] = $this->publish(
				array(
					'post_type'  => 'post',
					'post_title' => $title,
					'post_date'  => '2026-01-0' . ( $i + 1 ) . ' 10:00:00',
				)
			)->ID;
		}
		update_post_meta( $ids['Apple hidden'], '_eo_seo_noindex', '1' );
		update_post_meta( $ids['Apple one'], '_eo_seo_noindex', '' );

		$this->go_to( home_url( '/' ) );
		$this->assertContains( 'Apple hidden', $this->listed(), 'Off by default.' );

		Settings::update( array( 'hide_noindex' => true ) );
		stick_post( $ids['Apple hidden'] );

		$this->go_to( home_url( '/' ) );
		$this->assertSame( array( 'Apple three', 'Apple two' ), $this->listed() );
		$this->assertSame( 3, $GLOBALS['wp_query']->found_posts );
		$this->go_to( home_url( '/?paged=2' ) );
		$this->assertSame( array( 'Apple one' ), $this->listed() );
		$this->go_to( home_url( '/?s=apple' ) );
		$this->assertNotContains( 'Apple hidden', $this->listed() );

		$this->go_to( get_permalink( $ids['Apple hidden'] ) );
		$this->assertTrue( is_single() );
		$this->assertCount( 4, get_posts( array( 'numberposts' => -1 ) ), 'Secondary lists do not change.' );
	}

	/**
	 * The conditions set by a theme or another plugin are kept, even joined by OR.
	 */
	public function test_existing_meta_query_is_kept(): void {
		$red    = $this->publish( array( 'post_type' => 'post' ) )->ID;
		$hidden = $this->publish( array( 'post_type' => 'post' ) )->ID;
		$this->publish( array( 'post_type' => 'post' ) );
		update_post_meta( $red, 'color', 'red' );
		update_post_meta( $hidden, 'color', 'blue' );
		update_post_meta( $hidden, '_eo_seo_noindex', '1' );

		$theirs = array(
			'relation' => 'OR',
			array(
				'key'   => 'color',
				'value' => 'red',
			),
			array(
				'key'   => 'color',
				'value' => 'blue',
			),
		);
		$found  = get_posts(
			array(
				'fields'     => 'ids',
				'meta_query' => Sitemaps::without_noindex( $theirs ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Test.
			)
		);

		$this->assertSame( array( $red ), $found );
	}
}

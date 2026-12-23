<?php
/**
 * Redirections: checks, no chain, CSV, slug changes.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Not_Found_Log;
use EoSeo\Redirections;

/**
 * Redirections.
 */
final class RedirectionsTest extends TestCase {

	/**
	 * Creates a redirection and fails the test when it is refused.
	 *
	 * @param string $from Source.
	 * @param string $to   Target.
	 * @param int    $type Type.
	 */
	private function add( string $from, string $to, int $type = 301 ): void {
		$redirection = Redirections::validate( $from, $to, $type );
		$this->assertIsArray( $redirection, is_wp_error( $redirection ) ? $redirection->get_error_message() : '' );
		$this->assertTrue( Redirections::save( $redirection ) );
	}

	/**
	 * Target of a source, null without redirection.
	 *
	 * @param string $source Normalized source.
	 */
	private function target_of( string $source ): ?string {
		$row = Redirections::find( $source );

		return $row ? $row->target : null;
	}

	/**
	 * A redirection is stored once, in normalized form, and counted.
	 */
	public function test_save_and_find(): void {
		$this->assertSame( 0, Redirections::count() );

		$this->add( 'http://example.org/old-page/', '/new-page/' );
		$this->add( '/old-page', '/newer-page/' ); // Same source: replaced, not duplicated.

		$this->assertSame( 1, Redirections::count() );
		$this->assertSame( '/newer-page/', $this->target_of( '/old-page' ) );
	}

	/**
	 * Wrong types, the home page and loops are refused.
	 */
	public function test_refused_redirections(): void {
		$this->assertSame( 'eo_seo_redirection_type', Redirections::validate( '/a/', '/b/', 307 )->get_error_code() );
		$this->assertSame( 'eo_seo_redirection_home', Redirections::validate( '/', '/b/' )->get_error_code() );
		$this->assertSame( 'eo_seo_redirection_loop', Redirections::validate( '/a/', 'http://example.org/a' )->get_error_code() );
	}

	/**
	 * A 410 needs no target.
	 */
	public function test_gone_without_target(): void {
		$this->add( '/removed/', '', 410 );

		$row = Redirections::find( '/removed' );
		$this->assertSame( 410, (int) $row->type );
		$this->assertSame( '', $row->target );
	}

	/**
	 * A redirection to an address that is itself redirected is refused: no chain.
	 */
	public function test_no_chain_to_a_redirected_target(): void {
		$this->add( '/b/', '/c/' );

		$result = Redirections::validate( '/a/', '/b/' );

		$this->assertWPError( $result );
		$this->assertSame( 'eo_seo_redirection_chain', $result->get_error_code() );
	}

	/**
	 * When B is redirected to C, the older A → B goes straight to C.
	 */
	public function test_older_redirections_follow_the_new_target(): void {
		$this->add( '/a/', '/b/' );
		$this->add( '/b/', '/c/' );

		$this->assertSame( '/c/', $this->target_of( '/a' ) );
		$this->assertSame( '/c/', $this->target_of( '/b' ) );
	}

	/**
	 * A slug changed back (A → B, then B → A): B answers again, its redirection goes.
	 */
	public function test_slug_changed_back(): void {
		$this->add( '/a/', '/b/' );
		$this->add( '/b/', '/a/' );

		$this->assertNull( $this->target_of( '/a' ) );
		$this->assertSame( '/a/', $this->target_of( '/b' ) );
		$this->assertSame( 1, Redirections::count() );
	}

	/**
	 * Creating a redirection marks the address of the 404 log as handled.
	 */
	public function test_redirection_handles_the_404(): void {
		Not_Found_Log::log( '/lost' );
		$this->assertTrue( Not_Found_Log::is_logged( '/lost' ) );

		$this->add( '/lost/', '/found/' );

		$this->assertFalse( Not_Found_Log::is_logged( '/lost' ) );
	}

	/**
	 * CSV import: header skipped, comma or semicolon, optional type, errors reported by line.
	 */
	public function test_import_csv(): void {
		$csv = "source,target,type\n"
			. "/one/,/target-one/\n"
			. "/two/;/target-two/;302\n"
			. "\n"
			. "/three/,,410\n"
			. "/,/home-cannot-move/\n";

		$result = Redirections::import_csv( $csv );

		$this->assertSame( 3, $result['saved'] );
		$this->assertCount( 1, $result['errors'] );
		$this->assertStringStartsWith( 'Line 6:', $result['errors'][0] );
		$this->assertSame( 302, (int) Redirections::find( '/two' )->type );
		$this->assertSame( 410, (int) Redirections::find( '/three' )->type );
		$this->assertSame( 'import', Redirections::query( 'one' )['rows'][0]->origin );
	}

	/**
	 * What is exported can be imported again.
	 */
	public function test_export_csv_round_trip(): void {
		$this->add( '/one/', '/target-one/' );
		$this->add( '/gone/', '', 410 );

		$csv = Redirections::export_csv();

		$this->assertStringContainsString( '"http://example.org/one","http://example.org/target-one/","301"', $csv );
		$this->assertStringContainsString( '"http://example.org/gone","","410"', $csv );

		Redirections::delete( array_map( static fn( $row ) => (int) $row->id, Redirections::query()['rows'] ) );
		$this->assertSame( 0, Redirections::count() );

		$this->assertSame( 2, Redirections::import_csv( $csv )['saved'] );
	}

	/**
	 * The slug of a published page changes: the page and its sub-pages are redirected.
	 */
	public function test_slug_change_redirects_the_page_and_its_sub_pages(): void {
		$parent = $this->publish( array( 'post_name' => 'services' ) );
		$child  = $this->publish(
			array(
				'post_name'   => 'audit',
				'post_parent' => $parent->ID,
			)
		);

		wp_update_post(
			array(
				'ID'        => $parent->ID,
				'post_name' => 'our-services',
			)
		);

		$this->assertSame( '/our-services/', $this->target_of( '/services' ) );
		$this->assertSame( '/our-services/audit/', $this->target_of( '/services/audit' ) );
		$this->assertSame( 'slug', Redirections::query( 'services/audit' )['rows'][0]->origin );
		$this->assertSame( 'http://example.org/our-services/audit/', get_permalink( $child ) );
	}

	/**
	 * No redirection for a draft, nor when the address does not change.
	 */
	public function test_no_redirection_without_address_change(): void {
		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_name'   => 'draft-page',
			)
		);
		wp_update_post(
			array(
				'ID'        => $draft,
				'post_name' => 'other-draft',
			)
		);

		$page = $this->publish( array( 'post_name' => 'stable' ) );
		wp_update_post(
			array(
				'ID'         => $page->ID,
				'post_title' => 'New title, same address',
			)
		);

		$this->assertSame( 0, Redirections::count() );
	}

	/**
	 * An address deleted for good (410) does not come back in the 404 log.
	 */
	public function test_gone_is_not_logged(): void {
		$agent                      = $_SERVER['HTTP_USER_AGENT'] ?? '';
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0';
		Redirections::save( Redirections::validate( '/removed', '', 410 ) );

		$this->go_to( home_url( '/removed/' ) );
		Redirections::maybe_redirect();
		Redirections::maybe_gone();
		Not_Found_Log::maybe_log();

		$gone = new \ReflectionProperty( Redirections::class, 'gone' );
		$gone->setAccessible( true );
		$this->assertTrue( $gone->getValue() );
		$gone->setValue( null, false );
		$this->assertSame( 0, Not_Found_Log::query()['total'] );

		// The same request without the 410 is logged: the test would see it.
		Not_Found_Log::maybe_log();
		$_SERVER['HTTP_USER_AGENT'] = $agent;
		$this->assertSame( 1, Not_Found_Log::query()['total'] );
	}

	/**
	 * A content published at an old address is visible: the automatic redirection goes, the manual ones stay.
	 */
	public function test_new_content_takes_an_old_address_back(): void {
		$page = $this->publish( array( 'post_name' => 'contact' ) );
		wp_update_post(
			array(
				'ID'        => $page->ID,
				'post_name' => 'contact-us',
			)
		);
		Redirections::save( Redirections::validate( '/promo', '/contact-us/' ) );
		$this->assertNotNull( Redirections::find( '/contact' ) );

		$this->publish( array( 'post_name' => 'contact' ) );
		$this->publish( array( 'post_name' => 'promo' ) );

		$this->assertNull( Redirections::find( '/contact' ) );
		$this->assertNotNull( Redirections::find( '/promo' ) );
	}

	/**
	 * A CSV saved by Excel (UTF-8 mark) without header row: the first line is imported.
	 */
	public function test_import_with_bom(): void {
		$result = Redirections::import_csv( "\xEF\xBB\xBF/one,/new-one\n/two,/new-two\n" );

		$this->assertSame( 2, $result['saved'] );
		$this->assertNotNull( Redirections::find( '/one' ) );
	}

	/**
	 * Chains and circles already in the table (older versions, restored database).
	 */
	public function test_broken_paths(): void {
		global $wpdb;

		$targets = array(
			'/a' => '/b/',
			'/b' => '/c/',
			'/x' => '/y/',
			'/y' => '/x/',
			'/z' => 'https://elsewhere.example/',
		);
		foreach ( array_keys( $targets ) as $source ) {
			Redirections::save(
				array(
					'source' => $source,
					'target' => '/final/',
					'type'   => 301,
				)
			);
		}
		// Written straight in the table: save() would shorten the chains.
		foreach ( $targets as $source => $target ) {
			$wpdb->update( Redirections::table(), array( 'target' => $target ), array( 'source' => $source ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		$this->assertSame(
			array(
				'chains' => array( '/a' ),
				'loops'  => array( '/x', '/y' ),
			),
			Redirections::broken_paths()
		);
		$this->assertSame( 'error', array_column( \EoSeo\Site_Audit::run(), null, 'id' )['redirection_paths']['status'] );
	}
}

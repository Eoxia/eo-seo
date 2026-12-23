<?php
/**
 * Log of the 404 errors.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Abilities;
use EoSeo\Not_Found_Log;
use EoSeo\Proposals;

/**
 * Not_Found_Log.
 */
final class NotFoundLogTest extends TestCase {

	/**
	 * Vulnerability probes are not lost pages.
	 *
	 * @dataProvider provide_addresses
	 *
	 * @param string $address  Address.
	 * @param bool   $is_probe Whether it is a probe.
	 */
	public function test_is_probe( string $address, bool $is_probe ): void {
		$this->assertSame( $is_probe, Not_Found_Log::is_probe( $address ) );
	}

	/**
	 * Addresses.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function provide_addresses(): array {
		return array(
			'php file'     => array( '/shell.php', true ),
			'env file'     => array( '/.env', true ),
			'git folder'   => array( '/.git/config', true ),
			'login'        => array( '/wp-login.php', true ),
			'phpmyadmin'   => array( '/phpmyadmin/index', true ),
			'backup'       => array( '/backup.sql', true ),
			'old article'  => array( '/2019/10/old-article', false ),
			'missing page' => array( '/our-services', false ),
			'missing pdf'  => array( '/files/brochure.pdf', false ),
			'with a query' => array( '/page?utm_source=x', false ),
		);
	}

	/**
	 * One row per address, counting the views; the last referrer is kept.
	 */
	public function test_one_row_per_address(): void {
		Not_Found_Log::log( '/lost', 'http://example.org/from' );
		Not_Found_Log::log( '/lost' );
		Not_Found_Log::log( '/other' );

		$rows = Not_Found_Log::query()['rows'];

		$this->assertSame( 2, Not_Found_Log::count_new() );
		$this->assertSame( '/lost', $rows[0]->url );
		$this->assertSame( 2, (int) $rows[0]->hits );
		$this->assertSame( 'http://example.org/from', $rows[0]->referrer );
	}

	/**
	 * Handled addresses leave the counter; a new view brings them back.
	 */
	public function test_handled_and_back(): void {
		Not_Found_Log::log( '/lost' );
		Not_Found_Log::mark_done( '/lost' );

		$this->assertSame( 0, Not_Found_Log::count_new() );
		$this->assertSame( 1, Not_Found_Log::query( Not_Found_Log::STATUS_DONE )['total'] );

		Not_Found_Log::log( '/lost' );

		$this->assertSame( 1, Not_Found_Log::count_new() );
	}

	/**
	 * IDs of the addresses to handle, keyed by address.
	 *
	 * @return array<string, int>
	 */
	private function ids(): array {
		return array_map( 'intval', wp_list_pluck( Not_Found_Log::query()['rows'], 'id', 'url' ) );
	}

	/**
	 * Several rows, or a whole list, change in one query; an ignored address never comes back.
	 */
	public function test_bulk_update(): void {
		global $wpdb;

		foreach ( array( '/a', '/b', '/c', '/d' ) as $url ) {
			Not_Found_Log::log( $url );
		}
		$ids = $this->ids();

		$before = $wpdb->num_queries;
		$this->assertSame( 2, Not_Found_Log::update( array( $ids['/a'], $ids['/b'], $ids['/b'], 0 ), Not_Found_Log::STATUS_IGNORED ) );
		$this->assertLessThanOrEqual( 4, $wpdb->num_queries - $before, 'One query for the rows, the others for the transient.' );
		$this->assertSame( 0, Not_Found_Log::update( array( $ids['/c'] ), 'nonsense' ) );
		$this->assertSame( 2, Not_Found_Log::count_new() );

		Not_Found_Log::log( '/a' );
		$this->assertSame( 2, Not_Found_Log::count_new(), 'Ignored for good.' );
		$this->assertSame( 2, Not_Found_Log::query( Not_Found_Log::STATUS_IGNORED )['total'] );

		$this->assertSame( 2, Not_Found_Log::update_all( Not_Found_Log::STATUS_NEW, Not_Found_Log::STATUS_DONE ) );
		$this->assertSame( 0, Not_Found_Log::count_new() );
		$this->assertSame( 2, Not_Found_Log::update_all( Not_Found_Log::STATUS_IGNORED, 'delete' ) );
		$this->assertSame( 0, Not_Found_Log::update_all( 'nonsense', 'delete' ) );
		$this->assertSame( 2, Not_Found_Log::query( Not_Found_Log::STATUS_DONE )['total'] );
	}

	/**
	 * The suggested redirections of several rows are created at once.
	 */
	public function test_redirect_suggested(): void {
		$this->publish( array( 'post_name' => 'contact-us' ) );
		Not_Found_Log::log( '/old/contact-us' );
		Not_Found_Log::log( '/nothing-like-it' );

		$result = Not_Found_Log::redirect_suggested( array_values( $this->ids() ) );

		$this->assertSame( 1, $result['done'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame( array( '/nothing-like-it' ), array_keys( $this->ids() ) );
	}

	/**
	 * The AI proposes to clear addresses; a person applies. An address waits in one proposal only.
	 */
	public function test_propose_404(): void {
		foreach ( array( '/a.css', '/b.css', '/c.css' ) as $url ) {
			Not_Found_Log::log( $url );
		}
		$ids   = $this->ids();
		$items = Abilities::list_404()['items'];
		$this->assertEqualsCanonicalizing( array_values( $ids ), array_column( $items, 'id' ) );

		$first = Abilities::propose_404(
			array(
				'ids'    => array( $ids['/a.css'], $ids['/b.css'], 999999 ),
				'status' => 'done',
				'reason' => 'Old files',
			)
		);
		$this->assertSame( array( 999999 ), $first['unknown'] );
		$this->assertSame( 3, Not_Found_Log::count_new(), 'Nothing changes before the validation.' );

		$second = Abilities::propose_404(
			array(
				'ids'    => array( $ids['/b.css'], $ids['/c.css'] ),
				'status' => 'ignored',
				'reason' => 'Robots',
			)
		);
		$this->assertSame( array(), $second['replaced'] );
		$this->assertSame( array( '/a.css' ), Proposals::get( $first['proposal'] )['urls'] );
		$this->assertStringContainsString( '/c.css', Proposals::details_html( Proposals::get( $second['proposal'] ) ) );
		Proposals::merge_duplicates();
		$this->assertSame( 2, Proposals::count_pending() );

		$this->assertTrue( Proposals::apply( $second['proposal'] ) );
		$this->assertSame( array( '/a.css' ), array_keys( $this->ids() ) );
		$this->assertSame( 2, Not_Found_Log::query( Not_Found_Log::STATUS_IGNORED )['total'] );

		$unknown = array(
			'ids'    => array( 999999 ),
			'status' => 'done',
		);
		$this->assertWPError( Abilities::propose_404( $unknown ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertWPError( Proposals::apply( $first['proposal'] ) );
	}

	/**
	 * The suggested destination is a published content with the same slug.
	 */
	public function test_suggest_target(): void {
		$this->publish( array( 'post_name' => 'contact-us' ) );

		$this->assertSame( 'http://example.org/contact-us/', Not_Found_Log::suggest_target( '/old/contact-us' ) );
		$this->assertSame( 'http://example.org/contact-us/', Not_Found_Log::suggest_target( '/contact-us.html' ) );
		$this->assertSame( '', Not_Found_Log::suggest_target( '/nothing-like-it' ) );
		$this->assertSame( '', Not_Found_Log::suggest_target( '/ab' ) );
	}

	/**
	 * The purge removes the addresses not seen for longer than the retention delay.
	 */
	public function test_purge(): void {
		global $wpdb;

		Not_Found_Log::log( '/recent' );
		Not_Found_Log::log( '/old' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET last_seen = %s WHERE url = %s', Not_Found_Log::table(), '2000-01-01 00:00:00', '/old' ) );

		Not_Found_Log::purge();

		$this->assertSame( array( '/recent' ), array_map( static fn( $row ) => $row->url, Not_Found_Log::query()['rows'] ) );
	}

	/**
	 * The least viewed addresses go above the maximum.
	 */
	public function test_purge_keeps_a_maximum(): void {
		global $wpdb;

		$values = array();
		for ( $i = 0; $i < Not_Found_Log::MAX_ROWS + 5; $i++ ) {
			$values[] = "('/robot-{$i}', MD5('/robot-{$i}'), 1, UTC_TIMESTAMP(), UTC_TIMESTAMP(), '', 'new')";
		}
		foreach ( array_chunk( $values, 1000 ) as $chunk ) {
			$wpdb->query( 'INSERT INTO ' . Not_Found_Log::table() . ' (url, url_hash, hits, first_seen, last_seen, referrer, status) VALUES ' . implode( ',', $chunk ) ); // phpcs:ignore WordPress.DB
		}
		Not_Found_Log::log( '/lost' );
		Not_Found_Log::log( '/lost' );

		Not_Found_Log::purge();

		$this->assertSame( Not_Found_Log::MAX_ROWS, Not_Found_Log::count_new() );
		$this->assertTrue( Not_Found_Log::is_logged( '/lost' ) );
	}
}

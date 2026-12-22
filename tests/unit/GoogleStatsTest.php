<?php
/**
 * Search Console figures copied into the database. Google is never called: a fake answers.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Google\Connection;
use EoSeo\Google\Crypto;
use EoSeo\Google\Stats;
use EoSeo\Settings;

/**
 * Update, retention, figures of a content, other pages on the same searches.
 */
final class GoogleStatsTest extends TestCase {

	/**
	 * Requests to the Search Console API (decoded bodies).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requests = array();

	/**
	 * Rows answered for "date,page" and "page,query".
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $rows = array();

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->requests = array();
		$this->rows     = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );

		Connection::save_client( '123456789-abcdef.apps.googleusercontent.com', 'secret' );
		Connection::save(
			array(
				'refresh_token' => Crypto::encrypt( 'refresh' ),
				'access_token'  => Crypto::encrypt( 'access' ),
				'expires'       => time() + 3000,
				'property'      => 'sc-domain:example.org',
			)
		);
	}

	/**
	 * Answers the search analytics requests.
	 *
	 * @param mixed                $pre  Short-circuit value.
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  Address.
	 * @return array<string, mixed>
	 */
	public function fake_http( $pre, array $args, string $url ): array {
		$this->assertStringContainsString( '/searchAnalytics/query', $url );
		$body             = json_decode( (string) $args['body'], true );
		$this->requests[] = $body;
		$rows             = $this->rows[ implode( ',', $body['dimensions'] ?? array() ) ] ?? array();

		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( array( 'rows' => array_slice( $rows, (int) ( $body['startRow'] ?? 0 ), (int) $body['rowLimit'] ) ) ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Day N days before the last day of final data.
	 *
	 * @param int $days_before Days before.
	 */
	private static function day( int $days_before ): string {
		return gmdate( 'Y-m-d', time() - ( Stats::DELAY + $days_before ) * DAY_IN_SECONDS );
	}

	/**
	 * A row of search analytics.
	 *
	 * @param string[] $keys        Keys.
	 * @param int      $clicks      Clicks.
	 * @param int      $impressions Impressions.
	 * @param float    $position    Position.
	 * @return array<string, mixed>
	 */
	private static function row( array $keys, int $clicks, int $impressions, float $position ): array {
		return array(
			'keys'        => $keys,
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions ? $clicks / $impressions : 0,
			'position'    => $position,
		);
	}

	/**
	 * The tables are created by the installer.
	 */
	public function test_tables_exist(): void {
		global $wpdb;

		foreach ( array( Stats::pages_table(), Stats::queries_table() ) as $table ) {
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) );
		}
	}

	/**
	 * First update: the whole retention, then only the last days again.
	 */
	public function test_sync_ranges(): void {
		$this->assertTrue( Stats::sync() );

		$first = $this->requests[0];
		$this->assertSame( array( 'date', 'page' ), $first['dimensions'] );
		$this->assertSame( self::day( 0 ), $first['endDate'] );
		$this->assertSame( self::day( Stats::retention() ), $first['startDate'] );
		$this->assertSame( array( 'page', 'query' ), $this->requests[1]['dimensions'] );
		$this->assertSame( Stats::QUERY_ROWS, $this->requests[1]['rowLimit'] );

		$this->requests = array();
		Stats::sync();
		$this->assertSame( self::day( 2 ), $this->requests[0]['startDate'], 'Next updates read the last 3 days again.' );
	}

	/**
	 * Figures of a content, compared with the period before; competing pages on its searches.
	 */
	public function test_for_post(): void {
		$page  = $this->publish( array( 'post_title' => 'Plombier Lyon' ) );
		$other = $this->publish( array( 'post_title' => 'Plombier urgence' ) );
		$url   = get_permalink( $page );
		$url2  = get_permalink( $other );

		$this->rows['date,page']  = array(
			self::row( array( self::day( 0 ), $url ), 10, 100, 4.0 ),
			self::row( array( self::day( 1 ), $url ), 5, 100, 6.0 ),
			self::row( array( self::day( 40 ), $url ), 2, 50, 12.0 ),
			self::row( array( self::day( 0 ), $url2 ), 1, 30, 9.0 ),
		);
		$this->rows['page,query'] = array(
			self::row( array( $url, 'plombier lyon' ), 12, 150, 5.0 ),
			self::row( array( $url, 'plombier pas cher' ), 3, 50, 8.0 ),
			self::row( array( $url2, 'plombier lyon' ), 1, 30, 9.0 ),
		);

		$this->assertTrue( Stats::sync() );

		$stats = Stats::for_post( $page->ID, 'Plombier Lyon' );
		$this->assertSame( 15, $stats['current']['clicks'] );
		$this->assertSame( 200, $stats['current']['impressions'] );
		$this->assertSame( 5.0, $stats['current']['position'] );
		$this->assertSame( 2, $stats['previous']['clicks'] );
		$this->assertSame( 'plombier lyon', $stats['top_query']['query'] );
		$this->assertSame( 12, $stats['keyphrase']['stats']['clicks'] );
		$this->assertSame( 2, $stats['query_count'] );

		$this->assertCount( 1, $stats['competitors'] );
		$this->assertSame( 'plombier lyon', $stats['competitors'][0]['query'] );
		$this->assertSame( $other->ID, $stats['competitors'][0]['pages'][0]['post_id'] );
		$this->assertSame( 'Plombier urgence', $stats['competitors'][0]['pages'][0]['title'] );

		// A keyphrase Google does not show the page on.
		$this->assertNull( Stats::for_post( $page->ID, 'chauffagiste' )['keyphrase']['stats'] );
	}

	/**
	 * Suggestions: keyphrase Google does not show, low click-through rate, searches close to the
	 * top, other page on the same search, drop of clicks.
	 */
	public function test_insights(): void {
		$page  = $this->publish( array( 'post_title' => 'Plombier Lyon' ) );
		$other = $this->publish( array( 'post_title' => 'Plombier urgence' ) );
		$url   = get_permalink( $page );

		$this->rows['date,page']  = array(
			self::row( array( self::day( 0 ), $url ), 2, 400, 6.0 ),
			self::row( array( self::day( 35 ), $url ), 30, 400, 3.0 ),
		);
		$this->rows['page,query'] = array(
			self::row( array( $url, 'plombier lyon' ), 2, 300, 8.0 ),
			self::row( array( get_permalink( $other ), 'plombier lyon' ), 1, 50, 12.0 ),
		);
		Stats::sync();

		$ids = array_column( \EoSeo\Google\Insights::for_post( Stats::for_post( $page->ID, 'chauffagiste lyon' ), $page ), 'id' );
		$this->assertSame( array( 'keyphrase_missing', 'low_ctr', 'almost_top', 'cannibalization', 'clicks_drop' ), $ids );

		// A page Google shows on no search.
		$empty = $this->publish();
		$ids   = array_column( \EoSeo\Google\Insights::for_post( Stats::for_post( $empty->ID ), $empty ), 'id' );
		$this->assertSame( array( 'no_impressions' ), $ids );
	}

	/**
	 * Route of the editor: figures for the people who can edit the content.
	 */
	public function test_rest_route(): void {
		$page = $this->publish();
		Stats::sync();

		$response = rest_do_request( new \WP_REST_Request( 'GET', '/eo-seo/v1/google/' . $page->ID ) );
		$data     = $response->get_data();
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['connected'] );
		$this->assertNotEmpty( $data['settings_url'] );
		$this->assertSame( 0, $data['stats']['current']['impressions'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/eo-seo/v1/google/' . $page->ID ) )->get_status() );
	}

	/**
	 * Nothing copied yet: no figures.
	 */
	public function test_for_post_before_sync(): void {
		$this->assertNull( Stats::for_post( 1 ) );
	}

	/**
	 * Days older than the retention are deleted.
	 */
	public function test_purge(): void {
		global $wpdb;

		$url                     = home_url( '/a/' );
		$this->rows['date,page'] = array(
			self::row( array( self::day( 0 ), $url ), 1, 10, 3.0 ),
			self::row( array( self::day( 100 ), $url ), 1, 10, 3.0 ),
		);
		Stats::sync();
		$this->assertSame( 2, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Stats::pages_table() ) ) );

		Settings::update( array( 'gsc_retention' => 60 ), 'test' );
		Stats::purge();
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Stats::pages_table() ) ) );
	}

	/**
	 * Retention between 60 and 480 days, 180 by default.
	 */
	public function test_retention_setting(): void {
		$this->assertSame( 180, Settings::get( 'gsc_retention' ) );
		Settings::update( array( 'gsc_retention' => 5 ), 'test' );
		$this->assertSame( 60, Settings::get( 'gsc_retention' ) );
		Settings::update( array( 'gsc_retention' => 9999 ), 'test' );
		$this->assertSame( 480, Settings::get( 'gsc_retention' ) );
	}

	/**
	 * Another property: the figures of the old one are emptied.
	 */
	public function test_property_change_clears(): void {
		global $wpdb;

		$this->rows['date,page'] = array( self::row( array( self::day( 0 ), home_url( '/a/' ) ), 1, 10, 3.0 ) );
		Stats::sync();
		$this->rows = array();

		Connection::save( array( 'property' => 'sc-domain:other.org' ) );
		Stats::sync();

		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Stats::pages_table() ) ) );
		$this->assertSame( 'sc-domain:other.org', Stats::state()['property'] );
	}

	/**
	 * Without connection, nothing is requested.
	 */
	public function test_sync_needs_connection(): void {
		Connection::save( array( 'refresh_token' => '' ) );

		$this->assertWPError( Stats::sync() );
		$this->assertSame( array(), $this->requests );
	}
}

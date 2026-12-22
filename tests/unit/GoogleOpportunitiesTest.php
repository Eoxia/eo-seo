<?php
/**
 * Google opportunities of the whole site (dashboard card). Google is never called: a fake answers.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin\Dashboard_Page;
use EoSeo\Google\Connection;
use EoSeo\Google\Crypto;
use EoSeo\Google\Opportunities;
use EoSeo\Google\Stats;

/**
 * Detection of each type, estimated gain, order, cache, dashboard card.
 */
final class GoogleOpportunitiesTest extends TestCase {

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
		$this->rows = array();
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
		Opportunities::flush();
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
		$body = json_decode( (string) $args['body'], true );
		$rows = $this->rows[ implode( ',', $body['dimensions'] ?? array() ) ] ?? array();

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
	 * A site with one opportunity of each type.
	 *
	 * @return array<string, \WP_Post>
	 */
	private function site(): array {
		$posts = array(
			'title'  => $this->publish( array( 'post_title' => 'Plombier Lyon' ) ),
			'drop'   => $this->publish( array( 'post_title' => 'Chauffe-eau' ) ),
			'other'  => $this->publish( array( 'post_title' => 'Plombier urgence' ) ),
			'hidden' => $this->publish(
				array(
					'post_title' => 'Ancienne page',
					'post_date'  => gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ),
				)
			),
		);
		update_post_meta( $posts['title']->ID, '_eo_seo_focus_keyword', 'débouchage lyon' );
		// Saved by the editor with the switch off: still indexed, so invisible. Hidden ones are not listed.
		update_post_meta( $posts['hidden']->ID, '_eo_seo_noindex', '' );
		$noindex = $this->publish( array( 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ) ) );
		update_post_meta( $noindex->ID, '_eo_seo_noindex', '1' );
		$url = array_map( 'get_permalink', $posts );

		$this->rows['date,page']  = array(
			// Position 3, 1,000 impressions, 5 clicks: expected 10 %, gain 1,000 × (10 % − 0.5 %) = 95.
			self::row( array( self::day( 0 ), $url['title'] ), 5, 1000, 3.0 ),
			// 40 clicks the 28 days before, 10 now: gain 30.
			self::row( array( self::day( 0 ), $url['drop'] ), 10, 50, 15.0 ),
			self::row( array( self::day( 35 ), $url['drop'] ), 40, 400, 6.0 ),
		);
		$this->rows['page,query'] = array(
			self::row( array( $url['title'], 'plombier' ), 4, 100, 3.0 ),
			// Second page on "plombier" with a third of the impressions: gain 50 × 10 % = 5.
			self::row( array( $url['other'], 'plombier' ), 0, 50, 4.0 ),
			// Position 8 with 200 impressions: gain 200 × (10 % − 1 %) = 18.
			self::row( array( $url['drop'], 'chauffe-eau' ), 2, 200, 8.0 ),
		);
		Stats::sync();

		return $posts;
	}

	/**
	 * The expected click-through rate goes down with the position.
	 */
	public function test_expected_ctr(): void {
		$this->assertSame( 0.28, Opportunities::expected_ctr( 1.2 ) );
		$this->assertSame( 0.10, Opportunities::expected_ctr( 3.4 ) );
		$this->assertSame( 0.01, Opportunities::expected_ctr( 15 ) );
		$this->assertSame( 0.002, Opportunities::expected_ctr( 40 ) );
		$this->assertSame( 0.28, Opportunities::expected_ctr( 0 ) );
	}

	/**
	 * One opportunity of each type, the biggest gain first.
	 */
	public function test_detects_and_sorts(): void {
		$posts = $this->site();
		$data  = Opportunities::compute();

		$this->assertNotNull( $data );
		$found = array_map( static fn( array $item ): array => array( $item['type'], $item['post_id'], $item['gain'] ), $data['items'] );
		$this->assertSame(
			array(
				array( 'title', $posts['title']->ID, 95 ),
				array( 'drop', $posts['drop']->ID, 30 ),
				array( 'almost_top', $posts['drop']->ID, 18 ),
				array( 'cannibalization', $posts['title']->ID, 5 ),
				array( 'keyphrase', $posts['title']->ID, 0 ),
				array( 'invisible', $posts['hidden']->ID, 0 ),
			),
			$found
		);
		$this->assertSame( 'Plombier Lyon', $data['items'][0]['title'] );
		$this->assertSame( 1, $data['counts']['invisible'] );
		$this->assertSame( 15, $data['site']['current']['clicks'] );
		$this->assertSame( 40, $data['site']['previous']['clicks'] );
	}

	/**
	 * Without any impression on the site, no page is called invisible (the figures are not there yet).
	 */
	public function test_no_invisible_without_impressions(): void {
		$this->publish( array( 'post_date' => gmdate( 'Y-m-d H:i:s', time() - 120 * DAY_IN_SECONDS ) ) );
		Stats::sync();

		$data = Opportunities::compute();
		$this->assertNotNull( $data );
		$this->assertSame( array(), $data['items'] );
	}

	/**
	 * Cached until the next update; nothing before the first copy.
	 */
	public function test_cache(): void {
		$this->assertNull( Opportunities::get() );

		$this->site();
		$first = Opportunities::get();
		$this->assertSame( $first, get_transient( Opportunities::TRANSIENT ) );

		Stats::clear();
		$this->assertFalse( get_transient( Opportunities::TRANSIENT ) );
		$this->assertNull( Opportunities::get() );
	}

	/**
	 * The dashboard card lists the opportunities, with a link to the Google tab of the editor.
	 */
	public function test_dashboard_card(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$posts = $this->site();

		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'data-eo-seo-opps', $html );
		$this->assertStringContainsString( 'Title to rewrite', $html );
		$this->assertStringContainsString( esc_url( add_query_arg( 'eo-seo', 'google', get_edit_post_link( $posts['title']->ID, 'raw' ) ) ), $html );

		// No property: an invitation to connect instead.
		Connection::save( array( 'property' => '' ) );
		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Connect Search Console', $html );
		$this->assertStringNotContainsString( 'Title to rewrite', $html );
	}
}

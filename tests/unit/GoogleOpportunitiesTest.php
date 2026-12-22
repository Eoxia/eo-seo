<?php
/**
 * Google opportunities of the whole site (dashboard card). Google is never called: a fake answers.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin_Bar;
use EoSeo\Admin\Dashboard_Page;
use EoSeo\Admin\Google_Column;
use EoSeo\Google\Connection;
use EoSeo\Google\Crypto;
use EoSeo\Google\Insights;
use EoSeo\Google\Opportunities;
use EoSeo\Google\Stats;

/**
 * Detection of each type, estimated gain, order, cache, dashboard card, "Clicks" column of the lists.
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
		// Each change has its tooltip: both values, linked for the screen readers.
		$this->assertStringContainsString( 'aria-describedby="eo-seo-change-search-0"', $html );
		$this->assertMatchesRegularExpression( '#id="eo-seo-change-search-0".*?28 days before</span> <strong>40<#s', $html );
		$this->assertStringContainsString( esc_url( add_query_arg( 'eo-seo', 'google', get_edit_post_link( $posts['title']->ID, 'raw' ) ) ), $html );

		// No property: an invitation to connect instead.
		Connection::save( array( 'property' => '' ) );
		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Connect Search Console', $html );
		$this->assertStringNotContainsString( 'Title to rewrite', $html );
	}
	/**
	 * Clicks of several contents in one query, with those of the 28 days before.
	 */
	public function test_totals_by_post(): void {
		$posts  = $this->site();
		$totals = Stats::totals_by_post( array( $posts['title']->ID, $posts['drop']->ID, $posts['hidden']->ID ) );

		$this->assertSame(
			array(
				'clicks'      => 5,
				'impressions' => 1000,
				'position'    => 3.0,
				'previous'    => 0,
			),
			$totals[ $posts['title']->ID ]
		);
		$this->assertSame( 10, $totals[ $posts['drop']->ID ]['clicks'] );
		$this->assertSame( 40, $totals[ $posts['drop']->ID ]['previous'] );
		$this->assertArrayNotHasKey( $posts['hidden']->ID, $totals );
		$this->assertSame( array(), Stats::totals_by_post( array() ) );
	}

	/**
	 * The "Clicks" column: after the SEO column, the clicks with their change, a link to the Google tab.
	 */
	public function test_list_column(): void {
		global $wp_query;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertFalse( Google_Column::enabled() ); // No figures yet.
		$posts = $this->site();
		$this->assertTrue( Google_Column::enabled() );

		$this->assertSame(
			array( 'cb', 'title', 'eo_seo', Google_Column::COLUMN, 'date' ),
			array_keys( Google_Column::columns( array_fill_keys( array( 'cb', 'title', 'eo_seo', 'date' ), '' ) ) )
		);
		$this->assertSame( array( 'title', Google_Column::COLUMN, 'date' ), array_keys( Google_Column::columns( array_fill_keys( array( 'title', 'date' ), '' ) ) ) );

		$draft = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Query of the list.
		$wp_query = new \WP_Query(
			array(
				'post_type'   => 'page',
				'post_status' => 'any',
				'post__in'    => array( $posts['title']->ID, $posts['drop']->ID, $draft ),
			)
		);
		( new \ReflectionProperty( Google_Column::class, 'totals' ) )->setValue( null, null );

		$cell = static function ( int $post_id ): string {
			ob_start();
			Google_Column::cell( Google_Column::COLUMN, $post_id );
			return (string) ob_get_clean();
		};

		$html = $cell( $posts['title']->ID );
		$this->assertStringContainsString( '>5</a>', $html );
		$this->assertStringContainsString( esc_url( add_query_arg( 'eo-seo', 'google', get_edit_post_link( $posts['title']->ID, 'raw' ) ) ), $html );
		// Tooltip: linked to the figure, with one line per figure.
		$tip = 'eo-seo-clicks-tip-' . $posts['title']->ID;
		$this->assertStringContainsString( 'aria-describedby="' . $tip . '"', $html );
		$this->assertStringContainsString( 'id="' . $tip . '"', $html );
		$this->assertStringContainsString( '<strong>1,000</strong>', $html );
		$this->assertStringContainsString( '<strong>0.5 %</strong>', $html );
		$this->assertStringNotContainsString( ' title=', $html );
		$this->assertStringContainsString( 'Google showed this page on no search.', $cell( $posts['other']->ID ) );
		$this->assertStringContainsString( '▼ 75 %', $cell( $posts['drop']->ID ) );
		$this->assertStringContainsString( 'Not published', $cell( $draft ) );
	}

	/**
	 * Sorted by clicks: the most clicked first, contents Google never showed last.
	 */
	public function test_list_sort(): void {
		$posts = $this->site();
		set_current_screen( 'edit-page' );
		add_filter( 'posts_clauses', array( Google_Column::class, 'sort' ), 10, 2 ); // Hooked by the admin, not loaded here.

		$previous                = $GLOBALS['wp_the_query'];
		$query                   = new \WP_Query();
		$GLOBALS['wp_the_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Main query of the list.
		$ids                     = $query->query(
			array(
				'post_type'      => 'page',
				'orderby'        => Google_Column::COLUMN,
				'order'          => 'desc',
				'fields'         => 'ids',
				'posts_per_page' => -1,
			)
		);
		$GLOBALS['wp_the_query'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored.
		set_current_screen( 'front' );

		$this->assertSame( array( $posts['drop']->ID, $posts['title']->ID ), array_slice( $ids, 0, 2 ) );
	}

	/**
	 * One suggestion is kept: problems first, good news last.
	 */
	public function test_main_insight(): void {
		$items = array_map(
			static fn( array $item ): array => array(
				'id'      => $item[0],
				'level'   => $item[1],
				'message' => '',
			),
			array( array( 'keyphrase_top', 'good' ), array( 'no_keyphrase', 'improve' ), array( 'almost_top', 'improve' ), array( 'clicks_drop', 'problem' ) )
		);

		$this->assertSame( 'clicks_drop', Insights::main( $items )['id'] );
		$this->assertSame( 'almost_top', Insights::main( array_slice( $items, 0, 3 ) )['id'] );
		$this->assertSame( 'keyphrase_top', Insights::main( array_slice( $items, 0, 1 ) )['id'] );
		$this->assertNull( Insights::main( array() ) );
	}

	/**
	 * Nodes of the admin bar on the page of a content.
	 *
	 * @param \WP_Post $post Content.
	 */
	private function admin_bar( \WP_Post $post ): \WP_Admin_Bar {
		require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
		add_filter( 'show_admin_bar', '__return_true' );
		$this->go_to( get_permalink( $post ) );
		( new \ReflectionProperty( Admin_Bar::class, 'subject' ) )->setValue( null, null );
		$bar = new \WP_Admin_Bar();
		Admin_Bar::menu( $bar );

		return $bar;
	}

	/**
	 * Admin bar: the figures in the menu, one line when Google never showed the page, nothing without figures.
	 */
	public function test_admin_bar(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$bar = $this->admin_bar( $this->publish() );
		$this->assertNotNull( $bar->get_node( 'eo-seo' ) );
		$this->assertNull( $bar->get_node( 'eo-seo-google' ) );

		$posts = $this->site();
		$bar   = $this->admin_bar( $posts['drop'] );
		$html  = $bar->get_node( 'eo-seo-google-figures' )->title;
		$this->assertStringContainsString( '10 clicks', $html );
		$this->assertStringContainsString( '▼ 75 %', $html );
		$this->assertStringContainsString( '50 impressions · average position 15.0', $html );
		$this->assertStringContainsString( 'chauffe-eau', $bar->get_node( 'eo-seo-google-queries' )->title );
		$this->assertStringContainsString( 'Clicks are dropping', $bar->get_node( 'eo-seo-google-insight' )->title );
		$this->assertStringContainsString( 'eo-seo=google', $bar->get_node( 'eo-seo-google-open' )->href );
		$this->assertStringNotContainsString( 'clicks', $bar->get_node( 'eo-seo' )->title );

		$bar = $this->admin_bar( $posts['hidden'] );
		$this->assertNotNull( $bar->get_node( 'eo-seo-google-insight' ) );
		$this->assertNull( $bar->get_node( 'eo-seo-google-figures' ) );
		$this->assertNull( $bar->get_node( 'eo-seo-google-open' ) );
	}

	/**
	 * Ability list-opportunities: figures of the site, filter, current title, proposal already waiting.
	 */
	public function test_ability_list_opportunities(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ability = wp_get_ability( 'eo-seo/list-opportunities' );

		$result = $ability->execute( array() );
		$this->assertFalse( $result['available'] );
		$this->assertStringContainsString( 'not copied yet', $result['reason'] );

		$posts  = $this->site();
		$result = $ability->execute( array() );
		$this->assertTrue( $result['available'] );
		$this->assertSame( 15, $result['site']['current']['clicks'] );
		$this->assertSame( 40, $result['site']['previous']['clicks'] );
		$this->assertSame( 6, $result['total'] );
		$this->assertSame( 'title', $result['items'][0]['type'] );
		$this->assertSame( 95, $result['items'][0]['estimated_gain'] );
		$this->assertStringContainsString( 'Plombier Lyon', $result['items'][0]['seo_title'] );
		$this->assertFalse( $result['items'][0]['pending_proposal'] );

		// The whole way: the AI proposes a title, nothing changes, and the content is flagged.
		$proposed = wp_get_ability( 'eo-seo/propose-seo' )->execute(
			array(
				'items' => array(
					array(
						'type'   => 'post',
						'id'     => $posts['title']->ID,
						'fields' => array( 'title' => 'Plombier à Lyon : devis gratuit' ),
						'reason' => '1,000 impressions, 5 clicks.',
					),
				),
			)
		);
		$this->assertCount( 1, $proposed['proposals'] );
		$result = $ability->execute( array( 'type' => 'title' ) );
		$this->assertSame( 1, $result['total'] );
		$this->assertTrue( $result['items'][0]['pending_proposal'] );
		$this->assertStringNotContainsString( 'devis', $result['items'][0]['seo_title'] );

		$this->assertSame( array(), $ability->execute( array( 'page' => 2 ) )['items'] );
		$this->assertWPError( $ability->execute( array( 'type' => 'other' ) ) );
	}

	/**
	 * Ability get-google-stats: figures, searches, focus keyphrase, competing pages, suggestions.
	 */
	public function test_ability_get_google_stats(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$posts   = $this->site();
		$ability = wp_get_ability( 'eo-seo/get-google-stats' );

		$result = $ability->execute( array( 'url' => get_permalink( $posts['title'] ) ) );
		$this->assertSame( $posts['title']->ID, $result['id'] );
		$this->assertSame( 0.5, $result['current']['ctr_percent'] );
		$this->assertNull( $result['previous']['position'] );
		$this->assertSame( 'plombier', $result['queries'][0]['query'] );
		$this->assertSame( 'débouchage lyon', $result['focus_keyword'] );
		$this->assertNull( $result['focus_keyword_now'] );
		$this->assertSame( $posts['other']->ID, $result['competing_pages'][0]['pages'][0]['id'] );
		$this->assertContains( 'low_ctr', array_column( $result['suggestions'], 'id' ) );

		$this->assertWPError( $ability->execute( array( 'id' => 999999 ) ) );

		// Not connected any more: the reason, and still the current title.
		Connection::save( array( 'property' => '' ) );
		$result = $ability->execute( array( 'id' => $posts['title']->ID ) );
		$this->assertFalse( $result['available'] );
		$this->assertStringContainsString( 'property', $result['reason'] );
		$this->assertArrayNotHasKey( 'current', $result );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertWPError( $ability->execute( array( 'id' => $posts['title']->ID ) ) );
		$this->assertWPError( wp_get_ability( 'eo-seo/list-opportunities' )->execute( array() ) );
	}
}

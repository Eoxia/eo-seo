<?php
/**
 * Google Analytics through Site Kit. Site Kit is replaced by a fake REST route: Google is never called.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin\Dashboard_Page;
use EoSeo\Google\Analytics;
use EoSeo\Google\Insights;

/**
 * Consent, access, copy, daily update, screens and abilities.
 */
final class GoogleAnalyticsTest extends TestCase {

	/**
	 * Answer of the fake Site Kit.
	 *
	 * @var mixed
	 */
	private $answer = array();

	/**
	 * Requests received by the fake Site Kit.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $requests = array();

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
			define( 'GOOGLESITEKIT_VERSION', 'test' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- Site Kit.
		}
		$this->answer   = array();
		$this->requests = array();
		add_filter( 'googlesitekit_is_module_connected', '__return_true' );
		// Site Kit gives its capabilities to the administrators of the tests only.
		add_filter(
			'user_has_cap',
			static function ( array $caps ): array {
				if ( ! empty( $caps['manage_options'] ) ) {
					$caps['googlesitekit_view_authenticated_dashboard'] = true;
				}
				return $caps;
			}
		);

		$GLOBALS['wp_rest_server'] = null;
		add_action(
			'rest_api_init',
			function (): void {
				register_rest_route(
					'google-site-kit/v1',
					'/modules/analytics-4/data/report',
					array(
						'methods'             => 'GET',
						'callback'            => function ( \WP_REST_Request $request ) {
							$this->requests[] = $request->get_params();
							return $this->answer;
						},
						'permission_callback' => '__return_true',
					)
				);
			}
		);
	}

	/**
	 * Runs after each test.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * A row of the report.
	 *
	 * @param string $path     Landing page.
	 * @param int    $sessions Visits.
	 * @param int    $engaged  Engaged visits.
	 * @param float  $duration Average duration.
	 * @param int    $events   Key events.
	 * @param int    $range    0: the period, 1: the one before.
	 * @return array<string, mixed>
	 */
	private static function row( string $path, int $sessions, int $engaged, float $duration, int $events, int $range = 0 ): array {
		$value = static fn( $v ): array => array( 'value' => (string) $v );

		return array(
			'dimensionValues' => array( $value( $path ), $value( 'date_range_' . $range ) ),
			'metricValues'    => array_map( $value, array( $sessions, $engaged, $duration, $events ) ),
		);
	}

	/**
	 * Path of a content.
	 *
	 * @param \WP_Post $post Content.
	 */
	private static function path( \WP_Post $post ): string {
		return (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
	}

	/**
	 * Nothing is read before an administrator agrees.
	 */
	public function test_nothing_without_consent(): void {
		$this->assertSame( 'ready', Analytics::status() );
		$this->assertFalse( Analytics::should_refresh() );
		$this->assertWPError( Analytics::refresh() );
		$this->assertNull( Analytics::for_site() );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * Copy: both spellings of an address added up, durations weighted, period before, unknown pages left out.
	 */
	public function test_copy(): void {
		$page         = $this->publish( array( 'post_title' => 'Services' ) );
		$path         = self::path( $page );
		$this->answer = array(
			'rows' => array(
				self::row( $path, 90, 27, 20.0, 2 ),
				self::row( untrailingslashit( $path ), 10, 3, 120.0, 1 ),
				self::row( $path, 50, 25, 30.0, 0, 1 ),
				self::row( '/somewhere-else/', 100, 80, 60.0, 5 ),
				self::row( '(not set)', 40, 0, 0.0, 0 ),
			),
		);

		$this->assertTrue( Analytics::enable() );
		$this->assertSame( array( 'sessionDefaultChannelGroup' => 'Organic Search' ), $this->requests[0]['dimensionFilters'] );

		$post = Analytics::for_post( $page->ID );
		$this->assertSame( 100, $post['sessions'] );
		$this->assertSame( 50, $post['previous'] );
		$this->assertSame( 0.3, $post['engagement'] );
		$this->assertSame( 30.0, $post['duration'] );
		$this->assertSame( 3, $post['key_events'] );
		$this->assertSame( 200, Analytics::for_site()['sessions'] );

		$insights = Insights::for_visits( $post );
		$this->assertSame( 'low_engagement', $insights[0]['id'] );
		$this->assertSame( array(), Insights::for_visits( array( 'sessions' => 49 ) + $post ) );
		$this->assertSame( array(), Insights::for_visits( array( 'engagement' => 0.4 ) + $post ) );

		// Turned off: the copy is deleted.
		Analytics::disable();
		$this->assertNull( Analytics::for_post( $page->ID ) );
		$this->assertFalse( Analytics::state()['enabled'] );
	}

	/**
	 * An error of Site Kit keeps the last figures, is reported, and is not tried again at once.
	 */
	public function test_error_keeps_the_figures(): void {
		$page         = $this->publish();
		$this->answer = array( 'rows' => array( self::row( self::path( $page ), 12, 6, 10.0, 0 ) ) );
		Analytics::enable();

		$this->answer = new \WP_Error( 'forbidden', 'Access <b>lost</b>.', array( 'status' => 403 ) );
		$result       = Analytics::refresh();
		$this->assertWPError( $result );
		$this->assertStringContainsString( 'Access lost.', Analytics::state()['error'] );
		$this->assertSame( 12, Analytics::for_post( $page->ID )['sessions'] );

		$state = Analytics::state();
		update_option( Analytics::OPTION, array( 'time' => time() - 2 * DAY_IN_SECONDS ) + $state );
		$this->assertFalse( Analytics::should_refresh(), 'Tried less than an hour ago.' );
		update_option(
			Analytics::OPTION,
			array(
				'time'    => time() - 2 * DAY_IN_SECONDS,
				'attempt' => time() - 2 * HOUR_IN_SECONDS,
			) + $state
		);
		$this->assertTrue( Analytics::should_refresh() );
	}

	/**
	 * The REST route updates old figures, and does nothing for the people without access in Site Kit.
	 */
	public function test_daily_update_route(): void {
		Analytics::enable();
		$route = static fn() => rest_do_request( new \WP_REST_Request( 'POST', '/eo-seo/v1/analytics/refresh' ) );
		$this->assertFalse( $route()->get_data()['updated'], 'Fresh figures.' );

		update_option(
			Analytics::OPTION,
			array(
				'time'    => time() - 2 * DAY_IN_SECONDS,
				'attempt' => 0,
			) + Analytics::state()
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'denied', Analytics::status() );
		$this->assertFalse( $route()->get_data()['updated'] );
		$this->assertCount( 1, $this->requests );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $route()->get_status() );

		wp_set_current_user( self::$admin_id );
		$this->assertTrue( $route()->get_data()['updated'] );
		$this->assertCount( 2, $this->requests );
	}

	/**
	 * Figures in the dashboard, the editor and the abilities, even without Search Console.
	 */
	public function test_screens(): void {
		$page         = $this->publish( array( 'post_title' => 'Services' ) );
		$this->answer = array( 'rows' => array( self::row( self::path( $page ), 80, 16, 75.0, 4 ) ) );
		Analytics::enable();

		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'Once on the site', $html );
		$this->assertStringContainsString( '1 min 15 s', $html );
		$this->assertStringContainsString( 'Connect Search Console', $html );

		$data = rest_do_request( new \WP_REST_Request( 'GET', '/eo-seo/v1/google/' . $page->ID ) )->get_data();
		$this->assertSame( 80, $data['analytics']['sessions'] );
		$this->assertSame( array( 'low_engagement' ), array_column( $data['insights'], 'id' ) );
		$this->assertFalse( $data['refresh'] );

		$stats = wp_get_ability( 'eo-seo/get-google-stats' )->execute( array( 'id' => $page->ID ) );
		$this->assertFalse( $stats['available'] );
		$this->assertSame( 20.0, $stats['analytics']['engaged_percent'] );
	}
}

<?php
/**
 * Speed of the home page through Site Kit. Site Kit is replaced by a fake REST route: Google is never called.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin\Dashboard_Page;
use EoSeo\Google\Page_Speed;
use EoSeo\Site_Audit;

/**
 * Consent, access, measure, figures and screens.
 */
final class PageSpeedTest extends TestCase {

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
		$this->answer = array(
			'loadingExperience' => array(
				'metrics' => array(
					'LARGEST_CONTENTFUL_PAINT_MS'   => array( 'percentile' => 2100 ),
					'INTERACTION_TO_NEXT_PAINT'     => array( 'percentile' => 650 ),
					'CUMULATIVE_LAYOUT_SHIFT_SCORE' => array( 'percentile' => 12 ),
				),
			),
			'lighthouseResult'  => array(
				'categories' => array( 'performance' => array( 'score' => 0.42 ) ),
				'audits'     => array(
					'largest-contentful-paint' => array( 'numericValue' => 5210.6 ),
					'cumulative-layout-shift'  => array( 'numericValue' => 0.0123 ),
					'total-blocking-time'      => array( 'numericValue' => 150 ),
				),
			),
		);
		add_filter( 'googlesitekit_is_module_connected', '__return_true' );
		add_filter(
			'user_has_cap',
			static function ( array $caps ): array {
				if ( ! empty( $caps['manage_options'] ) ) {
					$caps['googlesitekit_view_authenticated_dashboard'] = true;
				}
				return $caps;
			}
		);

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- New REST server, with the fake route.
		add_action(
			'rest_api_init',
			function (): void {
				register_rest_route(
					'google-site-kit/v1',
					'/modules/pagespeed-insights/data/pagespeed',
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
		wp_set_current_user( self::$admin_id );
	}

	/**
	 * Runs after each test.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- New REST server, with the fake route.
		parent::tear_down();
	}

	/**
	 * Answer of our own route.
	 *
	 * @param string $device Device.
	 */
	private static function ask( string $device ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/eo-seo/v1/page-speed' );
		$request->set_param( 'device', $device );

		return rest_do_request( $request );
	}

	/**
	 * Nothing is asked before an administrator agreed.
	 */
	public function test_consent(): void {
		$this->assertSame( 403, self::ask( 'mobile' )->get_status() );
		$this->assertFalse( Page_Speed::should_refresh() );
		$this->assertSame( array(), $this->requests );

		Page_Speed::enable();
		$this->assertTrue( Page_Speed::should_refresh() );
		$this->assertSame( 200, self::ask( 'mobile' )->get_status() );
		$this->assertSame( 400, self::ask( 'watch' )->get_status() );
		$this->assertSame(
			array(
				array(
					'strategy' => 'mobile',
					'url'      => home_url( '/' ),
				),
			),
			$this->requests
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, self::ask( 'mobile' )->get_status() );
	}

	/**
	 * Real visitors and simulated visit stay apart, with the limits of Google.
	 */
	public function test_figures(): void {
		Page_Speed::enable();
		Page_Speed::measure( 'mobile' );
		Page_Speed::measure( 'desktop' );

		$mobile = Page_Speed::report()['mobile'];
		$this->assertSame( array( 42, 'problem' ), array( $mobile['score'], $mobile['level'] ) );
		$this->assertSame( array( '2.1 s', '650 ms', '0.12' ), array_column( $mobile['field'], 'value' ) );
		$this->assertSame( array( 'good', 'problem', 'improve' ), array_column( $mobile['field'], 'level' ) );
		$this->assertSame( array( '5.2 s', '0.01', '150 ms' ), array_column( $mobile['lab'], 'value' ) );
		$this->assertFalse( Page_Speed::should_refresh() );

		$this->assertSame( 'error', array_column( Site_Audit::run(), null, 'id' )['page_speed']['status'] );

		// Few visits: no figure of real visitors.
		unset( $this->answer['loadingExperience'] );
		Page_Speed::measure( 'mobile' );
		$this->assertSame( array(), Page_Speed::report()['mobile']['field'] );

		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '42/100', $html );
		$this->assertStringContainsString( 'data-eo-seo-speed-measure', $html );

		Page_Speed::disable();
		$this->assertSame( array(), Page_Speed::report() );
	}

	/**
	 * A failure keeps the last measures and says why.
	 */
	public function test_failure(): void {
		Page_Speed::enable();
		Page_Speed::measure( 'mobile' );

		$this->answer = new \WP_Error( 'quota', 'Quota exceeded.', array( 'status' => 429 ) );
		$result       = Page_Speed::measure( 'mobile' );
		$this->assertStringContainsString( 'Quota exceeded.', $result->get_error_message() );
		$this->assertSame( 42, Page_Speed::report()['mobile']['score'] );
		$this->assertNotSame( '', Page_Speed::state()['error'] );

		$this->answer = array( 'unexpected' => true );
		$this->assertWPError( Page_Speed::measure( 'mobile' ) );
	}

	/**
	 * Site Kit without the module, or absent: the dashboard says it, without error.
	 */
	public function test_without_the_module(): void {
		remove_filter( 'googlesitekit_is_module_connected', '__return_true' );

		$this->assertSame( 'disconnected', Page_Speed::status() );
		ob_start();
		Dashboard_Page::render();
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( 'PageSpeed Insights is not connected', $html );
		$this->assertStringNotContainsString( 'eo_seo_page_speed"', $html );
	}
}

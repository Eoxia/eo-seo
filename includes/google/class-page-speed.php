<?php
/**
 * Speed of the home page, measured by PageSpeed Insights through Site Kit.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Score and Core Web Vitals of the home page, on mobile and on desktop. EO SEO never calls Google
 * itself: it asks Site Kit, on its REST API, with the access of the person logged in, and only once
 * an administrator agreed (dashboard). A measure takes up to a minute: it is run from the open
 * dashboard, one device at a time, never while a page loads.
 *
 * Two kinds of figures, never mixed: "field" (what the visitors who use Chrome had over the last
 * 28 days, the one Google uses, missing on the sites with few visits) and "lab" (one simulated visit).
 */
final class Page_Speed {

	/**
	 * Choice of the administrator and last measures (option, not autoloaded).
	 */
	public const OPTION = 'eo_seo_page_speed';

	/**
	 * Devices.
	 */
	public const DEVICES = array( 'mobile', 'desktop' );

	/**
	 * Limits given by Google: good up to the first, poor above the second.
	 */
	private const LIMITS = array(
		'lcp' => array( 2500, 4000 ),
		'inp' => array( 200, 500 ),
		'cls' => array( 0.1, 0.25 ),
		'tbt' => array( 200, 600 ),
	);

	/**
	 * Module of Site Kit.
	 */
	private const MODULE = 'pagespeed-insights';

	/**
	 * State and measures.
	 *
	 * @return array{enabled: bool, attempt: int, error: string, results: array<string, array<string, mixed>>}
	 */
	public static function state(): array {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'enabled' => false,
				'attempt' => 0,
				'error'   => '',
				'results' => array(),
			)
		);
	}

	/**
	 * What Site Kit allows the current user.
	 *
	 * @return string absent, disconnected (module not set up), denied or ready.
	 */
	public static function status(): string {
		return Analytics::module_status( self::MODULE );
	}

	/**
	 * Whether the dashboard should measure again on its own: older than a week, not tried in the last hour.
	 */
	public static function should_refresh(): bool {
		$state = self::state();
		if ( ! $state['enabled'] || $state['attempt'] > time() - HOUR_IN_SECONDS || 'ready' !== self::status() ) {
			return false;
		}

		foreach ( self::DEVICES as $device ) {
			if ( ( $state['results'][ $device ]['time'] ?? 0 ) < time() - WEEK_IN_SECONDS ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Turns the measures on (choice of an administrator). The dashboard runs the first one.
	 */
	public static function enable(): void {
		self::save_state(
			array(
				'enabled' => true,
				'attempt' => 0,
				'error'   => '',
			)
		);
	}

	/**
	 * Turns the measures off and deletes them.
	 */
	public static function disable(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Measures the home page on a device. Slow: up to a minute.
	 *
	 * @param string $device mobile or desktop.
	 * @return true|WP_Error
	 */
	public static function measure( string $device ) {
		if ( ! self::state()['enabled'] || ! in_array( $device, self::DEVICES, true ) || 'ready' !== self::status() ) {
			return new WP_Error( 'eo_seo_speed_unavailable', __( 'The speed cannot be measured: check in Site Kit that PageSpeed Insights is connected and that your account has access to it.', 'eo-seo' ), array( 'status' => 403 ) );
		}

		$request = new \WP_REST_Request( 'GET', '/google-site-kit/v1/modules/' . self::MODULE . '/data/pagespeed' );
		$request->set_query_params(
			array(
				'strategy' => $device,
				'url'      => home_url( '/' ),
			)
		);

		$error = '';
		$data  = null;
		try {
			$response = rest_do_request( $request );
			$error    = $response->is_error() ? $response->as_error()->get_error_message() : '';
			// Objects of the Google library: read as the JSON Site Kit sends to its own screens.
			$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		} catch ( \Throwable $exception ) {
			// A failure inside Site Kit must not break the screens of EO SEO.
			$error = $exception->getMessage();
		}

		$result = '' === $error ? self::read( is_array( $data ) ? $data : array() ) : null;
		if ( null === $result ) {
			$message = '' !== $error
				/* translators: %s: error message of Site Kit. */
				? sprintf( __( 'Site Kit could not measure the speed: %s', 'eo-seo' ), wp_strip_all_tags( $error ) )
				: __( 'The answer of Site Kit could not be read.', 'eo-seo' );
			self::save_state(
				array(
					'attempt' => time(),
					'error'   => $message,
				)
			);
			return new WP_Error( 'eo_seo_speed', $message, array( 'status' => 502 ) );
		}

		$results            = self::state()['results'];
		$results[ $device ] = $result + array( 'time' => time() );
		self::save_state(
			array(
				'attempt' => time(),
				'error'   => '',
				'results' => $results,
			)
		);

		return true;
	}

	/**
	 * Useful figures of the answer of PageSpeed Insights.
	 *
	 * @param array<string, mixed> $data Answer.
	 * @return array{score: int, lab: array<string, float>, field: array<string, float>, origin: bool}|null Null when there is no score.
	 */
	public static function read( array $data ): ?array {
		$score = $data['lighthouseResult']['categories']['performance']['score'] ?? null;
		if ( ! is_numeric( $score ) ) {
			return null;
		}

		$result = array(
			'score'  => (int) round( 100 * (float) $score ),
			'lab'    => array(),
			'field'  => array(),
			// Few visits on the home page: Google gives the figures of the whole site instead.
			'origin' => ! empty( $data['loadingExperience']['origin_fallback'] ),
		);

		$audits = (array) ( $data['lighthouseResult']['audits'] ?? array() );
		foreach ( array(
			'lcp' => 'largest-contentful-paint',
			'cls' => 'cumulative-layout-shift',
			'tbt' => 'total-blocking-time',
		) as $metric => $audit ) {
			if ( is_numeric( $audits[ $audit ]['numericValue'] ?? null ) ) {
				$result['lab'][ $metric ] = round( (float) $audits[ $audit ]['numericValue'], 'cls' === $metric ? 3 : 0 );
			}
		}

		$metrics = (array) ( $data['loadingExperience']['metrics'] ?? array() );
		foreach ( array(
			'lcp' => 'LARGEST_CONTENTFUL_PAINT_MS',
			'inp' => 'INTERACTION_TO_NEXT_PAINT',
			'cls' => 'CUMULATIVE_LAYOUT_SHIFT_SCORE',
		) as $metric => $name ) {
			if ( is_numeric( $metrics[ $name ]['percentile'] ?? null ) ) {
				// Google gives the layout shift multiplied by 100.
				$result['field'][ $metric ] = (float) $metrics[ $name ]['percentile'] / ( 'cls' === $metric ? 100 : 1 );
			}
		}

		return $result;
	}

	/**
	 * Measures ready to show, in the language of the current user.
	 *
	 * @return array<string, array{label: string, time: int, score: int, level: string, origin: bool, field: array<int, array{label: string, value: string, level: string}>, lab: array<int, array{label: string, value: string, level: string}>}> By device.
	 */
	public static function report(): array {
		$labels = array(
			'mobile'  => __( 'Mobile', 'eo-seo' ),
			'desktop' => __( 'Computer', 'eo-seo' ),
		);
		$names  = array(
			'lcp' => __( 'Main content shown (LCP)', 'eo-seo' ),
			'inp' => __( 'Response to a click (INP)', 'eo-seo' ),
			'cls' => __( 'Visual stability (CLS)', 'eo-seo' ),
			'tbt' => __( 'Blocking time (TBT)', 'eo-seo' ),
		);
		$report = array();

		foreach ( self::state()['results'] as $device => $result ) {
			$groups = array();
			foreach ( array( 'field', 'lab' ) as $group ) {
				$groups[ $group ] = array();
				foreach ( $result[ $group ] as $metric => $value ) {
					$groups[ $group ][] = array(
						'label' => $names[ $metric ],
						'value' => self::format( $metric, (float) $value ),
						'level' => self::metric_level( $metric, (float) $value ),
					);
				}
			}
			$report[ $device ] = array(
				'label'  => $labels[ $device ],
				'time'   => (int) $result['time'],
				'score'  => (int) $result['score'],
				'level'  => self::score_level( (int) $result['score'] ),
				'origin' => (bool) $result['origin'],
			) + $groups;
		}

		return $report;
	}

	/**
	 * Level of a score, with the limits of Google.
	 *
	 * @param int $score Score out of 100.
	 * @return string good, improve or problem.
	 */
	public static function score_level( int $score ): string {
		return $score >= 90 ? 'good' : ( $score >= 50 ? 'improve' : 'problem' );
	}

	/**
	 * Level of a figure.
	 *
	 * @param string $metric lcp, inp, cls or tbt.
	 * @param float  $value  Value.
	 * @return string good, improve or problem.
	 */
	public static function metric_level( string $metric, float $value ): string {
		return $value <= self::LIMITS[ $metric ][0] ? 'good' : ( $value <= self::LIMITS[ $metric ][1] ? 'improve' : 'problem' );
	}

	/**
	 * A figure as text.
	 *
	 * @param string $metric Metric.
	 * @param float  $value  Value (milliseconds, except the layout shift).
	 */
	private static function format( string $metric, float $value ): string {
		if ( 'cls' === $metric ) {
			return number_format_i18n( $value, 2 );
		}

		return 'lcp' === $metric
			/* translators: %s: number of seconds, with one decimal. */
			? sprintf( __( '%s s', 'eo-seo' ), number_format_i18n( $value / 1000, 1 ) )
			/* translators: %s: number of milliseconds. */
			: sprintf( __( '%s ms', 'eo-seo' ), number_format_i18n( $value ) );
	}

	/**
	 * Saves keys of the state.
	 *
	 * @param array<string, mixed> $changes Keys.
	 */
	private static function save_state( array $changes ): void {
		update_option( self::OPTION, array_merge( self::state(), $changes ), false );
	}
}

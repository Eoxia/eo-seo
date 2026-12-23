<?php
/**
 * Google Analytics figures, read through Site Kit when it is active.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * What the visitors who come from the search engines do once on the site: visits, engagement,
 * duration and key events of each landing page, over 28 days and the 28 before.
 *
 * EO SEO has no Analytics connection of its own: it asks Site Kit, on its REST API, once an
 * administrator agreed (Settings › Webmaster tools). Site Kit answers with the Google account
 * of the person logged in, chosen when the page loads: a scheduled task has none, and EO SEO
 * never borrows someone's account. So the copy is updated, at most once a day, when a person
 * who has access to Analytics in Site Kit opens the dashboard or a content.
 */
final class Analytics {

	/**
	 * Choice of the administrator and state of the copy (option, not autoloaded).
	 */
	public const OPTION = 'eo_seo_analytics';

	/**
	 * Visits from which the engagement means something.
	 */
	public const MIN_SESSIONS = 50;

	/**
	 * Module of Site Kit.
	 */
	private const MODULE = 'analytics-4';

	/**
	 * Most rows asked for: a landing page takes up to two (the period and the one before).
	 */
	private const ROWS = 4000;

	/**
	 * Transient that prevents two copies at the same time.
	 */
	private const LOCK = 'eo_seo_analytics_lock';

	/**
	 * Table of the landing pages.
	 */
	public static function table(): string {
		global $wpdb;

		return $wpdb->prefix . 'eo_seo_ga_pages';
	}

	/**
	 * SQL of the table, for dbDelta().
	 *
	 * @param string $charset Charset and collation.
	 */
	public static function schema( string $charset ): string {
		$table = self::table();

		return "CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url varchar(2048) NOT NULL,
				url_hash char(32) NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				sessions int(10) unsigned NOT NULL DEFAULT 0,
				engaged int(10) unsigned NOT NULL DEFAULT 0,
				duration bigint(20) unsigned NOT NULL DEFAULT 0,
				key_events int(10) unsigned NOT NULL DEFAULT 0,
				previous int(10) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY url_hash (url_hash),
				KEY post_id (post_id)
			) {$charset};";
	}

	/**
	 * State of the copy.
	 *
	 * @return array{enabled: bool, time: int, attempt: int, start: string, end: string, error: string}
	 */
	public static function state(): array {
		$state = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'enabled' => false,
				'time'    => 0,
				'attempt' => 0,
				'start'   => '',
				'end'     => '',
				'error'   => '',
			)
		);
	}

	/**
	 * What Site Kit allows the current user.
	 *
	 * @return string absent (no Site Kit), disconnected (Analytics not set up in it), denied (no access for this user) or ready.
	 */
	public static function status(): string {
		return self::module_status( self::MODULE );
	}

	/**
	 * What Site Kit allows the current user on one of its modules.
	 *
	 * @param string $module Module of Site Kit.
	 * @return string absent, disconnected, denied or ready.
	 */
	public static function module_status( string $module ): string {
		if ( ! defined( 'GOOGLESITEKIT_VERSION' ) ) {
			return 'absent';
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Filter of Site Kit.
		if ( ! apply_filters( 'googlesitekit_is_module_connected', false, $module ) ) {
			return 'disconnected';
		}

		// Own Google account connected to Site Kit, or Analytics shared with the role of the user.
		// phpcs:disable WordPress.WP.Capabilities.Unknown -- Capabilities of Site Kit.
		$can = current_user_can( 'googlesitekit_view_authenticated_dashboard' ) || current_user_can( 'googlesitekit_read_shared_module_data', $module );
		// phpcs:enable

		return $can ? 'ready' : 'denied';
	}

	/**
	 * Whether there are figures to show.
	 */
	public static function available(): bool {
		$state = self::state();

		return $state['enabled'] && $state['time'] > 0;
	}

	/**
	 * Whether the current user should update the copy: older than a day, not tried in the last hour.
	 */
	public static function should_refresh(): bool {
		$state = self::state();

		return $state['enabled']
			&& $state['time'] < time() - DAY_IN_SECONDS
			&& $state['attempt'] < time() - HOUR_IN_SECONDS
			&& 'ready' === self::status();
	}

	/**
	 * Turns the figures on (choice of an administrator), then copies them.
	 *
	 * @return true|WP_Error
	 */
	public static function enable() {
		self::save_state( array( 'enabled' => true ) );

		return self::refresh();
	}

	/**
	 * Turns the figures off and deletes the copy.
	 */
	public static function disable(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		delete_option( self::OPTION );
		delete_transient( self::LOCK );
	}

	/**
	 * Copies the figures, with the access of the current user in Site Kit.
	 *
	 * @return true|WP_Error
	 */
	public static function refresh() {
		if ( ! self::state()['enabled'] || 'ready' !== self::status() ) {
			return new WP_Error( 'eo_seo_analytics_unavailable', __( 'Analytics is not available: check in Site Kit that it is connected and that your account has access to it.', 'eo-seo' ), array( 'status' => 403 ) );
		}
		if ( get_transient( self::LOCK ) ) {
			return new WP_Error( 'eo_seo_analytics_busy', __( 'The Analytics figures are already being updated.', 'eo-seo' ), array( 'status' => 409 ) );
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );

		// Same days as the Search Console figures.
		$end   = time() - Stats::DELAY * DAY_IN_SECONDS;
		$start = $end - ( Stats::PERIOD - 1 ) * DAY_IN_SECONDS;
		$rows  = self::read( $start, $end );

		if ( is_wp_error( $rows ) ) {
			self::save_state(
				array(
					'attempt' => time(),
					'error'   => $rows->get_error_message(),
				)
			);
			delete_transient( self::LOCK );
			return $rows;
		}

		self::replace( $rows );
		self::save_state(
			array(
				'time'    => time(),
				'attempt' => time(),
				'start'   => gmdate( 'Y-m-d', $start ),
				'end'     => gmdate( 'Y-m-d', $end ),
				'error'   => '',
			)
		);
		delete_transient( self::LOCK );

		return true;
	}

	/**
	 * Figures of a content.
	 *
	 * @param int $post_id Content.
	 * @return array<string, mixed>|null Null when there is no copy.
	 */
	public static function for_post( int $post_id ): ?array {
		return self::totals( $post_id );
	}

	/**
	 * Figures of the whole site.
	 *
	 * @return array<string, mixed>|null Null when there is no copy.
	 */
	public static function for_site(): ?array {
		return self::totals( 0 );
	}

	/**
	 * Duration of a visit, as text.
	 *
	 * @param float $seconds Seconds.
	 */
	public static function format_duration( float $seconds ): string {
		$seconds = (int) round( $seconds );

		return $seconds < 60
			/* translators: %d: seconds. */
			? sprintf( __( '%d s', 'eo-seo' ), $seconds )
			/* translators: 1: minutes, 2: seconds. */
			: sprintf( __( '%1$d min %2$02d s', 'eo-seo' ), intdiv( $seconds, 60 ), $seconds % 60 );
	}

	/**
	 * Sums of the landing pages of a content, or of the site.
	 *
	 * @param int $post_id Content, 0 for the site.
	 * @return array{start: string, end: string, sessions: int, previous: int, engagement: float, duration: float, key_events: int}|null
	 */
	private static function totals( int $post_id ): ?array {
		global $wpdb;

		if ( ! self::available() ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM(sessions) AS sessions, SUM(engaged) AS engaged, SUM(duration) AS duration, SUM(key_events) AS key_events, SUM(previous) AS previous FROM %i WHERE ( 0 = %d OR post_id = %d )',
				self::table(),
				$post_id,
				$post_id
			),
			ARRAY_A
		);

		$state    = self::state();
		$sessions = (int) ( $row['sessions'] ?? 0 );

		return array(
			'start'      => $state['start'],
			'end'        => $state['end'],
			'sessions'   => $sessions,
			'previous'   => (int) ( $row['previous'] ?? 0 ),
			'engagement' => $sessions ? (int) $row['engaged'] / $sessions : 0.0,
			'duration'   => $sessions ? round( (int) $row['duration'] / $sessions, 1 ) : 0.0,
			'key_events' => (int) ( $row['key_events'] ?? 0 ),
		);
	}

	/**
	 * Asks Site Kit for the landing pages of the visits from the search engines.
	 *
	 * @param int $start First day (timestamp).
	 * @param int $end   Last day (timestamp).
	 * @return array<string, array<string, int|string>>|WP_Error By address.
	 */
	private static function read( int $start, int $end ) {
		$request = new \WP_REST_Request( 'GET', '/google-site-kit/v1/modules/' . self::MODULE . '/data/report' );
		$request->set_query_params(
			array(
				'startDate'        => gmdate( 'Y-m-d', $start ),
				'endDate'          => gmdate( 'Y-m-d', $end ),
				'compareStartDate' => gmdate( 'Y-m-d', $start - Stats::PERIOD * DAY_IN_SECONDS ),
				'compareEndDate'   => gmdate( 'Y-m-d', $start - DAY_IN_SECONDS ),
				'dimensions'       => array( 'landingPage' ),
				'dimensionFilters' => array( 'sessionDefaultChannelGroup' => 'Organic Search' ),
				// Metrics Site Kit also allows to the people it shares Analytics with.
				'metrics'          => array(
					array( 'name' => 'sessions' ),
					array( 'name' => 'engagedSessions' ),
					array( 'name' => 'averageSessionDuration' ),
					array( 'name' => 'keyEvents' ),
				),
				'orderby'          => array(
					array(
						'metric' => array( 'metricName' => 'sessions' ),
						'desc'   => true,
					),
				),
				'keepEmptyRows'    => false,
				'limit'            => self::ROWS,
			)
		);

		try {
			$response = rest_do_request( $request );
			$error    = $response->is_error() ? $response->as_error()->get_error_message() : '';
		} catch ( \Throwable $exception ) {
			// A failure inside Site Kit must not break the screens of EO SEO.
			$error = $exception->getMessage();
		}
		if ( '' !== $error ) {
			return new WP_Error(
				'eo_seo_analytics',
				/* translators: %s: error message of Site Kit. */
				sprintf( __( 'Site Kit could not read Analytics: %s', 'eo-seo' ), wp_strip_all_tags( $error ) ),
				array( 'status' => 502 )
			);
		}

		// Objects of the Google library: read as the JSON Site Kit sends to its own screens.
		$data = json_decode( (string) wp_json_encode( $response->get_data() ), true );
		if ( ! is_array( $data ) ) {
			return new WP_Error( 'eo_seo_analytics', __( 'The answer of Site Kit could not be read.', 'eo-seo' ), array( 'status' => 502 ) );
		}

		$home  = wp_parse_url( home_url() );
		$host  = ( $home['scheme'] ?? 'https' ) . '://' . ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		$pages = array();
		foreach ( (array) ( $data['rows'] ?? array() ) as $row ) {
			$path = (string) ( $row['dimensionValues'][0]['value'] ?? '' );
			// "(not set)" or empty: visits without a known landing page.
			if ( ! str_starts_with( $path, '/' ) ) {
				continue;
			}
			// Analytics may give the same page with and without its last slash.
			$url             = $host . untrailingslashit( $path );
			$pages[ $url ] ??= array(
				'sessions'   => 0,
				'engaged'    => 0,
				'duration'   => 0,
				'key_events' => 0,
				'previous'   => 0,
			);

			$metrics  = array_map( 'floatval', array_column( (array) ( $row['metricValues'] ?? array() ), 'value' ) ) + array( 0.0, 0.0, 0.0, 0.0 );
			$sessions = (int) $metrics[0];
			// With two periods, Google adds a dimension that names the one of the row.
			if ( 'date_range_1' === ( $row['dimensionValues'][1]['value'] ?? '' ) ) {
				$pages[ $url ]['previous'] += $sessions;
				continue;
			}
			$pages[ $url ]['sessions']   += $sessions;
			$pages[ $url ]['engaged']    += (int) $metrics[1];
			$pages[ $url ]['duration']   += (int) round( $metrics[2] * $sessions );
			$pages[ $url ]['key_events'] += (int) round( $metrics[3] );
		}

		return $pages;
	}

	/**
	 * Replaces the copy.
	 *
	 * @param array<string, array<string, int>> $pages Figures by address.
	 */
	private static function replace( array $pages ): void {
		global $wpdb;

		Stats::forget_post_ids();
		$rows = array();
		foreach ( $pages as $url => $page ) {
			$rows[] = array( $url, md5( $url ), Stats::post_id( $url ), $page['sessions'], $page['engaged'], $page['duration'], $page['key_events'], $page['previous'] );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		Stats::insert( self::table(), 'url, url_hash, post_id, sessions, engaged, duration, key_events, previous', '%s, %s, %d, %d, %d, %d, %d, %d', $rows );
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

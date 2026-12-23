<?php
/**
 * Search Console figures kept by EO SEO (two tables, purged automatically).
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use EoSeo\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Copies the figures of Search Console into the database once a day:
 * - eo_seo_gsc_pages: clicks, impressions and position of each page per day, kept
 *   for the retention chosen in Settings › Tools (rows older than that are deleted);
 * - eo_seo_gsc_queries: the searches of each page over the last 28 days of data,
 *   replaced at each update (no history), at most QUERY_ROWS rows.
 *
 * Google keeps 16 months of data: these tables are only a working copy.
 */
final class Stats {

	/**
	 * State of the last update (option, not autoloaded).
	 */
	public const SYNC_OPTION = 'eo_seo_gsc_sync';

	/**
	 * Event that runs an update soon after the connection.
	 */
	public const SYNC_HOOK = 'eo_seo_gsc_sync';

	/**
	 * Most searches kept (the ones with the most clicks, then impressions).
	 */
	public const QUERY_ROWS = 5000;

	/**
	 * Length of the searches period, in days.
	 */
	public const PERIOD = 28;

	/**
	 * Search Console figures are final after about 3 days.
	 */
	public const DELAY = 3;

	/**
	 * Most rows read per request (limit of the API).
	 */
	private const PAGE_SIZE = 25000;

	/**
	 * Most requests for the daily figures in one update (25 000 rows each).
	 */
	private const MAX_REQUESTS = 20;

	/**
	 * Contents found at the addresses of the current update.
	 *
	 * @var array<string, int>
	 */
	private static array $post_ids = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( self::SYNC_HOOK, array( self::class, 'sync' ) );
	}

	/**
	 * Table of the daily figures of each page.
	 */
	public static function pages_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'eo_seo_gsc_pages';
	}

	/**
	 * Table of the searches of each page.
	 */
	public static function queries_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'eo_seo_gsc_queries';
	}

	/**
	 * SQL of the tables, for dbDelta().
	 *
	 * @param string $charset Charset and collation.
	 */
	public static function schema( string $charset ): string {
		$pages   = self::pages_table();
		$queries = self::queries_table();

		return "CREATE TABLE {$pages} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day date NOT NULL,
				url varchar(2048) NOT NULL,
				url_hash char(32) NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				clicks int(10) unsigned NOT NULL DEFAULT 0,
				impressions int(10) unsigned NOT NULL DEFAULT 0,
				position decimal(7,2) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY day_url (day,url_hash),
				KEY post_day (post_id,day),
				KEY url_hash (url_hash)
			) {$charset};
			CREATE TABLE {$queries} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url varchar(2048) NOT NULL,
				url_hash char(32) NOT NULL,
				post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				query varchar(500) NOT NULL,
				query_hash char(32) NOT NULL,
				clicks int(10) unsigned NOT NULL DEFAULT 0,
				impressions int(10) unsigned NOT NULL DEFAULT 0,
				position decimal(7,2) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY post_id (post_id),
				KEY query_hash (query_hash),
				KEY url_hash (url_hash)
			) {$charset};";
	}

	/**
	 * State of the last update.
	 *
	 * @return array{time: int, property: string, until: string, pages: int, queries: int, queries_start: string, queries_end: string, error: string}
	 */
	public static function state(): array {
		$state = get_option( self::SYNC_OPTION, array() );

		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'time'          => 0,
				'property'      => '',
				'until'         => '',
				'pages'         => 0,
				'queries'       => 0,
				'queries_start' => '',
				'queries_end'   => '',
				'error'         => '',
			)
		);
	}

	/**
	 * Days of the figures shown: the last 28 days of data, and the 28 before.
	 *
	 * @return array{start: string, end: string, previous_start: string, previous_end: string}|null Null when no figure was copied yet.
	 */
	public static function period(): ?array {
		$state = self::state();
		if ( ! $state['time'] || '' === $state['until'] ) {
			return null;
		}

		$end   = strtotime( $state['until'] );
		$start = $end - ( self::PERIOD - 1 ) * DAY_IN_SECONDS;

		return array(
			'start'          => gmdate( 'Y-m-d', $start ),
			'end'            => gmdate( 'Y-m-d', $end ),
			'previous_start' => gmdate( 'Y-m-d', $start - self::PERIOD * DAY_IN_SECONDS ),
			'previous_end'   => gmdate( 'Y-m-d', $start - DAY_IN_SECONDS ),
		);
	}

	/**
	 * Whether there are figures to show: connected, a property chosen, and a first copy made.
	 */
	public static function available(): bool {
		return Connection::is_connected() && '' !== Connection::data()['property'] && null !== self::period();
	}

	/**
	 * Change against the period before, as shown next to a figure.
	 *
	 * @param float $current         Value of the period.
	 * @param float $previous        Value of the period before.
	 * @param bool  $lower_is_better Position: going down is better.
	 * @return array{0: string, 1: string} Text (empty: nothing to compare), trend (up, down or empty).
	 */
	public static function change( float $current, float $previous, bool $lower_is_better = false ): array {
		// No figure before (or no position now): nothing to compare. No click now against some before: ▼ 100 %.
		if ( ! $previous || ( $lower_is_better && ! $current ) ) {
			return array( '', '' );
		}
		$diff = $lower_is_better ? $previous - $current : ( $current - $previous ) / $previous;
		if ( abs( $diff ) < ( $lower_is_better ? 0.1 : 0.01 ) ) {
			return array( __( 'stable', 'eo-seo' ), '' );
		}
		$text = $lower_is_better ? number_format_i18n( abs( $diff ), 1 ) : number_format_i18n( abs( $diff ) * 100 ) . ' %';

		return array( ( $diff > 0 ? '▲ ' : '▼ ' ) . $text, $diff > 0 ? 'up' : 'down' );
	}

	/**
	 * Clicks of several contents over the period and the period before, in one query (content lists).
	 *
	 * @param int[] $post_ids Contents.
	 * @return array<int, array{clicks: int, impressions: int, position: float, previous: int}> By content; contents Google never showed are missing.
	 */
	public static function totals_by_post( array $post_ids ): array {
		global $wpdb;

		$period   = self::period();
		$post_ids = array_values( array_filter( array_map( 'intval', $post_ids ) ) );
		if ( ! $period || ! $post_ids ) {
			return array();
		}

		$in = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table, one query per list screen; $in is a list of %d placeholders.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id,
					SUM( IF( day >= %s, clicks, 0 ) ) AS clicks,
					SUM( IF( day >= %s, impressions, 0 ) ) AS impressions,
					SUM( IF( day >= %s, position * impressions, 0 ) ) AS weighted,
					SUM( IF( day < %s, clicks, 0 ) ) AS previous
				FROM %i WHERE post_id IN ( $in ) AND day BETWEEN %s AND %s GROUP BY post_id",
				array_merge(
					array( $period['start'], $period['start'], $period['start'], $period['start'], self::pages_table() ),
					$post_ids,
					array( $period['previous_start'], $period['end'] )
				)
			),
			ARRAY_A
		);
		// phpcs:enable

		$totals = array();
		foreach ( (array) $rows as $row ) {
			$impressions                     = (int) $row['impressions'];
			$totals[ (int) $row['post_id'] ] = array(
				'clicks'      => (int) $row['clicks'],
				'impressions' => $impressions,
				'position'    => $impressions ? round( (float) $row['weighted'] / $impressions, 1 ) : 0.0,
				'previous'    => (int) $row['previous'],
			);
		}

		return $totals;
	}

	/**
	 * Runs an update in the background in a minute (after the connection).
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::SYNC_HOOK ) ) {
			wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::SYNC_HOOK );
		}
	}

	/**
	 * Copies the figures of Search Console: the missing days (and the last 3 again, Google
	 * still corrects them), then the searches of the last 28 days.
	 *
	 * @return true|WP_Error
	 */
	public static function sync() {
		$property = Connection::data()['property'];
		if ( ! Connection::is_connected() || '' === $property ) {
			return new WP_Error( 'eo_seo_google_not_connected', __( 'The site is not connected to Search Console.', 'eo-seo' ) );
		}

		self::forget_post_ids();
		$state = self::state();
		// Another property (site moved, other account): the old figures are not those of this site.
		if ( '' !== $state['property'] && $property !== $state['property'] ) {
			self::clear();
			$state = self::state();
		}

		$end   = gmdate( 'Y-m-d', time() - self::DELAY * DAY_IN_SECONDS );
		$first = gmdate( 'Y-m-d', time() - ( self::retention() + self::DELAY ) * DAY_IN_SECONDS );
		$start = '' !== $state['until'] ? gmdate( 'Y-m-d', strtotime( $state['until'] ) - 2 * DAY_IN_SECONDS ) : $first;
		$start = max( $start, $first );

		$pages = self::sync_pages( $property, $start, $end );
		if ( is_wp_error( $pages ) ) {
			return self::fail( $pages, $property );
		}

		$queries_start = gmdate( 'Y-m-d', strtotime( $end ) - ( self::PERIOD - 1 ) * DAY_IN_SECONDS );
		$queries       = self::sync_queries( $property, $queries_start, $end );
		if ( is_wp_error( $queries ) ) {
			return self::fail( $queries, $property );
		}

		self::save_state(
			array(
				'time'          => time(),
				'property'      => $property,
				'until'         => $end,
				'pages'         => self::count( self::pages_table() ),
				'queries'       => $queries,
				'queries_start' => $queries_start,
				'queries_end'   => $end,
				'error'         => '',
			)
		);

		// The account can read the property again.
		if ( Connection::data()['property_lost'] ) {
			Connection::save(
				array(
					'property_lost' => 0,
					'alert_sent'    => 0,
				)
			);
		}

		Opportunities::flush();

		return true;
	}

	/**
	 * Keeps the reason of a failed update, and checks whether the access to the property is lost.
	 *
	 * @param WP_Error $error    Error.
	 * @param string   $property Property.
	 */
	private static function fail( WP_Error $error, string $property ): WP_Error {
		self::save_state( array( 'error' => $error->get_error_message() ) );

		$data = $error->get_error_data();
		if ( 403 === (int) ( is_array( $data ) ? $data['status'] ?? 0 : 0 ) ) {
			Alert::check_property( $property );
		}

		return $error;
	}

	/**
	 * Figures of a content: the last 28 days of data compared with the 28 before, its searches,
	 * the focus keyphrase, and the other pages of the site shown on the same searches.
	 *
	 * @param int    $post_id   Content.
	 * @param string $keyphrase Focus keyphrase (empty: none).
	 * @return array<string, mixed>|null Null when no figure was copied yet.
	 */
	public static function for_post( int $post_id, string $keyphrase = '' ): ?array {
		$state = self::state();
		if ( ! $state['time'] || '' === $state['until'] ) {
			return null;
		}

		$end       = strtotime( $state['until'] );
		$start     = $end - ( self::PERIOD - 1 ) * DAY_IN_SECONDS;
		$queries   = self::post_queries( $post_id );
		$keyphrase = trim( $keyphrase );
		$target    = null;

		if ( '' !== $keyphrase ) {
			foreach ( $queries as $query ) {
				if ( mb_strtolower( $query['query'] ) === mb_strtolower( $keyphrase ) ) {
					$target = $query;
					break;
				}
			}
		}

		// Other pages on the focus keyphrase and on the 5 main searches of the page.
		$checked = array_slice( array_column( $queries, 'query' ), 0, 5 );
		if ( '' !== $keyphrase ) {
			array_unshift( $checked, $keyphrase );
		}
		$competitors = array();
		foreach ( array_unique( array_map( 'mb_strtolower', $checked ) ) as $query ) {
			$others = self::other_pages( $query, $post_id );
			if ( $others ) {
				$competitors[] = array(
					'query' => $query,
					'pages' => $others,
				);
			}
		}

		return array(
			'start'       => gmdate( 'Y-m-d', $start ),
			'end'         => gmdate( 'Y-m-d', $end ),
			'current'     => self::totals( $post_id, gmdate( 'Y-m-d', $start ), gmdate( 'Y-m-d', $end ) ),
			'previous'    => self::totals( $post_id, gmdate( 'Y-m-d', $start - self::PERIOD * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $start - DAY_IN_SECONDS ) ),
			'queries'     => array_slice( $queries, 0, 10 ),
			'query_count' => count( $queries ),
			'top_query'   => $queries[0] ?? null,
			'keyphrase'   => '' !== $keyphrase ? array(
				'query' => $keyphrase,
				'stats' => $target,
			) : null,
			'competitors' => $competitors,
		);
	}

	/**
	 * Clicks, impressions, click-through rate and average position of a content over some days.
	 *
	 * @param int    $post_id Content.
	 * @param string $start   First day.
	 * @param string $end     Last day.
	 * @return array{clicks: int, impressions: int, ctr: float, position: float, days: int}
	 */
	public static function totals( int $post_id, string $start, string $end ): array {
		return self::sums( $post_id, $start, $end );
	}

	/**
	 * Totals of the whole site between two days.
	 *
	 * @param string $start First day.
	 * @param string $end   Last day.
	 * @return array{clicks: int, impressions: int, ctr: float, position: float, days: int}
	 */
	public static function site_totals( string $start, string $end ): array {
		return self::sums( null, $start, $end );
	}

	/**
	 * First day of the figures kept.
	 *
	 * @return string Empty when there is none.
	 */
	public static function first_day(): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', self::pages_table() ) );
	}

	/**
	 * Pages with the most clicks between two days.
	 *
	 * @param string $start First day.
	 * @param string $end   Last day.
	 * @param int    $limit Rows.
	 * @return array<int, array{url: string, clicks: int, impressions: int, ctr: float, position: float}>
	 */
	public static function top_pages( string $start, string $end, int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT MAX(url) AS url, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / GREATEST(SUM(impressions), 1) AS position FROM %i WHERE day BETWEEN %s AND %s GROUP BY url_hash ORDER BY clicks DESC, impressions DESC LIMIT %d',
				self::pages_table(),
				$start,
				$end,
				$limit
			),
			ARRAY_A
		);

		return array_map( static fn( array $row ): array => array( 'url' => (string) $row['url'] ) + self::format_row( $row ), (array) $rows );
	}

	/**
	 * Searches of the site with the most clicks, over the days of the copy of the searches.
	 *
	 * @param int $limit Rows.
	 * @return array<int, array{query: string, clicks: int, impressions: int, ctr: float, position: float}>
	 */
	public static function top_queries( int $limit ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT MAX(query) AS query, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / GREATEST(SUM(impressions), 1) AS position FROM %i GROUP BY query_hash ORDER BY clicks DESC, impressions DESC LIMIT %d',
				self::queries_table(),
				$limit
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'format_row' ), (array) $rows );
	}

	/**
	 * Totals of a content or of the site between two days.
	 *
	 * @param int|null $post_id Content, null for the site (0: addresses that are not a content).
	 * @param string   $start   First day.
	 * @param string   $end     Last day.
	 * @return array{clicks: int, impressions: int, ctr: float, position: float, days: int}
	 */
	private static function sums( ?int $post_id, string $start, string $end ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) AS weighted, COUNT(DISTINCT day) AS days FROM %i WHERE ( %d = 1 OR post_id = %d ) AND day BETWEEN %s AND %s',
				self::pages_table(),
				null === $post_id ? 1 : 0,
				(int) $post_id,
				$start,
				$end
			),
			ARRAY_A
		);

		$clicks      = (int) ( $row['clicks'] ?? 0 );
		$impressions = (int) ( $row['impressions'] ?? 0 );

		return array(
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions ? $clicks / $impressions : 0.0,
			// Average position weighted by the impressions of each day, as Search Console does.
			'position'    => $impressions ? round( (float) $row['weighted'] / $impressions, 1 ) : 0.0,
			'days'        => (int) ( $row['days'] ?? 0 ),
		);
	}

	/**
	 * Searches of a content, most clicks first, then most impressions.
	 *
	 * @param int $post_id Content.
	 * @return array<int, array{query: string, clicks: int, impressions: int, ctr: float, position: float}>
	 */
	public static function post_queries( int $post_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT query, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) / GREATEST(SUM(impressions), 1) AS position FROM %i WHERE post_id = %d GROUP BY query_hash, query ORDER BY clicks DESC, impressions DESC',
				self::queries_table(),
				$post_id
			),
			ARRAY_A
		);

		return array_map( array( self::class, 'format_row' ), (array) $rows );
	}

	/**
	 * Other pages of the site shown by Google on a search.
	 *
	 * @param string $query   Search.
	 * @param int    $post_id Content left out.
	 * @return array<int, array{url: string, post_id: int, title: string, edit: string, clicks: int, impressions: int, ctr: float, position: float}>
	 */
	public static function other_pages( string $query, int $post_id ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT url, post_id, clicks, impressions, position FROM %i WHERE query_hash = %s AND post_id <> %d ORDER BY clicks DESC, impressions DESC LIMIT 5',
				self::queries_table(),
				md5( mb_strtolower( $query ) ),
				$post_id
			),
			ARRAY_A
		);

		$pages = array();
		foreach ( (array) $rows as $row ) {
			$other   = (int) $row['post_id'];
			$pages[] = array(
				'url'     => (string) $row['url'],
				'post_id' => $other,
				'title'   => $other ? wp_specialchars_decode( get_the_title( $other ), ENT_QUOTES ) : '',
				'edit'    => $other && current_user_can( 'edit_post', $other ) ? (string) get_edit_post_link( $other, 'raw' ) : '',
			) + self::format_row( $row );
		}

		return $pages;
	}

	/**
	 * Figures of a row, typed.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array{query?: string, clicks: int, impressions: int, ctr: float, position: float}
	 */
	private static function format_row( array $row ): array {
		$clicks      = (int) $row['clicks'];
		$impressions = (int) $row['impressions'];
		$formatted   = array(
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions ? $clicks / $impressions : 0.0,
			'position'    => round( (float) $row['position'], 1 ),
		);

		return isset( $row['query'] ) ? array( 'query' => (string) $row['query'] ) + $formatted : $formatted;
	}

	/**
	 * Deletes the daily figures older than the retention (daily maintenance).
	 */
	public static function purge(): void {
		global $wpdb;

		$limit = gmdate( 'Y-m-d', time() - ( self::retention() + self::DELAY ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::pages_table(), $limit ) );
	}

	/**
	 * Empties both tables.
	 */
	public static function clear(): void {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom tables.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::pages_table() ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::queries_table() ) );
		// phpcs:enable
		delete_option( self::SYNC_OPTION );
		Opportunities::flush();
	}

	/**
	 * Days of daily figures kept (Settings › Tools).
	 */
	public static function retention(): int {
		// At least 60 days (a value saved before this minimum): the 28 days before must stay comparable.
		return max( 60, (int) Settings::get( 'gsc_retention' ) );
	}

	/**
	 * Daily figures of the pages, from $start to $end (rows of these days replaced).
	 *
	 * @param string $property Property.
	 * @param string $start    First day.
	 * @param string $end      Last day.
	 * @return int|WP_Error Rows saved.
	 */
	private static function sync_pages( string $property, string $start, string $end ) {
		global $wpdb;

		if ( $start > $end ) {
			return 0;
		}

		$rows = self::read_all(
			$property,
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'date', 'page' ),
			)
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day >= %s', self::pages_table(), $start ) );

		$values = array();
		foreach ( $rows as $row ) {
			$url      = (string) ( $row['keys'][1] ?? '' );
			$values[] = array(
				(string) ( $row['keys'][0] ?? '' ),
				$url,
				md5( $url ),
				self::post_id( $url ),
				(int) ( $row['clicks'] ?? 0 ),
				(int) ( $row['impressions'] ?? 0 ),
				round( (float) ( $row['position'] ?? 0 ), 2 ),
			);
		}

		return self::insert( self::pages_table(), 'day, url, url_hash, post_id, clicks, impressions, position', '%s, %s, %s, %d, %d, %d, %f', $values );
	}

	/**
	 * Searches of each page over the period (the table is replaced).
	 *
	 * @param string $property Property.
	 * @param string $start    First day.
	 * @param string $end      Last day.
	 * @return int|WP_Error Rows saved.
	 */
	private static function sync_queries( string $property, string $start, string $end ) {
		global $wpdb;

		$answer = Search_Console::analytics(
			$property,
			array(
				'startDate'  => $start,
				'endDate'    => $end,
				'dimensions' => array( 'page', 'query' ),
				'rowLimit'   => self::QUERY_ROWS,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::queries_table() ) );
		// phpcs:enable

		$values = array();
		foreach ( $answer as $row ) {
			$url      = (string) ( $row['keys'][0] ?? '' );
			$query    = mb_substr( (string) ( $row['keys'][1] ?? '' ), 0, 500 );
			$values[] = array(
				$url,
				md5( $url ),
				self::post_id( $url ),
				$query,
				md5( mb_strtolower( $query ) ),
				(int) ( $row['clicks'] ?? 0 ),
				(int) ( $row['impressions'] ?? 0 ),
				round( (float) ( $row['position'] ?? 0 ), 2 ),
			);
		}

		return self::insert( self::queries_table(), 'url, url_hash, post_id, query, query_hash, clicks, impressions, position', '%s, %s, %d, %s, %s, %d, %d, %f', $values );
	}

	/**
	 * Reads every row of a request, 25 000 at a time.
	 *
	 * @param string               $property Property.
	 * @param array<string, mixed> $body     Request.
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function read_all( string $property, array $body ) {
		$rows = array();

		for ( $i = 0; $i < self::MAX_REQUESTS; $i++ ) {
			$batch = Search_Console::analytics(
				$property,
				$body + array(
					'rowLimit' => self::PAGE_SIZE,
					'startRow' => $i * self::PAGE_SIZE,
				)
			);
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}

			array_push( $rows, ...$batch );
			if ( count( $batch ) < self::PAGE_SIZE ) {
				break;
			}
		}

		return $rows;
	}

	/**
	 * Inserts rows, 500 per query.
	 *
	 * @param string                        $table   Table.
	 * @param string                        $columns Columns.
	 * @param string                        $format  Placeholders of one row.
	 * @param array<int, array<int, mixed>> $values  Rows.
	 * @return int Rows inserted.
	 */
	public static function insert( string $table, string $columns, string $format, array $values ): int {
		global $wpdb;

		foreach ( array_chunk( $values, 500 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '(' . $format . ')' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; columns and placeholders are constants of this class.
			$wpdb->query( $wpdb->prepare( "INSERT INTO %i ({$columns}) VALUES {$placeholders}", $table, ...array_merge( ...$chunk ) ) );
		}

		return count( $values );
	}

	/**
	 * Forgets the contents found: an address may lead to another content since the last copy.
	 */
	public static function forget_post_ids(): void {
		self::$post_ids = array();
	}

	/**
	 * Content shown at an address of the site (0 for an archive, the home page of posts…).
	 *
	 * @param string $url Address given by Google.
	 */
	public static function post_id( string $url ): int {
		if ( ! isset( self::$post_ids[ $url ] ) ) {
			// Google gives the address without the anchor; parameters (?utm…) do not change the content.
			$clean = strtok( $url, '?#' );
			$id    = url_to_postid( (string) $clean );
			if ( ! $id && trailingslashit( (string) $clean ) === trailingslashit( home_url() ) ) {
				$id = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
			}
			self::$post_ids[ $url ] = (int) $id;
		}

		return self::$post_ids[ $url ];
	}

	/**
	 * Rows of a table.
	 *
	 * @param string $table Table.
	 */
	private static function count( string $table ): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
	}

	/**
	 * Saves keys of the state.
	 *
	 * @param array<string, mixed> $changes Keys.
	 */
	private static function save_state( array $changes ): void {
		update_option( self::SYNC_OPTION, array_merge( self::state(), $changes ), false );
	}
}

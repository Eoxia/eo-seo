<?php
/**
 * Pages of the whole site worth working first, from the Search Console figures.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use EoSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the copy of the Search Console figures (Stats) and lists the opportunities of the
 * site, sorted by the clicks they could bring over 28 days. The gain is an estimate: the
 * usual click-through rate of a position (see expected_ctr()) against the real one.
 *
 * Types: title (many impressions, few clicks), almost_top (searches in positions 5 to 20),
 * cannibalization (several pages on one search), drop (fewer clicks than the 28 days before),
 * keyphrase (focus keyphrase Google does not show the page on), invisible (no impression).
 */
final class Opportunities {

	/**
	 * Cache of the result, emptied by each update of the figures.
	 */
	public const TRANSIENT = 'eo_seo_gsc_opportunities';

	/**
	 * Impressions from which the click-through rate of a page means something.
	 */
	private const MIN_IMPRESSIONS = 100;

	/**
	 * Most items kept per type.
	 */
	private const PER_TYPE = 50;

	/**
	 * Labels of the types, in their display order.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array(
			'title'           => __( 'Title to rewrite', 'eo-seo' ),
			'almost_top'      => __( 'Almost on page 1', 'eo-seo' ),
			'cannibalization' => __( 'Cannibalization', 'eo-seo' ),
			'drop'            => __( 'Dropping', 'eo-seo' ),
			'keyphrase'       => __( 'Focus keyphrase not reached', 'eo-seo' ),
			'invisible'       => __( 'Invisible', 'eo-seo' ),
		);
	}

	/**
	 * Usual click-through rate of an average position in Google (organic results, all devices).
	 * Orders of magnitude from public studies: they only sort the opportunities.
	 *
	 * @param float $position Average position.
	 */
	public static function expected_ctr( float $position ): float {
		$curve = array( 0.28, 0.15, 0.10, 0.07, 0.05, 0.04, 0.03, 0.025, 0.02, 0.018 ); // Positions 1 to 10.
		$rank  = (int) max( 1, round( $position ) );

		if ( $rank <= 10 ) {
			return $curve[ $rank - 1 ];
		}

		return $rank <= 20 ? 0.01 : 0.002;
	}

	/**
	 * Opportunities of the site (cached until the next update of the figures).
	 *
	 * @return array{start: string, end: string, site: array<string, array<string, float|int>>, counts: array<string, int>, items: array<int, array<string, mixed>>}|null Null when no figure was copied yet.
	 */
	public static function get(): ?array {
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$result = self::compute();
		if ( null !== $result ) {
			set_transient( self::TRANSIENT, $result, 12 * HOUR_IN_SECONDS );
		}

		return $result;
	}

	/**
	 * Empties the cache.
	 */
	public static function flush(): void {
		delete_transient( self::TRANSIENT );
	}

	/**
	 * Computes the opportunities.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function compute(): ?array {
		$state = Stats::state();
		if ( ! $state['time'] || '' === $state['until'] ) {
			return null;
		}

		$end      = strtotime( $state['until'] );
		$start    = $end - ( Stats::PERIOD - 1 ) * DAY_IN_SECONDS;
		$current  = self::pages( gmdate( 'Y-m-d', $start ), gmdate( 'Y-m-d', $end ) );
		$previous = self::pages( gmdate( 'Y-m-d', $start - Stats::PERIOD * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $start - DAY_IN_SECONDS ) );

		$items = array_merge(
			self::titles( $current ),
			self::almost_top(),
			self::cannibalization(),
			self::drops( $current, $previous ),
			self::keyphrases(),
			array_sum( array_column( $current, 'impressions' ) ) ? self::invisible( $current, $start ) : array()
		);

		// Biggest estimated gain first; equal gains: the order of the types.
		$order = array_flip( array_keys( self::types() ) );
		usort(
			$items,
			static fn( array $a, array $b ): int => array( $b['gain'], $order[ $a['type'] ] ) <=> array( $a['gain'], $order[ $b['type'] ] )
		);

		$counts = array_fill_keys( array_keys( self::types() ), 0 );
		foreach ( $items as $item ) {
			++$counts[ $item['type'] ];
		}

		return array(
			'start'  => gmdate( 'Y-m-d', $start ),
			'end'    => gmdate( 'Y-m-d', $end ),
			'site'   => array(
				'current'  => self::site_totals( $current ),
				'previous' => self::site_totals( $previous ),
			),
			'counts' => $counts,
			'items'  => $items,
		);
	}

	/**
	 * Figures of each page over some days.
	 *
	 * @param string $start First day.
	 * @param string $end   Last day.
	 * @return array<string, array{url: string, post_id: int, clicks: int, impressions: int, ctr: float, position: float}> By address hash.
	 */
	private static function pages( string $start, string $end ): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT url_hash, MAX(url) AS url, MAX(post_id) AS post_id, SUM(clicks) AS clicks, SUM(impressions) AS impressions, SUM(position * impressions) AS weighted FROM %i WHERE day BETWEEN %s AND %s GROUP BY url_hash',
				Stats::pages_table(),
				$start,
				$end
			),
			ARRAY_A
		);

		$pages = array();
		foreach ( (array) $rows as $row ) {
			$impressions               = (int) $row['impressions'];
			$pages[ $row['url_hash'] ] = array(
				'url'         => (string) $row['url'],
				'post_id'     => (int) $row['post_id'],
				'clicks'      => (int) $row['clicks'],
				'impressions' => $impressions,
				'ctr'         => $impressions ? (int) $row['clicks'] / $impressions : 0.0,
				'position'    => $impressions ? round( (float) $row['weighted'] / $impressions, 1 ) : 0.0,
			);
		}

		return $pages;
	}

	/**
	 * Totals of the site.
	 *
	 * @param array<string, array<string, mixed>> $pages Pages.
	 * @return array{clicks: int, impressions: int, ctr: float, position: float}
	 */
	private static function site_totals( array $pages ): array {
		$clicks      = (int) array_sum( array_column( $pages, 'clicks' ) );
		$impressions = (int) array_sum( array_column( $pages, 'impressions' ) );
		$weighted    = 0.0;
		foreach ( $pages as $page ) {
			$weighted += $page['position'] * $page['impressions'];
		}

		return array(
			'clicks'      => $clicks,
			'impressions' => $impressions,
			'ctr'         => $impressions ? $clicks / $impressions : 0.0,
			'position'    => $impressions ? round( $weighted / $impressions, 1 ) : 0.0,
		);
	}

	/**
	 * Pages shown often in the first results, but clicked much less than usual at their position.
	 *
	 * @param array<string, array<string, mixed>> $pages Pages of the period.
	 * @return array<int, array<string, mixed>>
	 */
	private static function titles( array $pages ): array {
		$items = array();
		foreach ( $pages as $page ) {
			if ( $page['impressions'] < self::MIN_IMPRESSIONS || $page['position'] > 10 ) {
				continue;
			}
			$expected = self::expected_ctr( $page['position'] );
			if ( $page['ctr'] >= $expected / 2 ) {
				continue;
			}
			$items[] = self::item(
				'title',
				$page,
				(int) round( $page['impressions'] * ( $expected - $page['ctr'] ) ),
				sprintf(
					/* translators: 1: impressions, 2: click-through rate, 3: average position. */
					__( '%1$s impressions but %2$s of clicks at position %3$s: rewrite the SEO title and the meta description.', 'eo-seo' ),
					number_format_i18n( $page['impressions'] ),
					number_format_i18n( $page['ctr'] * 100, 1 ) . ' %',
					number_format_i18n( $page['position'], 1 )
				)
			);
		}

		return self::top( $items );
	}

	/**
	 * Pages with searches in positions 5 to 20: what they would bring in position 3.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function almost_top(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT url_hash, url, post_id, query, clicks, impressions, position FROM %i WHERE position >= 5 AND position <= 20 AND impressions >= 10 ORDER BY impressions DESC',
				Stats::queries_table()
			),
			ARRAY_A
		);

		$by_page = array();
		foreach ( (array) $rows as $row ) {
			$impressions = (int) $row['impressions'];
			$gain        = $impressions * ( self::expected_ctr( 3 ) - (int) $row['clicks'] / max( 1, $impressions ) );
			$hash        = $row['url_hash'];

			$by_page[ $hash ]            ??= array(
				'url'     => (string) $row['url'],
				'post_id' => (int) $row['post_id'],
				'gain'    => 0.0,
				'queries' => array(),
			);
			$by_page[ $hash ]['gain']     += max( 0, $gain );
			$by_page[ $hash ]['queries'][] = sprintf(
				/* translators: 1: search, 2: average position. */
				__( '"%1$s" (%2$s)', 'eo-seo' ),
				$row['query'],
				number_format_i18n( (float) $row['position'], 1 )
			);
		}

		$items = array();
		foreach ( $by_page as $page ) {
			$items[] = self::item(
				'almost_top',
				$page,
				(int) round( $page['gain'] ),
				sprintf(
					/* translators: %s: list of searches with their position. */
					__( 'Close to the first results on %s: enrich the page on these subjects.', 'eo-seo' ),
					implode( ', ', array_slice( $page['queries'], 0, 3 ) )
				)
			);
		}

		return self::top( $items );
	}

	/**
	 * Searches on which several pages of the site are shown, each with a real share of the impressions.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function cannibalization(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT q.query_hash, q.query, q.url, q.post_id, q.clicks, q.impressions, q.position FROM %i q INNER JOIN ( SELECT query_hash FROM %i GROUP BY query_hash HAVING COUNT(DISTINCT url_hash) > 1 ) d ON d.query_hash = q.query_hash ORDER BY q.query_hash, q.impressions DESC',
				Stats::queries_table(),
				Stats::queries_table()
			),
			ARRAY_A
		);

		$groups = array();
		foreach ( (array) $rows as $row ) {
			$groups[ $row['query_hash'] ][] = $row;
		}

		$items = array();
		foreach ( $groups as $pages ) {
			$total = array_sum( array_column( $pages, 'impressions' ) );
			// The second page must take at least a tenth of the impressions: a page shown once is no competitor.
			if ( $total < 10 || (int) $pages[1]['impressions'] < $total / 10 ) {
				continue;
			}
			$main   = $pages[0];
			$titles = array();
			foreach ( array_slice( $pages, 0, 3 ) as $page ) {
				$titles[] = (int) $page['post_id'] ? wp_specialchars_decode( get_the_title( (int) $page['post_id'] ), ENT_QUOTES ) : (string) $page['url'];
			}
			// Gain: the impressions of the other pages, clicked as usual at the position of the main one.
			$others  = $total - (int) $main['impressions'];
			$items[] = self::item(
				'cannibalization',
				array(
					'url'     => (string) $main['url'],
					'post_id' => (int) $main['post_id'],
				),
				(int) round( $others * self::expected_ctr( (float) $main['position'] ) ),
				sprintf(
					/* translators: 1: search, 2: list of page titles. */
					__( '"%1$s" shows %2$s: give each page its own subject, or merge them.', 'eo-seo' ),
					$main['query'],
					implode( ', ', $titles )
				),
				(string) $main['query']
			);
		}

		return self::top( $items );
	}

	/**
	 * Pages with a third fewer clicks than the 28 days before (at least 10 clicks before).
	 *
	 * @param array<string, array<string, mixed>> $current  Pages of the period.
	 * @param array<string, array<string, mixed>> $previous Pages of the period before.
	 * @return array<int, array<string, mixed>>
	 */
	private static function drops( array $current, array $previous ): array {
		$items = array();
		foreach ( $previous as $hash => $before ) {
			$now = $current[ $hash ]['clicks'] ?? 0;
			if ( $before['clicks'] < 10 || $now >= $before['clicks'] * 0.7 ) {
				continue;
			}
			$items[] = self::item(
				'drop',
				$current[ $hash ] ?? $before,
				$before['clicks'] - $now,
				sprintf(
					/* translators: 1: clicks of the period, 2: clicks of the period before. */
					__( '%1$s clicks over the last 28 days against %2$s the 28 days before.', 'eo-seo' ),
					number_format_i18n( $now ),
					number_format_i18n( $before['clicks'] )
				)
			);
		}

		return self::top( $items );
	}

	/**
	 * Published contents with a focus keyphrase Google does not show them on (while it shows them on others).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function keyphrases(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Contents with a keyphrase and searches in the custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, m.meta_value AS keyphrase, MAX(q.url) AS url FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> ''
				INNER JOIN %i q ON q.post_id = p.ID
				WHERE p.post_status = 'publish'
				GROUP BY p.ID, m.meta_value
				HAVING SUM( q.query_hash = MD5( LOWER( m.meta_value ) ) ) = 0
				LIMIT %d",
				'_eo_seo_focus_keyword',
				Stats::queries_table(),
				self::PER_TYPE
			),
			ARRAY_A
		);

		$items = array();
		foreach ( (array) $rows as $row ) {
			$top     = Stats::post_queries( (int) $row['ID'] )[0] ?? null;
			$items[] = self::item(
				'keyphrase',
				array(
					'url'     => (string) $row['url'],
					'post_id' => (int) $row['ID'],
				),
				0,
				sprintf(
					/* translators: 1: focus keyphrase, 2: search. */
					__( 'Focus keyphrase "%1$s": Google shows the page on other searches, mostly "%2$s".', 'eo-seo' ),
					$row['keyphrase'],
					$top ? $top['query'] : ''
				)
			);
		}

		return $items;
	}

	/**
	 * Indexable contents published for more than 30 days that Google showed on no search.
	 *
	 * @param array<string, array<string, mixed>> $current Pages of the period.
	 * @param int                                 $start   First day of the period (timestamp).
	 * @return array<int, array<string, mixed>>
	 */
	private static function invisible( array $current, int $start ): array {
		$types = array_values( array_filter( array_keys( Settings::post_types() ), array( Settings::class, 'is_post_type_indexed' ) ) );
		if ( ! $types ) {
			return array();
		}

		$shown = array_filter( array_column( $current, 'post_id' ) );
		$ids   = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => 'publish',
				'fields'           => 'ids',
				'posts_per_page'   => self::PER_TYPE,
				'post__not_in'     => $shown ? $shown : array( 0 ),
				'date_query'       => array( array( 'before' => gmdate( 'Y-m-d', $start ) ) ),
				// Not hidden: no value, or the empty value the editor saves when the switch is off.
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- At most PER_TYPE contents, once per update.
				'meta_query'       => array(
					'relation' => 'OR',
					array(
						'key'     => '_eo_seo_noindex',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_eo_seo_noindex',
						'value'   => '1',
						'compare' => '!=',
					),
				),
				'orderby'          => 'date',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		);

		$items = array();
		foreach ( $ids as $id ) {
			$items[] = self::item(
				'invisible',
				array(
					'url'     => (string) get_permalink( $id ),
					'post_id' => (int) $id,
				),
				0,
				__( 'Google showed this page on no search: check that it is indexed, and that it answers a search people make.', 'eo-seo' )
			);
		}

		return $items;
	}

	/**
	 * An opportunity.
	 *
	 * @param string               $type    Type.
	 * @param array<string, mixed> $page    Page: url, post_id.
	 * @param int                  $gain    Clicks it could bring over 28 days (0: not estimated).
	 * @param string               $message Message.
	 * @param string               $query   Search concerned.
	 * @return array{type: string, post_id: int, url: string, title: string, gain: int, message: string, query: string}
	 */
	private static function item( string $type, array $page, int $gain, string $message, string $query = '' ): array {
		$post_id = (int) $page['post_id'];

		return array(
			'type'    => $type,
			'post_id' => $post_id,
			'url'     => (string) $page['url'],
			'title'   => $post_id ? wp_specialchars_decode( get_the_title( $post_id ), ENT_QUOTES ) : '',
			'gain'    => max( 0, $gain ),
			'message' => $message,
			'query'   => $query,
		);
	}

	/**
	 * The items with the biggest gain, at most PER_TYPE.
	 *
	 * @param array<int, array<string, mixed>> $items Items.
	 * @return array<int, array<string, mixed>>
	 */
	private static function top( array $items ): array {
		usort( $items, static fn( array $a, array $b ): int => $b['gain'] <=> $a['gain'] );

		return array_slice( $items, 0, self::PER_TYPE );
	}
}

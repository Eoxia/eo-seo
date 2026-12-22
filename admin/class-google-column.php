<?php
/**
 * "Clicks" column of the content lists (Search Console).
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Compat;
use EoSeo\Google\Connection;
use EoSeo\Google\Stats;
use EoSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Clicks of the last 28 days of each content, with the change against the 28 days before.
 * Shown once Search Console is connected and its figures copied. Sortable.
 */
final class Google_Column {

	/**
	 * Column key.
	 */
	public const COLUMN = 'eo_seo_clicks';

	/**
	 * Figures of the contents of the list, loaded with the first cell.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static ?array $totals = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// List screens only (and the row redrawn after a quick edit).
		add_action( 'load-edit.php', array( self::class, 'register' ) );
		add_action( 'wp_ajax_inline-save', array( self::class, 'register' ), 0 );
		add_filter( 'posts_clauses', array( self::class, 'sort' ), 10, 2 );
	}

	/**
	 * Whether the column is shown: connected, with figures.
	 */
	public static function enabled(): bool {
		return Connection::is_connected() && '' !== Connection::data()['property'] && null !== Stats::period();
	}

	/**
	 * Adds the column to every handled post type.
	 */
	public static function register(): void {
		if ( ! self::enabled() ) {
			return;
		}

		foreach ( array_keys( Settings::post_types() ) as $post_type ) {
			add_filter( "manage_{$post_type}_posts_columns", array( self::class, 'columns' ) );
			add_action( "manage_{$post_type}_posts_custom_column", array( self::class, 'cell' ), 10, 2 );
			add_filter( "manage_edit-{$post_type}_sortable_columns", array( self::class, 'sortable' ) );
		}
	}

	/**
	 * Column header, after the SEO column (or before the date).
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$after = isset( $columns['eo_seo'] ) ? 'eo_seo' : ( isset( $columns['date'] ) ? null : array_key_last( $columns ) );
		$added = array();
		foreach ( $columns as $key => $label ) {
			if ( null === $after && 'date' === $key ) {
				$added[ self::COLUMN ] = __( 'Clicks', 'eo-seo' );
			}
			$added[ $key ] = $label;
			if ( $after === $key ) {
				$added[ self::COLUMN ] = __( 'Clicks', 'eo-seo' );
			}
		}

		return $added;
	}

	/**
	 * Sortable column: the most clicked first.
	 *
	 * @param array<string, mixed> $columns Sortable columns.
	 * @return array<string, mixed>
	 */
	public static function sortable( array $columns ): array {
		$columns[ self::COLUMN ] = array( self::COLUMN, true );

		return $columns;
	}

	/**
	 * Cell of a content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post ID.
	 */
	public static function cell( string $column, int $post_id ): void {
		global $wp_query;

		if ( self::COLUMN !== $column ) {
			return;
		}

		if ( null === self::$totals ) {
			$ids          = $wp_query instanceof \WP_Query ? wp_list_pluck( (array) $wp_query->posts, 'ID' ) : array();
			self::$totals = Stats::totals_by_post( $ids ? $ids : array( $post_id ) );
		}

		if ( 'publish' !== get_post_status( $post_id ) ) {
			echo '<span aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__( 'Not published', 'eo-seo' ) . '</span>';
			return;
		}

		$period = (array) Stats::period();
		$totals = self::$totals[ $post_id ] ?? array(
			'clicks'      => 0,
			'impressions' => 0,
			'position'    => 0.0,
			'previous'    => 0,
		);

		[ $delta, $trend ] = Dashboard_Page::change( $totals['clicks'], $totals['previous'] );

		$title = sprintf(
			/* translators: 1: start date, 2: end date. */
			__( 'From %1$s to %2$s', 'eo-seo' ),
			wp_date( get_option( 'date_format' ), strtotime( $period['start'] ) ),
			wp_date( get_option( 'date_format' ), strtotime( $period['end'] ) )
		);

		// Lines of the tooltip: label => figure.
		$lines = array();
		if ( $totals['impressions'] ) {
			$lines[ __( 'Clicks', 'eo-seo' ) ]             = number_format_i18n( $totals['clicks'] );
			$lines[ __( 'Impressions', 'eo-seo' ) ]        = number_format_i18n( $totals['impressions'] );
			$lines[ __( 'Click-through rate', 'eo-seo' ) ] = number_format_i18n( 100 * $totals['clicks'] / $totals['impressions'], 1 ) . ' %';
			$lines[ __( 'Average position', 'eo-seo' ) ]   = number_format_i18n( $totals['position'], 1 );
		}
		if ( $totals['impressions'] || $totals['previous'] ) {
			$lines[ __( 'Clicks of the 28 days before', 'eo-seo' ) ] = number_format_i18n( $totals['previous'] );
		}

		// The figures of the editor (Google tab), for the people who can edit the content.
		$link = ! Compat::has_conflict() && current_user_can( 'edit_post', $post_id )
			? add_query_arg( 'eo-seo', 'google', (string) get_edit_post_link( $post_id, 'raw' ) )
			: '';

		include EO_SEO_DIR . 'admin/views/list-clicks.php';
	}

	/**
	 * Sorts the list by the clicks of the period (contents Google never showed last).
	 *
	 * @param array<string, string> $clauses Query clauses.
	 * @param \WP_Query             $query   Query.
	 * @return array<string, string>
	 */
	public static function sort( array $clauses, \WP_Query $query ): array {
		global $wpdb;

		if ( ! is_admin() || ! $query->is_main_query() || self::COLUMN !== $query->get( 'orderby' ) ) {
			return $clauses;
		}
		$period = Stats::period();
		if ( ! $period ) {
			return $clauses;
		}

		$order              = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$clauses['join']   .= $wpdb->prepare(
			" LEFT JOIN ( SELECT post_id, SUM( clicks ) AS clicks FROM %i WHERE day BETWEEN %s AND %s GROUP BY post_id ) eo_seo_gsc ON eo_seo_gsc.post_id = {$wpdb->posts}.ID",
			Stats::pages_table(),
			$period['start'],
			$period['end']
		);
		$clauses['orderby'] = "COALESCE( eo_seo_gsc.clicks, 0 ) {$order}, {$wpdb->posts}.post_date DESC";

		return $clauses;
	}
}

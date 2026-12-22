<?php
/**
 * Screen "Dashboard".
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Checks;
use EoSeo\Google\Connection;
use EoSeo\Google\Opportunities;
use EoSeo\Site_Audit;
use EoSeo\Site_Scan;
use EoSeo\Status;

defined( 'ABSPATH' ) || exit;

/**
 * SEO review of the site, with a link to fix each point.
 */
final class Dashboard_Page {

	/**
	 * Renders the screen.
	 */
	public static function render(): void {
		$items  = Site_Audit::run();
		$groups = array(
			'settings' => __( 'Settings', 'eo-seo' ),
			'indexing' => __( 'Indexing', 'eo-seo' ),
			'contents' => __( 'Contents', 'eo-seo' ),
		);
		$levels = Status::count_by_level();
		$scan   = Site_Scan::state();
		$labels = Checks::levels();
		$statuses = array_column( $items, 'status' );
		$score    = array(
			'good'    => count( array_keys( $statuses, 'good', true ) ),
			'total'   => count( $items ),
			// Color of the bar: the worst point of the review, like the badges.
			'level'   => in_array( 'error', $statuses, true ) ? 'problem' : ( in_array( 'warning', $statuses, true ) ? 'improve' : 'good' ),
			'percent' => 0,
		);
		if ( $score['total'] ) {
			$score['percent'] = (int) round( 100 * $score['good'] / $score['total'] );
		}

		$google = self::google();

		include EO_SEO_DIR . 'admin/views/dashboard.php';
	}

	/**
	 * Card "Google opportunities": state of the connection, totals of the site, and the 50
	 * opportunities with the biggest gain, overall and per type.
	 *
	 * @return array<string, mixed>
	 */
	private static function google(): array {
		$connected = Connection::is_connected() && '' !== Connection::data()['property'];
		$data      = $connected ? Opportunities::get() : null;
		$lists     = array();

		if ( $data ) {
			$lists['all'] = array_slice( $data['items'], 0, 50 );
			foreach ( array_keys( Opportunities::types() ) as $type ) {
				$lists[ $type ] = array_slice( array_values( array_filter( $data['items'], static fn( array $item ): bool => $type === $item['type'] ) ), 0, 50 );
			}
			// Link to the Google tab of the editor, for the people who can edit the content.
			foreach ( $lists as &$list ) {
				foreach ( $list as &$item ) {
					$item['edit'] = $item['post_id'] && current_user_can( 'edit_post', $item['post_id'] )
						? add_query_arg( 'eo-seo', 'google', (string) get_edit_post_link( $item['post_id'], 'raw' ) )
						: '';
				}
				unset( $item );
			}
			unset( $list );
		}

		return array(
			'connected'    => $connected,
			'settings_url' => Google_Actions::screen_url(),
			'data'         => $data,
			'lists'        => $lists,
			'types'        => Opportunities::types(),
			'tiles'        => $data ? self::tiles( $data['site']['current'], $data['site']['previous'] ) : array(),
		);
	}

	/**
	 * Totals of the site against the 28 days before.
	 *
	 * @param array<string, float|int> $now    Totals of the period.
	 * @param array<string, float|int> $before Totals of the period before.
	 * @return array<int, array{label: string, value: string, delta: string, trend: string}>
	 */
	private static function tiles( array $now, array $before ): array {
		$change = array( self::class, 'change' );

		$tiles = array(
			array( __( 'Clicks', 'eo-seo' ), number_format_i18n( $now['clicks'] ), $change( $now['clicks'], $before['clicks'] ) ),
			array( __( 'Impressions', 'eo-seo' ), number_format_i18n( $now['impressions'] ), $change( $now['impressions'], $before['impressions'] ) ),
			array( __( 'Click-through rate', 'eo-seo' ), $now['impressions'] ? number_format_i18n( $now['ctr'] * 100, 1 ) . ' %' : '–', array( '', '' ) ),
			array( __( 'Average position', 'eo-seo' ), $now['position'] ? number_format_i18n( $now['position'], 1 ) : '–', $change( $now['position'], $before['position'], true ) ),
		);

		return array_map(
			static fn( array $tile ): array => array(
				'label' => $tile[0],
				'value' => $tile[1],
				'delta' => $tile[2][0],
				'trend' => $tile[2][1],
			),
			$tiles
		);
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
}

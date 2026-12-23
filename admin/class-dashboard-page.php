<?php
/**
 * Screen "Dashboard".
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Checks;
use EoSeo\Google\Analytics;
use EoSeo\Google\Connection;
use EoSeo\Google\Opportunities;
use EoSeo\Google\Page_Speed;
use EoSeo\Google\Stats;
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
		$items    = Site_Audit::run();
		$groups   = array(
			'settings' => __( 'Settings', 'eo-seo' ),
			'indexing' => __( 'Indexing', 'eo-seo' ),
			'contents' => __( 'Contents', 'eo-seo' ),
		);
		$levels   = Status::count_by_level();
		$scan     = Site_Scan::state();
		$labels   = Checks::levels();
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
		$speed  = self::speed();

		include EO_SEO_DIR . 'admin/views/dashboard.php';
	}

	/**
	 * Card "Speed of the home page".
	 *
	 * @return array<string, mixed>
	 */
	private static function speed(): array {
		$state = Page_Speed::state();

		return array(
			'status'  => Page_Speed::status(),
			'enabled' => $state['enabled'],
			'error'   => $state['error'],
			'refresh' => Page_Speed::should_refresh(),
			'devices' => Page_Speed::report(),
			'levels'  => Checks::levels(),
		);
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
			'analytics'    => self::analytics(),
		);
	}

	/**
	 * What the visitors do once on the site (Analytics through Site Kit).
	 *
	 * @return array{refresh: bool, tiles: array<int, array<string, string>>, start: string, end: string}
	 */
	private static function analytics(): array {
		$site  = Analytics::for_site();
		$tiles = array();
		if ( $site ) {
			$known = $site['sessions'] > 0;
			$tiles = array(
				array( __( 'Visits', 'eo-seo' ), number_format_i18n( $site['sessions'] ), Stats::change( $site['sessions'], $site['previous'] ), number_format_i18n( $site['previous'] ) ),
				array( __( 'Engaged visits', 'eo-seo' ), $known ? number_format_i18n( $site['engagement'] * 100 ) . ' %' : '–', array( '', '' ) ),
				array( __( 'Average duration', 'eo-seo' ), $known ? Analytics::format_duration( $site['duration'] ) : '–', array( '', '' ) ),
				array( __( 'Key events', 'eo-seo' ), number_format_i18n( $site['key_events'] ), array( '', '' ) ),
			);
		}

		return array(
			// The browser asks for the update once the page is shown: no wait here.
			'refresh' => Analytics::should_refresh(),
			'tiles'   => self::format_tiles( $tiles ),
			'start'   => $site['start'] ?? '',
			'end'     => $site['end'] ?? '',
		);
	}

	/**
	 * Totals of the site against the 28 days before.
	 *
	 * @param array<string, float|int> $now    Totals of the period.
	 * @param array<string, float|int> $before Totals of the period before.
	 * @return array<int, array<string, string>>
	 */
	private static function tiles( array $now, array $before ): array {
		$change = array( Stats::class, 'change' );

		$tiles = array(
			array( __( 'Clicks', 'eo-seo' ), number_format_i18n( $now['clicks'] ), $change( $now['clicks'], $before['clicks'] ), number_format_i18n( $before['clicks'] ) ),
			array( __( 'Impressions', 'eo-seo' ), number_format_i18n( $now['impressions'] ), $change( $now['impressions'], $before['impressions'] ), number_format_i18n( $before['impressions'] ) ),
			array( __( 'Click-through rate', 'eo-seo' ), $now['impressions'] ? number_format_i18n( $now['ctr'] * 100, 1 ) . ' %' : '–', array( '', '' ) ),
			array( __( 'Average position', 'eo-seo' ), $now['position'] ? number_format_i18n( $now['position'], 1 ) : '–', $change( $now['position'], $before['position'], true ), number_format_i18n( $before['position'], 1 ), __( 'Position 1 is the top of Google: a lower number is better.', 'eo-seo' ) ),
		);

		return self::format_tiles( $tiles );
	}

	/**
	 * Names the values of the tiles for the view.
	 *
	 * @param array<int, array{0: string, 1: string, 2: array{0: string, 1: string}, 3?: string, 4?: string}> $tiles Label, value, change, value before, hint.
	 * @return array<int, array{label: string, value: string, delta: string, trend: string, previous: string, hint: string}>
	 */
	private static function format_tiles( array $tiles ): array {
		return array_map(
			static fn( array $tile ): array => array(
				'label'    => $tile[0],
				'value'    => $tile[1],
				'delta'    => $tile[2][0],
				'trend'    => $tile[2][1],
				'previous' => $tile[3] ?? '',
				'hint'     => $tile[4] ?? '',
			),
			$tiles
		);
	}
}

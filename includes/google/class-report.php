<?php
/**
 * Search Console figures and opportunities, as given to the AI by the abilities.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use EoSeo\Analysis;
use EoSeo\Compat;
use EoSeo\Proposals;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the copy kept by Stats: never calls Google, never changes anything.
 */
final class Report {

	/**
	 * Opportunities per page.
	 */
	private const PER_PAGE = 20;

	/**
	 * Whether there are figures, over which days, and why not otherwise.
	 *
	 * @return array<string, mixed>
	 */
	public static function availability(): array {
		$state = Stats::state();

		if ( ! Stats::available() ) {
			if ( ! Connection::is_connected() ) {
				$reason = 'The site is not connected to Search Console: an administrator connects it in EO SEO › Settings › Webmaster tools.';
			} elseif ( '' === Connection::data()['property'] ) {
				$reason = 'Connected to Google, but no Search Console property is chosen: an administrator chooses it in EO SEO › Settings › Webmaster tools.';
			} else {
				$reason = 'Connected, but the figures were not copied yet: they are updated once a day.';
			}

			return array_filter(
				array(
					'available'  => false,
					'reason'     => $reason,
					'last_error' => $state['error'],
				),
				static fn( $value ) => '' !== $value
			);
		}

		return array_filter(
			array(
				'available'                => true,
				'period'                   => Stats::period(),
				'last_update'              => gmdate( 'c', $state['time'] ),
				'last_error'               => $state['error'],
				// Their fields are the ones shown on the front: those of EO SEO would have no effect.
				'other_seo_plugins_active' => Compat::active_plugins(),
			),
			static fn( $value ) => '' !== $value && array() !== $value
		);
	}

	/**
	 * Figures of the site and its opportunities, biggest estimated gain first.
	 *
	 * @param string $type Type of opportunity (empty: all).
	 * @param int    $page Page number.
	 * @return array<string, mixed>
	 */
	public static function opportunities( string $type = '', int $page = 1 ): array {
		$report = self::availability();
		$data   = $report['available'] ? Opportunities::get() : null;
		if ( ! $data ) {
			return $report;
		}

		$visits = Analytics::for_site();
		if ( $visits ) {
			$report['analytics'] = self::visits( $visits );
		}

		$items = $data['items'];
		if ( isset( Opportunities::types()[ $type ] ) ) {
			$items = array_values( array_filter( $items, static fn( array $item ): bool => $type === $item['type'] ) );
		}

		$waiting = self::contents_with_proposal();
		$shown   = array();
		foreach ( array_slice( $items, ( max( 1, $page ) - 1 ) * self::PER_PAGE, self::PER_PAGE ) as $item ) {
			$post = $item['post_id'] ? get_post( $item['post_id'] ) : null;
			$row  = array(
				'type'           => $item['type'],
				'id'             => $post ? $post->ID : null,
				'title'          => $item['title'],
				'url'            => $item['url'],
				'estimated_gain' => $item['gain'],
				'message'        => $item['message'],
			);
			if ( '' !== $item['query'] ) {
				$row['query'] = $item['query'];
			}
			if ( $post ) {
				$row['pending_proposal'] = isset( $waiting[ $post->ID ] );
				// What is shown in Google now, to write a better one without another call.
				if ( 'title' === $item['type'] ) {
					$analysis           = new Analysis( $post );
					$row['seo_title']   = $analysis->seo_title;
					$row['description'] = $analysis->description;
				}
			}
			$shown[] = $row;
		}

		return $report + array(
			'site'   => array_map( array( self::class, 'figures' ), $data['site'] ),
			'counts' => $data['counts'],
			'total'  => count( $items ),
			'pages'  => (int) ceil( count( $items ) / self::PER_PAGE ),
			'items'  => $shown,
		);
	}

	/**
	 * Figures of a content, its searches and the suggestions drawn from them.
	 *
	 * @param \WP_Post $post Content.
	 * @return array<string, mixed>
	 */
	public static function post( \WP_Post $post ): array {
		$analysis = new Analysis( $post );
		$content  = array(
			'id'               => $post->ID,
			'title'            => $analysis->post_title,
			'url'              => (string) get_permalink( $post ),
			'status'           => $post->post_status,
			'seo_title'        => $analysis->seo_title,
			'description'      => $analysis->description,
			'focus_keyword'    => $analysis->keyword,
			'noindex'          => $analysis->noindex,
			'pending_proposal' => isset( self::contents_with_proposal()[ $post->ID ] ),
		);

		// Independent from Search Console: Analytics comes from Site Kit.
		$visits = Analytics::for_post( $post->ID );
		if ( $visits ) {
			$content['analytics'] = self::visits( $visits );
		}

		$report = self::availability();
		$stats  = $report['available'] ? Stats::for_post( $post->ID, $analysis->keyword ) : null;
		if ( ! $stats ) {
			return $report + $content;
		}

		$keyphrase = $stats['keyphrase']['stats'] ?? null;

		return $report + $content + array(
			'current'           => self::figures( $stats['current'] ),
			'previous'          => self::figures( $stats['previous'] ),
			'queries'           => array_map( array( self::class, 'figures' ), $stats['queries'] ),
			'query_count'       => $stats['query_count'],
			// Null: no focus keyphrase, or Google does not show the content on it.
			'focus_keyword_now' => $keyphrase ? self::figures( $keyphrase ) : null,
			'competing_pages'   => array_map(
				static fn( array $group ): array => array(
					'query' => $group['query'],
					'pages' => array_map(
						static fn( array $page ): array => array(
							'id'    => $page['post_id'] ? $page['post_id'] : null,
							'title' => $page['title'],
							'url'   => $page['url'],
						) + self::figures( $page ),
						$group['pages']
					),
				),
				$stats['competitors']
			),
			// Hidden from Google on purpose, or not published: no impression is normal.
			'suggestions'       => array_merge(
				$stats['current']['impressions'] || ( 'publish' === $post->post_status && ! $analysis->noindex ) ? Insights::for_post( $stats, $post ) : array(),
				$visits ? Insights::for_visits( $visits ) : array()
			),
		);
	}

	/**
	 * Clicks, impressions, click-through rate in percent and position (0 impression: no position).
	 *
	 * @param array<string, mixed> $row Figures.
	 * @return array<string, mixed>
	 */
	private static function figures( array $row ): array {
		$figures = array(
			'clicks'      => $row['clicks'],
			'impressions' => $row['impressions'],
			'ctr_percent' => round( $row['ctr'] * 100, 2 ),
			'position'    => $row['impressions'] ? $row['position'] : null,
		);

		return isset( $row['query'] ) ? array( 'query' => $row['query'] ) + $figures : $figures;
	}

	/**
	 * Visits from the search engines (Analytics).
	 *
	 * @param array<string, mixed> $visits Figures.
	 * @return array<string, mixed>
	 */
	private static function visits( array $visits ): array {
		return array(
			'period'          => array(
				'start' => $visits['start'],
				'end'   => $visits['end'],
			),
			'visits'          => $visits['sessions'],
			'visits_before'   => $visits['previous'],
			'engaged_percent' => $visits['sessions'] ? round( $visits['engagement'] * 100, 1 ) : null,
			'average_seconds' => $visits['sessions'] ? $visits['duration'] : null,
			'key_events'      => $visits['key_events'],
		);
	}

	/**
	 * Contents that already have SEO fields waiting for a person.
	 *
	 * @return array<int, true> By content.
	 */
	private static function contents_with_proposal(): array {
		$ids = array();
		foreach ( Proposals::pending( 'fields' ) as $item ) {
			if ( 'post' === $item['object_type'] ) {
				$ids[ (int) $item['object_id'] ] = true;
			}
		}

		return $ids;
	}
}

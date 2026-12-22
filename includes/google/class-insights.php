<?php
/**
 * Suggestions drawn from the Search Console figures of a content (rules, no AI).
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the figures of Stats::for_post() into suggestions a person can act on.
 * Each suggestion has an id (stable, for the AI and the tests), a level (problem,
 * improve, good) and a message.
 */
final class Insights {

	/**
	 * Impressions over the period from which the click-through rate means something.
	 */
	public const MIN_IMPRESSIONS = 100;

	/**
	 * Click-through rate under which the title and description are worth rewriting.
	 */
	public const LOW_CTR = 0.02;

	/**
	 * Share of engaged visits under which the page does not give what the visitors look for.
	 */
	public const LOW_ENGAGEMENT = 0.4;

	/**
	 * Clicks of the period before from which a drop is reported.
	 */
	public const MIN_CLICKS_DROP = 10;

	/**
	 * Drop of clicks reported (share of the period before).
	 */
	public const DROP = 0.3;

	/**
	 * Suggestions for a content.
	 *
	 * @param array<string, mixed> $stats   Figures (Stats::for_post()).
	 * @param \WP_Post|null        $post    Content (its age matters for the pages without impressions).
	 * @return array<int, array{id: string, level: string, message: string}>
	 */
	public static function for_post( array $stats, ?\WP_Post $post = null ): array {
		$items   = array();
		$current = $stats['current'];
		$top     = $stats['top_query'];
		$target  = $stats['keyphrase'];

		// No impression at all: Google does not show the page (new, not indexed, or no demand).
		if ( 0 === $current['impressions'] ) {
			$old = $post && strtotime( $post->post_date_gmt ) < time() - 30 * DAY_IN_SECONDS;
			if ( $old ) {
				$items[] = self::item( 'no_impressions', 'problem', __( 'Google showed this page in no search over the period. Check that it is indexed (URL inspection in Search Console), and that its title and text use the words people search.', 'eo-seo' ) );
			} else {
				$items[] = self::item( 'no_impressions', 'improve', __( 'No search shows this page yet. A new page often needs a few weeks before Google shows it.', 'eo-seo' ) );
			}
			return $items;
		}

		// Focus keyphrase compared with what Google really shows.
		if ( null === $target ) {
			if ( $top ) {
				$items[] = self::item(
					'no_keyphrase',
					'improve',
					/* translators: %s: search. */
					sprintf( __( 'No focus keyphrase: Google mostly shows this page on "%s". Use it as focus keyphrase if it is the subject of the page.', 'eo-seo' ), $top['query'] )
				);
			}
		} elseif ( null === $target['stats'] ) {
			if ( $top ) {
				/* translators: 1: focus keyphrase, 2: search. */
				$message = sprintf( __( 'Google does not show this page on your focus keyphrase "%1$s", but mostly on "%2$s". Work the keyphrase in the title, the headings and the text, or choose a keyphrase closer to what the page answers.', 'eo-seo' ), $target['query'], $top['query'] );
			} else {
				/* translators: %s: focus keyphrase. */
				$message = sprintf( __( 'Google does not show this page on your focus keyphrase "%s" yet.', 'eo-seo' ), $target['query'] );
			}
			$items[] = self::item( 'keyphrase_missing', 'problem', $message );
		} elseif ( $top && mb_strtolower( $top['query'] ) !== mb_strtolower( $target['query'] ) && $top['impressions'] > 2 * $target['stats']['impressions'] ) {
			$items[] = self::item(
				'keyphrase_not_main',
				'improve',
				/* translators: 1: focus keyphrase, 2: search. */
				sprintf( __( 'Your focus keyphrase is "%1$s", but Google shows this page more on "%2$s". Make sure the page answers the search you want, or change the keyphrase.', 'eo-seo' ), $target['query'], $top['query'] )
			);
		} elseif ( $target['stats']['position'] <= 3 ) {
			$items[] = self::item(
				'keyphrase_top',
				'good',
				/* translators: 1: focus keyphrase, 2: average position. */
				sprintf( __( 'On "%1$s", the page is in the top 3 (average position %2$s).', 'eo-seo' ), $target['query'], number_format_i18n( $target['stats']['position'], 1 ) )
			);
		}

		// Many impressions, few clicks: the result does not make people click.
		if ( $current['impressions'] >= self::MIN_IMPRESSIONS && $current['ctr'] < self::LOW_CTR && $current['position'] <= 10 ) {
			$items[] = self::item(
				'low_ctr',
				'improve',
				/* translators: 1: number of impressions, 2: click-through rate. */
				sprintf( __( '%1$s impressions but only %2$s of clicks: rewrite the SEO title and the meta description so that they make people want to click.', 'eo-seo' ), number_format_i18n( $current['impressions'] ), number_format_i18n( $current['ctr'] * 100, 1 ) . ' %' )
			);
		}

		// Searches on page 2 or at the bottom of page 1: worth working.
		$close = array_values(
			array_filter(
				$stats['queries'],
				static fn( array $query ): bool => $query['position'] >= 5 && $query['position'] <= 20 && $query['impressions'] >= 10
			)
		);
		if ( $close ) {
			$names   = array_map(
				/* translators: 1: search, 2: average position. */
				static fn( array $query ): string => sprintf( __( '"%1$s" (%2$s)', 'eo-seo' ), $query['query'], number_format_i18n( $query['position'], 1 ) ),
				array_slice( $close, 0, 3 )
			);
			$items[] = self::item(
				'almost_top',
				'improve',
				/* translators: %s: list of searches with their position. */
				sprintf( __( 'Almost on the first results: %s. Enrich the page on these subjects (a section, a heading, an example) to move up.', 'eo-seo' ), implode( ', ', $names ) )
			);
		}

		// Other pages of the site on the same searches.
		foreach ( $stats['competitors'] as $competitor ) {
			$page    = $competitor['pages'][0];
			$name    = '' !== $page['title'] ? $page['title'] : $page['url'];
			$items[] = self::item(
				'cannibalization',
				'improve',
				/* translators: 1: search, 2: title or address of the other page. */
				sprintf( __( 'On "%1$s", Google also shows another page of the site: %2$s. Two pages on the same search compete: give each its own subject, or merge them.', 'eo-seo' ), $competitor['query'], $name )
			);
		}

		// Fewer clicks than the period before.
		$previous = $stats['previous'];
		if ( $previous['clicks'] >= self::MIN_CLICKS_DROP && $current['clicks'] < $previous['clicks'] * ( 1 - self::DROP ) ) {
			$items[] = self::item(
				'clicks_drop',
				'problem',
				/* translators: 1: clicks of the period, 2: clicks of the period before. */
				sprintf( __( 'Clicks are dropping: %1$s over the last 28 days against %2$s the 28 days before. Check the positions of the main searches, and update the content.', 'eo-seo' ), number_format_i18n( $current['clicks'] ), number_format_i18n( $previous['clicks'] ) )
			);
		}

		return $items;
	}

	/**
	 * Suggestion drawn from the visits (Analytics): people come, but leave at once.
	 *
	 * @param array<string, mixed> $visits Figures (Analytics::for_post()).
	 * @return array<int, array{id: string, level: string, message: string}>
	 */
	public static function for_visits( array $visits ): array {
		if ( $visits['sessions'] < Analytics::MIN_SESSIONS || $visits['engagement'] >= self::LOW_ENGAGEMENT ) {
			return array();
		}

		return array(
			self::item(
				'low_engagement',
				'improve',
				/* translators: 1: number of visits, 2: share of engaged visits. */
				sprintf( __( '%1$s visits from the search engines, but only %2$s are engaged: the others leave at once. Answer the search from the first lines, and offer a next step (link, form, call).', 'eo-seo' ), number_format_i18n( $visits['sessions'] ), number_format_i18n( $visits['engagement'] * 100 ) . ' %' )
			),
		);
	}

	/**
	 * The most important suggestion, where there is room for one only (admin bar): problems first,
	 * then what can bring clicks, and the good news when there is nothing else.
	 *
	 * @param array<int, array{id: string, level: string, message: string}> $items Suggestions of for_post().
	 * @return array{id: string, level: string, message: string}|null
	 */
	public static function main( array $items ): ?array {
		$levels = array( 'problem', 'improve', 'good' );
		$ids    = array( 'clicks_drop', 'keyphrase_missing', 'low_ctr', 'low_engagement', 'almost_top', 'cannibalization', 'keyphrase_not_main', 'no_keyphrase' );
		$rank   = static fn( array $item ): array => array(
			(int) array_search( $item['level'], $levels, true ),
			in_array( $item['id'], $ids, true ) ? (int) array_search( $item['id'], $ids, true ) : count( $ids ),
		);
		usort( $items, static fn( array $a, array $b ): int => $rank( $a ) <=> $rank( $b ) );

		return $items[0] ?? null;
	}

	/**
	 * A suggestion.
	 *
	 * @param string $id      Identifier.
	 * @param string $level   problem, improve or good.
	 * @param string $message Message.
	 * @return array{id: string, level: string, message: string}
	 */
	private static function item( string $id, string $level, string $message ): array {
		return array(
			'id'      => $id,
			'level'   => $level,
			'message' => $message,
		);
	}
}

<?php
/**
 * Contents in noindex left out of the lists of the site.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * With the "hide_noindex" setting, the contents set to noindex no longer appear in the main lists
 * of the site: blog, categories, archives and internal search. Menus, feeds, secondary lists and the
 * administration do not change, and the content keeps its own address.
 */
final class Noindex_Lists {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'pre_get_posts', array( self::class, 'filter' ), 20 );
	}

	/**
	 * Adds the condition to the main list of the page; the conditions already there are kept.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter( \WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || $query->is_singular() || $query->is_feed() || ! Settings::get( 'hide_noindex' ) ) {
			return;
		}

		$query->set( 'meta_query', Sitemaps::without_noindex( (array) $query->get( 'meta_query' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Choice of the administrator, one paginated query per page.

		// WordPress adds the sticky posts to the first page without any condition.
		if ( $query->is_home() ) {
			$hidden = array_filter( array_map( 'intval', (array) get_option( 'sticky_posts' ) ), static fn( $id ) => (bool) get_post_meta( $id, '_eo_seo_noindex', true ) );
			if ( $hidden ) {
				$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), array_values( $hidden ) ) );
			}
		}
	}
}

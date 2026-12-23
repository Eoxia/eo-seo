<?php
/**
 * Pages whose content is a list or a tool of the site, not a text.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Recognizes the page of the posts, the pages of the shop plugins (shop, cart, account…) and the pages
 * that list contents with a block: their text is short or empty on purpose.
 */
final class Archive_Pages {

	/**
	 * Blocks that list contents.
	 */
	private const LIST_BLOCKS = array( 'core/query', 'core/latest-posts', 'woocommerce/product-collection' );

	/**
	 * Settings that change the page of the posts.
	 */
	private const OPTIONS = array( 'show_on_front', 'page_for_posts' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		foreach ( self::OPTIONS as $option ) {
			add_action( 'add_option_' . $option, array( Site_Scan::class, 'schedule_after_change' ), 10, 0 );
			add_action( 'update_option_' . $option, array( Site_Scan::class, 'schedule_after_change' ), 10, 0 );
		}
	}

	/**
	 * Whether a content is the "Posts page" of the reading settings. WordPress lists the posts there
	 * and never shows the content of the page itself.
	 *
	 * @param \WP_Post $post Content.
	 */
	public static function is_posts_page( \WP_Post $post ): bool {
		return 'page' === get_option( 'show_on_front' ) && $post->ID > 0 && (int) get_option( 'page_for_posts' ) === $post->ID;
	}

	/**
	 * Whether a content shows a list or a tool of the site rather than a text.
	 *
	 * @param \WP_Post $post Content (its unsaved text in the editor).
	 */
	public static function is_archive( \WP_Post $post ): bool {
		$archive = self::is_posts_page( $post ) || in_array( $post->ID, self::shop_page_ids(), true );

		foreach ( $archive ? array() : self::LIST_BLOCKS as $block ) {
			if ( has_block( $block, $post->post_content ) ) {
				$archive = true;
				break;
			}
		}

		/**
		 * Filters whether a content is an archive page: the length of its text and its links are not checked.
		 *
		 * @param bool     $archive Whether it is an archive page.
		 * @param \WP_Post $post    Content.
		 */
		return (bool) apply_filters( 'eo_seo_is_archive_page', $archive, $post );
	}

	/**
	 * Pages filled by the active shop plugins. The terms of sale are left out: they are a text to write.
	 *
	 * @return int[]
	 */
	private static function shop_page_ids(): array {
		$ids = array();

		if ( defined( 'PLUGIN_WPSHOP_PATH' ) ) {
			$pages = (array) get_option( 'wps_page_ids', array() );
			$ids   = array_values( array_intersect_key( $pages, array_flip( array( 'shop_id', 'cart_id', 'checkout_id', 'my_account_id', 'connection_id' ) ) ) );
		}

		if ( defined( 'WC_VERSION' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
				$ids[] = get_option( 'woocommerce_' . $page . '_page_id', 0 );
			}
		}

		return array_filter( array_map( 'intval', $ids ) );
	}
}

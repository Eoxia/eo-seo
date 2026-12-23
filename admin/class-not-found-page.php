<?php
/**
 * Screen "404 errors".
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Not_Found_Log;

defined( 'ABSPATH' ) || exit;

/**
 * Missing addresses, most viewed first, with a suggested destination and a quick redirect form.
 */
final class Not_Found_Page {

	/**
	 * Rows per page.
	 */
	private const PER_PAGE = 50;

	/**
	 * Renders the screen.
	 */
	public static function render(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Filter and pagination.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		$status = in_array( $status, Not_Found_Log::statuses(), true ) ? $status : Not_Found_Log::STATUS_NEW;
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable

		$result      = Not_Found_Log::query( $status, $paged, self::PER_PAGE );
		$rows        = $result['rows'];
		$total       = $result['total'];
		$bulk        = self::bulk_actions( $status );
		$pages       = (int) ceil( $result['total'] / self::PER_PAGE );
		$suggestions = array();
		foreach ( $rows as $row ) {
			$suggestions[ $row->id ] = Not_Found_Log::STATUS_NEW === $status ? Not_Found_Log::suggest_target( $row->url ) : '';
		}

		include EO_SEO_DIR . 'admin/views/not-found.php';
	}

	/**
	 * Actions on the ticked rows of a list.
	 *
	 * @param string $status Status of the list.
	 * @return array<string, string>
	 */
	private static function bulk_actions( string $status ): array {
		$actions = array(
			'redirect'                    => __( 'Redirect to the suggested address', 'eo-seo' ),
			Not_Found_Log::STATUS_DONE    => __( 'Mark as handled', 'eo-seo' ),
			Not_Found_Log::STATUS_IGNORED => __( 'Always ignore', 'eo-seo' ),
			Not_Found_Log::STATUS_NEW     => __( 'Back to handle', 'eo-seo' ),
			'delete'                      => __( 'Delete', 'eo-seo' ),
		);
		unset( $actions[ $status ] );
		if ( Not_Found_Log::STATUS_NEW !== $status ) {
			unset( $actions['redirect'] );
		}

		return $actions;
	}
}

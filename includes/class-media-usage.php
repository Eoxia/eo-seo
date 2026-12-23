<?php
/**
 * Where images of the media library are used.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the contents that show an image: as featured image (the text of the media library is used)
 * or placed in the content (the block keeps its own alternative text, read here; when it is empty,
 * visitors get the one of the media library, see Image_Alt).
 */
final class Media_Usage {

	/**
	 * Image shown as featured image: its alternative text is the one of the media library.
	 */
	const FEATURED = 'featured';

	/**
	 * Image placed in the content: its alternative text is the one written in the block.
	 */
	const CONTENT = 'content';

	/**
	 * Statuses that are not real contents.
	 */
	const SKIPPED_STATUSES = array( 'trash', 'auto-draft', 'inherit' );

	/**
	 * Types that never show an image of the library to visitors.
	 */
	const SKIPPED_TYPES = array( 'revision', 'attachment', 'nav_menu_item', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_global_styles' );

	/**
	 * Contents using each image.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return array<int, array<int, array{post_id: int, title: string, post_type: string, status: string, where: string, alt: string|null, no_attribute: bool}>>
	 *         Keyed by attachment ID. "alt" is the text of the block (null for a featured image);
	 *         "no_attribute": an image of the content has no alt attribute at all, so the text of the media library is not used.
	 */
	public static function find( array $ids ): array {
		global $wpdb;

		$ids   = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$found = array_fill_keys( $ids, array() );
		if ( ! $ids ) {
			return $found;
		}

		$skip_types    = implode( ', ', array_fill( 0, count( self::SKIPPED_TYPES ), '%s' ) );
		$skip_statuses = implode( ', ', array_fill( 0, count( self::SKIPPED_STATUSES ), '%s' ) );
		$in_ids        = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );

		// Featured images.
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Lists of placeholders built above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for the whole page of the list.
		$featured = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_type, p.post_status, m.meta_value AS image
				FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.meta_key = '_thumbnail_id' AND m.meta_value IN ( $in_ids )
				AND p.post_type NOT IN ( $skip_types ) AND p.post_status NOT IN ( $skip_statuses )
				ORDER BY p.post_modified DESC",
				array_merge( $ids, self::SKIPPED_TYPES, self::SKIPPED_STATUSES )
			)
		);

		foreach ( $featured as $row ) {
			if ( ! post_type_exists( $row->post_type ) ) {
				continue; // Left by a deactivated plugin: nobody sees it.
			}
			$found[ (int) $row->image ][] = self::entry( $row, self::FEATURED, null );
		}

		// Images placed in the contents: blocks and the classic editor both add the class "wp-image-{ID}".
		$likes = implode( ' OR ', array_fill( 0, count( $ids ), 'post_content LIKE %s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One query for the whole page of the list.
		$contents = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts}
				WHERE post_type NOT IN ( $skip_types ) AND post_status NOT IN ( $skip_statuses ) AND ( $likes )
				ORDER BY post_modified DESC",
				array_merge( self::SKIPPED_TYPES, self::SKIPPED_STATUSES, array_map( static fn( $id ) => '%' . $wpdb->esc_like( 'wp-image-' . $id ) . '%', $ids ) )
			)
		);
		// phpcs:enable

		foreach ( $contents as $row ) {
			if ( ! post_type_exists( $row->post_type ) ) {
				continue;
			}
			foreach ( $ids as $id ) {
				$alts = self::block_alts( (string) $row->post_content, $id );
				if ( null === $alts ) {
					continue;
				}
				// The worst case wins: one empty text in the content is enough to flag it.
				$alt = in_array( '', $alts, true ) ? '' : (string) reset( $alts );

				$found[ $id ][] = self::entry( $row, self::CONTENT, $alt, self::lacks_attribute( (string) $row->post_content, $id ) );
			}
		}

		return $found;
	}

	/**
	 * Alternative texts of an image placed in a content.
	 *
	 * @param string $content Content.
	 * @param int    $id      Attachment ID.
	 * @return string[]|null Texts (empty string when missing), null when the image is not in the content.
	 */
	public static function block_alts( string $content, int $id ): ?array {
		if ( ! preg_match_all( '/<img\b[^>]*\bwp-image-' . $id . '(?![0-9])[^>]*>/i', $content, $tags ) ) {
			return null;
		}

		return array_map(
			static fn( $tag ) => preg_match( '/\balt\s*=\s*(["\'])(.*?)\1/is', $tag, $alt ) ? trim( html_entity_decode( $alt[2], ENT_QUOTES, 'UTF-8' ) ) : '',
			$tags[0]
		);
	}

	/**
	 * Whether an image is placed in a content without any alt attribute.
	 *
	 * @param string $content Content.
	 * @param int    $id      Attachment ID.
	 */
	private static function lacks_attribute( string $content, int $id ): bool {
		preg_match_all( '/<img\b[^>]*\bwp-image-' . $id . '(?![0-9])[^>]*>/i', $content, $tags );

		return (bool) array_filter( $tags[0], static fn( $tag ) => ! preg_match( '/\salt\s*=/i', $tag ) );
	}

	/**
	 * One use of an image.
	 *
	 * @param object      $row          Row of the posts table.
	 * @param string      $where        self::FEATURED or self::CONTENT.
	 * @param string|null $alt          Text of the block.
	 * @param bool        $no_attribute Whether the image has no alt attribute.
	 * @return array{post_id: int, title: string, post_type: string, status: string, where: string, alt: string|null, no_attribute: bool}
	 */
	private static function entry( object $row, string $where, ?string $alt, bool $no_attribute = false ): array {
		return array(
			'post_id'      => (int) $row->ID,
			'title'        => '' !== $row->post_title ? (string) $row->post_title : '#' . $row->ID,
			'post_type'    => (string) $row->post_type,
			'status'       => (string) $row->post_status,
			'where'        => $where,
			'alt'          => $alt,
			'no_attribute' => $no_attribute,
		);
	}
}

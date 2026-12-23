<?php
/**
 * Alternative texts of the images placed in the contents.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * An image whose block has an empty alternative text is shown with the text of the media library
 * (WordPress only copies it when the image is inserted). The saved content never changes.
 *
 * An image can be marked as decorative in the media library: its alternative text stays empty,
 * as screen readers expect, and it is not reported.
 */
final class Image_Alt {

	/**
	 * Alternative text of the media library (meta of WordPress).
	 */
	public const ALT_META = '_wp_attachment_image_alt';

	/**
	 * Marks a decorative image ("1").
	 */
	public const DECORATIVE_META = '_eo_seo_decorative';

	/**
	 * Most contents refreshed at once when a text changes; the others wait for the next scan.
	 */
	private const MAX_REFRESHED = 50;

	/**
	 * Images whose text changed during the request.
	 *
	 * @var array<int, true>
	 */
	private static array $changed = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_filter( 'wp_content_img_tag', array( self::class, 'complete' ), 10, 3 );
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'decorative_attributes' ), 10, 2 );

		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_meta_change' ), 10, 3 );
		}
	}

	/**
	 * Registers the "decorative" meta, edited from the media library through the REST API.
	 */
	public static function register_meta(): void {
		register_post_meta(
			'attachment',
			self::DECORATIVE_META,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'description'       => 'Decorative image: its alternative text stays empty on purpose.',
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => static fn( $allowed, $key, $post_id ) => current_user_can( 'edit_post', (int) $post_id ),
				'show_in_rest'      => true,
			)
		);
	}

	/**
	 * Whether an image is decorative.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function is_decorative( int $attachment_id ): bool {
		return (bool) get_post_meta( $attachment_id, self::DECORATIVE_META, true );
	}

	/**
	 * Marks an image as decorative, or not.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param bool $decorative    Whether it is decorative.
	 */
	public static function set_decorative( int $attachment_id, bool $decorative ): void {
		if ( $decorative ) {
			update_post_meta( $attachment_id, self::DECORATIVE_META, true );
		} else {
			delete_post_meta( $attachment_id, self::DECORATIVE_META );
		}
	}

	/**
	 * Text used when the one of the block is empty: the one of the media library.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string Empty when there is none, or when the image is decorative.
	 */
	public static function fallback( int $attachment_id ): string {
		if ( $attachment_id <= 0 || self::is_decorative( $attachment_id ) ) {
			return '';
		}

		return trim( (string) get_post_meta( $attachment_id, self::ALT_META, true ) );
	}

	/**
	 * Attachment ID of an image tag, from its "wp-image-{ID}" class (blocks and classic editor).
	 *
	 * @param string $tag Image tag.
	 * @return int 0 when the tag has no such class.
	 */
	public static function id_from_tag( string $tag ): int {
		return preg_match( '/\bwp-image-(\d+)\b/', $tag, $match ) ? (int) $match[1] : 0;
	}

	/**
	 * Fills in the empty alternative text of an image when the content is displayed.
	 * A text written in the block always wins; a missing attribute is left as it is.
	 *
	 * @param string $image         Image tag.
	 * @param string $context       Where it is displayed.
	 * @param int    $attachment_id Attachment ID, 0 when unknown.
	 */
	public static function complete( $image, $context = '', $attachment_id = 0 ): string {
		$image = (string) $image;
		if ( ! $attachment_id ) {
			return $image;
		}

		$tag = new \WP_HTML_Tag_Processor( $image );
		if ( ! $tag->next_tag( 'img' ) ) {
			return $image;
		}
		$alt = $tag->get_attribute( 'alt' );
		if ( ! is_string( $alt ) || '' !== trim( $alt ) ) {
			return $image;
		}

		$text = self::fallback( (int) $attachment_id );
		if ( '' === $text ) {
			return $image;
		}
		$tag->set_attribute( 'alt', $text );

		return $tag->get_updated_html();
	}

	/**
	 * A decorative image shown by a template (featured image…) keeps an empty text too.
	 *
	 * @param array<string, string> $attributes Attributes of the image.
	 * @param \WP_Post              $attachment Attachment.
	 * @return array<string, string>
	 */
	public static function decorative_attributes( $attributes, $attachment ) {
		if ( ! is_admin() && $attachment instanceof \WP_Post && ! empty( $attributes['alt'] )
			&& trim( wp_strip_all_tags( (string) get_post_meta( $attachment->ID, self::ALT_META, true ) ) ) === $attributes['alt']
			&& self::is_decorative( $attachment->ID ) ) {
			$attributes['alt'] = '';
		}

		return $attributes;
	}

	/**
	 * Condition of the images without alternative text (WP_Query), decorative ones left out.
	 *
	 * @return array<int|string, mixed>
	 */
	public static function missing_meta_query(): array {
		return array(
			'relation' => 'AND',
			array(
				'relation' => 'OR',
				array(
					'key'     => self::ALT_META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => self::ALT_META,
					'value' => '',
				),
			),
			array(
				'relation' => 'OR',
				array(
					'key'     => self::DECORATIVE_META,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::DECORATIVE_META,
					'value'   => '1',
					'compare' => '!=',
				),
			),
		);
	}

	/**
	 * The text of an image changed: the contents that show it are checked again at the end of the request.
	 *
	 * @param int|int[] $meta_id  Meta ID.
	 * @param int       $post_id  Attachment ID.
	 * @param string    $meta_key Meta key.
	 */
	public static function on_meta_change( $meta_id, $post_id, $meta_key ): void {
		if ( ! in_array( $meta_key, array( self::ALT_META, self::DECORATIVE_META ), true ) ) {
			return;
		}
		if ( ! self::$changed ) {
			add_action( 'shutdown', array( self::class, 'refresh_changed' ) );
		}
		self::$changed[ (int) $post_id ] = true;
	}

	/**
	 * Computes again the indicator of the published contents that show the changed images.
	 */
	public static function refresh_changed(): void {
		$ids           = array_keys( self::$changed );
		self::$changed = array();
		if ( ! $ids || Compat::has_conflict() ) {
			return;
		}

		$contents = array();
		foreach ( Media_Usage::find( $ids ) as $uses ) {
			foreach ( $uses as $use ) {
				if ( Media_Usage::CONTENT === $use['where'] && 'publish' === $use['status'] && isset( Settings::post_types()[ $use['post_type'] ] ) ) {
					$contents[ $use['post_id'] ] = true;
				}
			}
		}

		$contents = array_keys( $contents );
		foreach ( array_slice( $contents, 0, self::MAX_REFRESHED ) as $id ) {
			$post = get_post( $id );
			if ( $post ) {
				Status::refresh( $post );
			}
		}
		if ( count( $contents ) > self::MAX_REFRESHED ) {
			Site_Scan::schedule_after_change();
		}
	}
}

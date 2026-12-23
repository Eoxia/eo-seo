<?php
/**
 * Alternative texts in the list view of the media library.
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Image_Alt;
use EoSeo\Media_Usage;

defined( 'ABSPATH' ) || exit;

/**
 * Adds to the native media library (list view) a filter "with / without alternative text",
 * an "Alternative text" column edited in place (saved through the REST API of WordPress),
 * and the contents that show each image.
 */
final class Media_Alt {

	/**
	 * Query argument of the filter.
	 */
	const FILTER = 'eo_seo_alt';

	/**
	 * Value of the filter showing every file, still in the "Image ALT" view (the saved view is kept).
	 */
	const ALL = 'all';

	/**
	 * Uses shown under an image before "and N more".
	 */
	const MAX_USES = 5;

	/**
	 * Menu item of the media library and of EO SEO: list view, images without alternative text
	 * (the media library opens in grid view by default, which has no column nor filter).
	 */
	const MENU_SLUG = 'upload.php?mode=list&eo_seo_alt=missing';

	/**
	 * Uses of the images of the current page, keyed by attachment ID.
	 *
	 * @var array<int, array<int, array<string, mixed>>>|null
	 */
	private static ?array $usage = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'manage_media_columns', array( self::class, 'columns' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'cell' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filter_dropdown' ) );
		add_action( 'pre_get_posts', array( self::class, 'filter_query' ) );
		add_action( 'admin_notices', array( self::class, 'filter_notice' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_filter( 'submenu_file', array( self::class, 'current_submenu' ), 10, 2 );
		add_action( 'load-upload.php', array( self::class, 'keep_library_mode' ) );
		add_filter( 'attachment_fields_to_edit', array( self::class, 'edit_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( self::class, 'save_field' ), 10, 2 );
	}

	/**
	 * "Decorative image" checkbox in the details of an image (media window and edit screen).
	 *
	 * @param array<string, array<string, mixed>> $fields     Fields.
	 * @param \WP_Post                            $attachment Attachment.
	 * @return array<string, array<string, mixed>>
	 */
	public static function edit_field( $fields, $attachment ) {
		if ( ! wp_attachment_is_image( $attachment->ID ) ) {
			return $fields;
		}

		$name                        = 'attachments[' . $attachment->ID . '][eo_seo_decorative]';
		$fields['eo_seo_decorative'] = array(
			'label' => __( 'Decorative image', 'eo-seo' ),
			'input' => 'html',
			// The hidden field tells an unticked box from a form without this field.
			'html'  => sprintf(
				'<input type="hidden" name="%1$s" value="0" /><input type="checkbox" id="attachments-%2$d-eo_seo_decorative" name="%1$s" value="1" %3$s />',
				esc_attr( $name ),
				$attachment->ID,
				checked( Image_Alt::is_decorative( $attachment->ID ), true, false )
			),
			'helps' => __( 'It brings no information: its alternative text stays empty and EO SEO does not report it.', 'eo-seo' ),
		);

		return $fields;
	}

	/**
	 * Saves the checkbox (WordPress checked the nonce and the capability before this filter).
	 *
	 * @param array<string, mixed> $post       Attachment data.
	 * @param array<string, mixed> $attachment Submitted fields.
	 * @return array<string, mixed>
	 */
	public static function save_field( $post, $attachment ) {
		if ( isset( $attachment['eo_seo_decorative'] ) && current_user_can( 'edit_post', (int) $post['ID'] ) ) {
			Image_Alt::set_decorative( (int) $post['ID'], '1' === $attachment['eo_seo_decorative'] );
		}

		return $post;
	}

	/**
	 * Our links force the list view (mode=list), which WordPress saves as the user's choice:
	 * while the list is filtered by alternative text, the saved choice (grid by default) is kept,
	 * so that "Media library" still opens as before.
	 */
	public static function keep_library_mode(): void {
		if ( '' !== self::requested_filter() ) {
			add_filter( 'update_user_metadata', array( self::class, 'skip_mode_update' ), 10, 3 );
		}
	}

	/**
	 * Skips the saving of the media library view.
	 *
	 * @param bool|null $check    Short-circuit value.
	 * @param int       $user_id  User ID.
	 * @param string    $meta_key Meta key.
	 * @return bool|null
	 */
	public static function skip_mode_update( $check, $user_id, $meta_key ) {
		global $wpdb;

		return $wpdb->get_blog_prefix() . 'media_library_mode' === $meta_key ? true : $check;
	}

	/**
	 * "Image ALT" under Media.
	 */
	public static function menu(): void {
		add_media_page( __( 'Image ALT', 'eo-seo' ), __( 'Image ALT', 'eo-seo' ), 'upload_files', self::MENU_SLUG );
	}

	/**
	 * Highlights "Image ALT" while the list is filtered by alternative text.
	 *
	 * @param string|null $submenu_file Current submenu item.
	 * @param string      $parent_file  Current menu.
	 */
	public static function current_submenu( $submenu_file, string $parent_file ) {
		global $pagenow;

		return 'upload.php' === $pagenow && 'upload.php' === $parent_file && '' !== self::requested_filter() ? self::MENU_SLUG : $submenu_file;
	}

	/**
	 * Address of the list of the images without alternative text (menus, dashboard link).
	 */
	public static function missing_url(): string {
		return admin_url( self::MENU_SLUG );
	}

	/**
	 * Filter values and their labels.
	 *
	 * @return array<string, string>
	 */
	public static function filters(): array {
		return array(
			'missing' => __( 'Without alternative text', 'eo-seo' ),
			'filled'  => __( 'With alternative text', 'eo-seo' ),
		);
	}

	/**
	 * Column, placed after the file name.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$added = array();
		foreach ( $columns as $key => $label ) {
			$added[ $key ] = $label;
			if ( 'title' === $key ) {
				$added['eo_seo_alt'] = __( 'Alternative text', 'eo-seo' );
			}
		}

		return isset( $added['eo_seo_alt'] ) ? $added : $columns + array( 'eo_seo_alt' => __( 'Alternative text', 'eo-seo' ) );
	}

	/**
	 * Cell: field of the alternative text, and the contents that show the image.
	 *
	 * @param string $column        Column.
	 * @param int    $attachment_id Attachment ID.
	 */
	public static function cell( string $column, int $attachment_id ): void {
		if ( 'eo_seo_alt' !== $column ) {
			return;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not an image', 'eo-seo' ) . '</span>';
			return;
		}

		$alt      = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$editable = current_user_can( 'edit_post', $attachment_id );
		$uses     = self::usage( $attachment_id );
		$more     = max( 0, count( $uses ) - self::MAX_USES );
		$shown    = Image_Alt::fallback( $attachment_id );
		$uses     = array_map( static fn( $use ) => self::use_view( $use, $shown, Image_Alt::is_decorative( $attachment_id ) ), array_slice( $uses, 0, self::MAX_USES ) );
		$title    = get_the_title( $attachment_id );

		$decorative = Image_Alt::is_decorative( $attachment_id );

		include EO_SEO_DIR . 'admin/views/media-alt-cell.php';
	}

	/**
	 * Data of one use, for the view.
	 *
	 * @param array<string, mixed> $usage      One use (see Media_Usage::find()).
	 * @param string               $library    Text of the media library used when the one of the block is empty.
	 * @param bool                 $decorative Whether the image is decorative.
	 * @return array{title: string, link: string, note: string, warning: bool}
	 */
	private static function use_view( array $usage, string $library, bool $decorative ): array {
		$link = current_user_can( 'edit_post', $usage['post_id'] ) ? (string) get_edit_post_link( $usage['post_id'] ) : '';
		$type = get_post_type_object( $usage['post_type'] );

		if ( Media_Usage::FEATURED === $usage['where'] ) {
			$note    = __( 'featured image', 'eo-seo' );
			$warning = false;
		} elseif ( '' === $usage['alt'] && $decorative && ! $usage['no_attribute'] ) {
			$note    = __( 'no text, decorative image', 'eo-seo' );
			$warning = false;
		} elseif ( '' === $usage['alt'] && '' !== $library && ! $usage['no_attribute'] ) {
			$note    = __( 'text of the media library', 'eo-seo' );
			$warning = false;
		} elseif ( '' === $usage['alt'] ) {
			$note    = __( 'no text in the block', 'eo-seo' );
			$warning = true;
		} else {
			/* translators: %s: alternative text written in the block. */
			$note    = sprintf( __( 'block text: "%s"', 'eo-seo' ), wp_html_excerpt( (string) $usage['alt'], 60, '…' ) );
			$warning = false;
		}

		return array(
			'title'   => $type ? $usage['title'] . ' (' . $type->labels->singular_name . ')' : $usage['title'],
			'link'    => $link,
			'note'    => $note,
			'warning' => $warning,
		);
	}

	/**
	 * Uses of an image; the first call reads those of the whole page in two queries.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<int, array<string, mixed>>
	 */
	private static function usage( int $attachment_id ): array {
		global $wp_query;

		if ( null === self::$usage ) {
			$ids         = $wp_query instanceof \WP_Query ? wp_list_pluck( $wp_query->posts, 'ID' ) : array();
			self::$usage = Media_Usage::find( array_merge( $ids, array( $attachment_id ) ) );
		}
		if ( ! isset( self::$usage[ $attachment_id ] ) ) {
			self::$usage += Media_Usage::find( array( $attachment_id ) );
		}

		return self::$usage[ $attachment_id ];
	}

	/**
	 * Filter of the list view.
	 *
	 * @param string $post_type Listed post type.
	 */
	public static function filter_dropdown( string $post_type ): void {
		if ( 'attachment' !== $post_type ) {
			return;
		}

		$current = self::requested_filter();
		?>
		<label class="screen-reader-text" for="eo-seo-alt-filter"><?php esc_html_e( 'Filter by alternative text', 'eo-seo' ); ?></label>
		<select name="<?php echo esc_attr( self::FILTER ); ?>" id="eo-seo-alt-filter">
			<option value="<?php echo esc_attr( self::ALL ); ?>"><?php esc_html_e( 'All alternative texts', 'eo-seo' ); ?></option>
			<?php foreach ( self::filters() as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	/**
	 * Applies the filter (images only: other files have no alternative text).
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_query( \WP_Query $query ): void {
		global $pagenow;

		$filter = self::requested_filter();
		if ( ! isset( self::filters()[ $filter ] ) || ! is_admin() || 'upload.php' !== $pagenow || ! $query->is_main_query() ) {
			return;
		}

		$query->set( 'post_mime_type', 'image' );
		$query->set(
			'meta_query', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list filter.
			'missing' === $filter
				? Image_Alt::missing_meta_query()
				: array(
					array(
						'key'     => '_wp_attachment_image_alt',
						'value'   => '',
						'compare' => '!=',
					),
				)
		);
	}

	/**
	 * Says what the filter checks: the text of the media library, used when the one of the block is empty.
	 */
	public static function filter_notice(): void {
		global $pagenow;

		$filter = self::requested_filter();
		if ( 'upload.php' !== $pagenow || ! isset( self::filters()[ $filter ] ) ) {
			return;
		}

		wp_admin_notice(
			sprintf(
				/* translators: 1: filter label, 2: link to show every file. */
				esc_html__( 'Only the images %1$s in the media library are shown. An image placed in a content shows the text of its block, given under "Used in"; when it is empty, visitors get the text of the media library. %2$s', 'eo-seo' ),
				esc_html( mb_strtolower( self::filters()[ $filter ] ) ),
				'<a href="' . esc_url( add_query_arg( self::FILTER, self::ALL, remove_query_arg( 'paged' ) ) ) . '">' . esc_html__( 'Show all', 'eo-seo' ) . '</a>'
			),
			array( 'type' => 'info' )
		);
	}

	/**
	 * Style and script of the media library.
	 *
	 * @param string $hook Hook suffix of the screen.
	 */
	public static function assets( string $hook ): void {
		if ( 'upload.php' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'eo-seo-admin', EO_SEO_URL . 'assets/css/admin.css', array(), Admin::asset_version( 'assets/css/admin.css' ) );
		wp_enqueue_script( 'eo-seo-media-alt', EO_SEO_URL . 'assets/js/media-alt.js', array( 'wp-a11y', 'wp-api-fetch', 'wp-i18n' ), Admin::asset_version( 'assets/js/media-alt.js' ), true );
		wp_set_script_translations( 'eo-seo-media-alt', 'eo-seo', EO_SEO_DIR . 'languages' );
	}

	/**
	 * Filter requested in the address.
	 *
	 * @return string A key of filters(), self::ALL, or empty when none or unknown.
	 */
	private static function requested_filter(): string {
		$filter = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.

		return isset( self::filters()[ $filter ] ) || self::ALL === $filter ? $filter : '';
	}
}

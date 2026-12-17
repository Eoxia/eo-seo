<?php
/**
 * Alternative texts: uses of the images, filter of the media library, list of the AI.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Admin\Media_Alt;
use EoSeo\Media_Usage;

/**
 * Media_Usage, Media_Alt and the "media" type of eo-seo/list-issues.
 */
final class MediaAltTest extends TestCase {

	/**
	 * Creates an image attachment (no file needed).
	 *
	 * @param string|null $alt Alternative text, null for none.
	 */
	private function image( ?string $alt = null ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Photo',
			)
		);
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}

		return $id;
	}

	/**
	 * Featured images and images placed in a content are found, with the text of their block.
	 */
	public function test_usage(): void {
		$image = $this->image();
		$other = $this->image();

		$featured = $this->publish( array( 'post_title' => 'Featured' ) );
		update_post_meta( $featured->ID, '_thumbnail_id', $image ); // set_post_thumbnail() needs a real file.

		$with_alt = $this->publish(
			array(
				'post_title'   => 'With alt',
				'post_content' => '<!-- wp:image {"id":' . $image . '} --><figure class="wp-block-image"><img src="a.jpg" alt="A red bike" class="wp-image-' . $image . '"/></figure><!-- /wp:image -->',
			)
		);
		$without  = $this->publish(
			array(
				'post_title'   => 'Without alt',
				'post_content' => '<img src="a.jpg" alt="" class="alignleft wp-image-' . $image . ' size-full" />',
			)
		);
		// "wp-image-{other}0" must not be read as the image "other".
		$this->publish( array( 'post_content' => '<img src="b.jpg" class="wp-image-' . $other . '0" />' ) );
		wp_trash_post( $this->publish( array( 'post_content' => '<img class="wp-image-' . $image . '" />' ) )->ID );

		$usage = Media_Usage::find( array( $image, $other ) );

		$this->assertSame( array(), $usage[ $other ] );

		$by_post = array_column( $usage[ $image ], null, 'post_id' );
		$this->assertCount( 3, $by_post );
		$this->assertSame( Media_Usage::FEATURED, $by_post[ $featured->ID ]['where'] );
		$this->assertNull( $by_post[ $featured->ID ]['alt'] );
		$this->assertSame( Media_Usage::CONTENT, $by_post[ $with_alt->ID ]['where'] );
		$this->assertSame( 'A red bike', $by_post[ $with_alt->ID ]['alt'] );
		$this->assertSame( '', $by_post[ $without->ID ]['alt'] );
	}

	/**
	 * One empty text in the content is enough to flag it; no alt attribute counts as empty.
	 */
	public function test_block_alts(): void {
		$this->assertNull( Media_Usage::block_alts( '<img class="wp-image-12" alt="x">', 1 ) );
		$this->assertSame( array( 'x', '' ), Media_Usage::block_alts( '<img class="wp-image-12" alt="x"><img src="a" class="wp-image-12">', 12 ) );
		$this->assertSame( array( 'L\'été' ), Media_Usage::block_alts( '<img alt="L&#039;été" class="wp-image-7">', 7 ) );
	}

	/**
	 * The filter of the list view keeps the images with or without text.
	 */
	public function test_filter_query(): void {
		global $pagenow;

		$missing = $this->image();
		$empty   = $this->image( '' );
		$filled  = $this->image( 'A dog' );
		self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );

		set_current_screen( 'upload' );
		$pagenow = 'upload.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test of an admin screen.
		add_action( 'pre_get_posts', array( Media_Alt::class, 'filter_query' ) );

		$list = static function (): array {
			$query                   = new \WP_Query();
			$GLOBALS['wp_the_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Main query of the list.

			return wp_list_pluck(
				$query->query(
					array(
						'post_type'   => 'attachment',
						'post_status' => 'inherit',
					)
				),
				'ID'
			);
		};

		$_GET[ Media_Alt::FILTER ] = 'missing';
		$this->assertEqualsCanonicalizing( array( $missing, $empty ), $list() );

		$_GET[ Media_Alt::FILTER ] = 'filled';
		$this->assertSame( array( $filled ), $list() );

		unset( $_GET[ Media_Alt::FILTER ] );
		remove_action( 'pre_get_posts', array( Media_Alt::class, 'filter_query' ) );
		$pagenow = 'index.php'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored.
		set_current_screen( 'front' );
	}

	/**
	 * The AI gets each image without text with the contents that show it.
	 */
	public function test_list_issues_media(): void {
		wp_set_current_user( self::$admin_id );
		$image = $this->image();
		$this->image( 'Described' );
		$post = $this->publish( array( 'post_content' => '<img src="a.jpg" class="wp-image-' . $image . '" />' ) );

		$result = wp_get_ability( 'eo-seo/list-issues' )->execute( array( 'type' => 'media' ) );

		$this->assertSame( 1, $result['total'] );
		$this->assertSame( $image, $result['items'][0]['id'] );
		$this->assertSame( $post->ID, $result['items'][0]['used_in'][0]['post_id'] );
		$this->assertSame( 'content', $result['items'][0]['used_in'][0]['where'] );
		$this->assertSame( '', $result['items'][0]['used_in'][0]['block_alt'] );
	}
}

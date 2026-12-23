<?php
/**
 * View: alternative text of an image in the media library list, and the contents that show it.
 *
 * @package EoSeo
 *
 * @var int                                                                     $attachment_id Attachment ID.
 * @var string                                                                  $alt           Alternative text of the media library.
 * @var bool                                                                    $editable      Whether the user can change it.
 * @var bool                                                                    $decorative    Whether the image is decorative.
 * @var string                                                                  $title         Title of the image.
 * @var array<int, array{title: string, link: string, note: string, warning: bool}> $uses     Contents that show the image.
 * @var int                                                                     $more          Uses not shown.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="eo-seo-alt">
	<?php if ( $editable ) : ?>
		<label class="screen-reader-text" for="eo-seo-alt-<?php echo esc_attr( (string) $attachment_id ); ?>">
			<?php
			/* translators: %s: image title. */
			echo esc_html( sprintf( __( 'Alternative text of "%s"', 'eo-seo' ), $title ) );
			?>
		</label>
		<input type="text" class="eo-seo-alt__input" id="eo-seo-alt-<?php echo esc_attr( (string) $attachment_id ); ?>"
			value="<?php echo esc_attr( $alt ); ?>" data-eo-seo-alt="<?php echo esc_attr( (string) $attachment_id ); ?>"
			data-saved="<?php echo esc_attr( $alt ); ?>" placeholder="<?php esc_attr_e( 'Describe the image…', 'eo-seo' ); ?>" />
		<label class="eo-seo-alt__decorative">
			<input type="checkbox" data-eo-seo-decorative="<?php echo esc_attr( (string) $attachment_id ); ?>" <?php checked( $decorative ); ?> />
			<?php esc_html_e( 'Decorative image (no text)', 'eo-seo' ); ?>
		</label>
		<span class="eo-seo-alt__status" data-eo-seo-alt-status></span>
	<?php elseif ( $decorative ) : ?>
		<span class="eo-seo-alt__empty"><?php esc_html_e( 'Decorative image (no text)', 'eo-seo' ); ?></span>
	<?php elseif ( '' !== $alt ) : ?>
		<span><?php echo esc_html( $alt ); ?></span>
	<?php else : ?>
		<span class="eo-seo-alt__empty"><?php esc_html_e( 'No alternative text', 'eo-seo' ); ?></span>
	<?php endif; ?>

	<p class="eo-seo-alt__usage">
		<?php if ( ! $uses ) : ?>
			<?php esc_html_e( 'Used in no content.', 'eo-seo' ); ?>
		<?php else : ?>
			<span class="eo-seo-alt__usage-label"><?php esc_html_e( 'Used in:', 'eo-seo' ); ?></span>
			<?php foreach ( $uses as $eo_seo_use ) : ?>
				<span class="eo-seo-alt__use<?php echo $eo_seo_use['warning'] ? ' is-warning' : ''; ?>">
					<?php if ( '' !== $eo_seo_use['link'] ) : ?>
						<a href="<?php echo esc_url( $eo_seo_use['link'] ); ?>"><?php echo esc_html( $eo_seo_use['title'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $eo_seo_use['title'] ); ?>
					<?php endif; ?>
					<span class="eo-seo-alt__note">— <?php echo esc_html( $eo_seo_use['note'] ); ?></span>
				</span>
			<?php endforeach; ?>
			<?php if ( $more ) : ?>
				<span class="eo-seo-alt__use">
					<?php
					/* translators: %d: number of other contents. */
					echo esc_html( sprintf( _n( 'and %d other content', 'and %d other contents', $more, 'eo-seo' ), $more ) );
					?>
				</span>
			<?php endif; ?>
		<?php endif; ?>
	</p>
</div>

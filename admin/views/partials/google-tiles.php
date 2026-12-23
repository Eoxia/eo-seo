<?php
/**
 * View: figures of the dashboard card "Google opportunities", with the tooltip of each change.
 *
 * @package EoSeo
 *
 * @var array<int, array<string, string>> $eo_seo_tiles Figures (Dashboard_Page::format_tiles()).
 * @var string                            $eo_seo_group Prefix of the tooltip IDs.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="eo-seo-opps__tiles">
	<?php foreach ( $eo_seo_tiles as $eo_seo_index => $eo_seo_tile ) : ?>
		<div class="eo-seo-opps__tile">
			<span class="eo-seo-opps__label"><?php echo esc_html( $eo_seo_tile['label'] ); ?></span>
			<strong><?php echo esc_html( $eo_seo_tile['value'] ); ?></strong>
			<?php if ( '' !== $eo_seo_tile['delta'] ) : ?>
				<?php $eo_seo_tip_id = 'eo-seo-change-' . $eo_seo_group . '-' . $eo_seo_index; ?>
				<span class="eo-seo-tip eo-seo-change" tabindex="0" aria-describedby="<?php echo esc_attr( $eo_seo_tip_id ); ?>">
					<span class="eo-seo-opps__delta<?php echo $eo_seo_tile['trend'] ? ' eo-seo-opps__delta--' . esc_attr( $eo_seo_tile['trend'] ) : ''; ?>"><?php echo esc_html( $eo_seo_tile['delta'] ); ?></span>
					<span class="eo-seo-tip__content" role="tooltip" id="<?php echo esc_attr( $eo_seo_tip_id ); ?>">
						<span class="eo-seo-tip__title"><?php echo esc_html( $eo_seo_tile['label'] ); ?></span>
						<span class="eo-seo-tip__figure"><span><?php esc_html_e( 'Last 28 days', 'eo-seo' ); ?></span> <strong><?php echo esc_html( $eo_seo_tile['value'] ); ?></strong></span>
						<span class="eo-seo-tip__figure"><span><?php esc_html_e( '28 days before', 'eo-seo' ); ?></span> <strong><?php echo esc_html( $eo_seo_tile['previous'] ); ?></strong></span>
						<?php if ( '' !== $eo_seo_tile['hint'] ) : ?>
							<span class="eo-seo-tip__hint"><?php echo esc_html( $eo_seo_tile['hint'] ); ?></span>
						<?php endif; ?>
					</span>
				</span>
			<?php endif; ?>
		</div>
	<?php endforeach; ?>
</div>

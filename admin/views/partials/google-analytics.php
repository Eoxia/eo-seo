<?php
/**
 * View: dashboard card "Google opportunities", what the visitors do once on the site (Analytics).
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $google Data of the card (Dashboard_Page::google()).
 */

defined( 'ABSPATH' ) || exit;

if ( ! $google['analytics']['tiles'] && ! $google['analytics']['refresh'] ) {
	return;
}
?>
<div class="eo-seo-opps__analytics" data-eo-seo-analytics<?php echo $google['analytics']['refresh'] ? ' data-refresh' : ''; ?>>
	<?php if ( $google['analytics']['tiles'] ) : ?>
		<h3 class="eo-seo-subtitle"><?php esc_html_e( 'Once on the site (Google Analytics)', 'eo-seo' ); ?></h3>
		<div class="eo-seo-opps__tiles">
			<?php foreach ( $google['analytics']['tiles'] as $eo_seo_tile ) : ?>
				<div class="eo-seo-opps__tile">
					<span class="eo-seo-opps__label"><?php echo esc_html( $eo_seo_tile['label'] ); ?></span>
					<strong><?php echo esc_html( $eo_seo_tile['value'] ); ?></strong>
					<?php if ( '' !== $eo_seo_tile['delta'] ) : ?>
						<span class="eo-seo-opps__delta<?php echo $eo_seo_tile['trend'] ? ' eo-seo-opps__delta--' . esc_attr( $eo_seo_tile['trend'] ) : ''; ?>" title="<?php esc_attr_e( 'Compared with the 28 days before', 'eo-seo' ); ?>"><?php echo esc_html( $eo_seo_tile['delta'] ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="eo-seo-help">
			<?php
			printf(
				/* translators: 1: start date, 2: end date. */
				esc_html__( 'Visits from the search engines, from %1$s to %2$s. Engaged: the visitor stayed more than 10 seconds, saw a second page or made a key event.', 'eo-seo' ),
				esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['analytics']['start'] ) ) ),
				esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['analytics']['end'] ) ) )
			);
			?>
		</p>
	<?php endif; ?>
</div>

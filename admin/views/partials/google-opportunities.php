<?php
/**
 * View: dashboard card "Google opportunities".
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $google Connection, opportunities and lists (Dashboard_Page::google()).
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="eo-seo-card eo-seo-opps" data-eo-seo-opps>
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Google opportunities', 'eo-seo' ); ?></h2>
		<?php if ( $google['data'] ) : ?>
			<p>
				<?php
				printf(
					/* translators: 1: start date, 2: end date. */
					esc_html__( 'The pages to work first, from what Google showed from %1$s to %2$s. The gain is an estimate of the clicks a page could win over 28 days, from the usual click-through rate of its position.', 'eo-seo' ),
					esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['data']['start'] ) ) ),
					esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['data']['end'] ) ) )
				);
				?>
			</p>
		<?php endif; ?>
	</header>

	<?php if ( ! $google['connected'] ) : ?>
		<div class="eo-seo-opps__empty">
			<p><?php esc_html_e( 'Connect the site to Google Search Console: EO SEO will list here the pages that can win the most clicks, and why.', 'eo-seo' ); ?></p>
			<a class="eo-seo-button eo-seo-button--primary" href="<?php echo esc_url( $google['settings_url'] ); ?>"><?php esc_html_e( 'Connect Search Console', 'eo-seo' ); ?></a>
		</div>
		<?php include EO_SEO_DIR . 'admin/views/partials/google-analytics.php'; ?>
	<?php elseif ( ! $google['data'] ) : ?>
		<p class="eo-seo-help"><?php esc_html_e( 'The Search Console figures are being copied: come back in a few minutes.', 'eo-seo' ); ?></p>
		<?php include EO_SEO_DIR . 'admin/views/partials/google-analytics.php'; ?>
	<?php else : ?>
		<div class="eo-seo-opps__tiles">
			<?php foreach ( $google['tiles'] as $eo_seo_tile ) : ?>
				<div class="eo-seo-opps__tile">
					<span class="eo-seo-opps__label"><?php echo esc_html( $eo_seo_tile['label'] ); ?></span>
					<strong><?php echo esc_html( $eo_seo_tile['value'] ); ?></strong>
					<?php if ( '' !== $eo_seo_tile['delta'] ) : ?>
						<span class="eo-seo-opps__delta<?php echo $eo_seo_tile['trend'] ? ' eo-seo-opps__delta--' . esc_attr( $eo_seo_tile['trend'] ) : ''; ?>" title="<?php esc_attr_e( 'Compared with the 28 days before', 'eo-seo' ); ?>"><?php echo esc_html( $eo_seo_tile['delta'] ); ?></span>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>

		<?php include EO_SEO_DIR . 'admin/views/partials/google-analytics.php'; ?>

		<?php $eo_seo_counts = $google['data']['counts']; ?>
		<div class="eo-seo-opps__filters" role="group" aria-label="<?php esc_attr_e( 'Type of opportunity', 'eo-seo' ); ?>" data-eo-seo-opps-filters hidden>
			<button type="button" class="eo-seo-opps__filter" aria-pressed="true" data-type="all">
				<?php
				/* translators: %s: number of opportunities. */
				echo esc_html( sprintf( __( 'All (%s)', 'eo-seo' ), number_format_i18n( array_sum( $eo_seo_counts ) ) ) );
				?>
			</button>
			<?php foreach ( $google['types'] as $eo_seo_type => $eo_seo_type_label ) : ?>
				<?php if ( $eo_seo_counts[ $eo_seo_type ] ) : ?>
					<button type="button" class="eo-seo-opps__filter" aria-pressed="false" data-type="<?php echo esc_attr( $eo_seo_type ); ?>">
						<?php echo esc_html( $eo_seo_type_label . ' (' . number_format_i18n( $eo_seo_counts[ $eo_seo_type ] ) . ')' ); ?>
					</button>
				<?php endif; ?>
			<?php endforeach; ?>
		</div>

		<?php foreach ( $google['lists'] as $eo_seo_type => $eo_seo_list ) : ?>
			<?php
			if ( 'all' !== $eo_seo_type && ! $eo_seo_list ) {
				continue;
			}
			?>
			<div class="eo-seo-opps__panel" data-type="<?php echo esc_attr( $eo_seo_type ); ?>"<?php echo 'all' === $eo_seo_type ? '' : ' hidden'; ?>>
				<?php if ( ! $eo_seo_list ) : ?>
					<p class="eo-seo-help"><?php esc_html_e( 'Nothing urgent: no opportunity found in the figures of the period.', 'eo-seo' ); ?></p>
				<?php else : ?>
					<ol class="eo-seo-opps__list">
						<?php foreach ( $eo_seo_list as $eo_seo_item ) : ?>
							<li class="eo-seo-opps__item">
								<div class="eo-seo-opps__text">
									<span class="eo-seo-opps__type eo-seo-opps__type--<?php echo esc_attr( $eo_seo_item['type'] ); ?>"><?php echo esc_html( $google['types'][ $eo_seo_item['type'] ] ); ?></span>
									<strong><?php echo esc_html( '' !== $eo_seo_item['title'] ? $eo_seo_item['title'] : $eo_seo_item['url'] ); ?></strong>
									<span><?php echo esc_html( $eo_seo_item['message'] ); ?></span>
								</div>
								<span class="eo-seo-opps__gain">
									<?php if ( $eo_seo_item['gain'] ) : ?>
										<?php
										/* translators: %s: number of clicks. */
										echo esc_html( sprintf( _n( '≈ +%s click', '≈ +%s clicks', $eo_seo_item['gain'], 'eo-seo' ), number_format_i18n( $eo_seo_item['gain'] ) ) );
										?>
										<small><?php esc_html_e( 'over 28 days', 'eo-seo' ); ?></small>
									<?php else : ?>
										<small><?php esc_html_e( 'not estimated', 'eo-seo' ); ?></small>
									<?php endif; ?>
								</span>
								<span class="eo-seo-opps__actions">
									<?php if ( '' !== $eo_seo_item['edit'] ) : ?>
										<a class="eo-seo-button eo-seo-button--small" href="<?php echo esc_url( $eo_seo_item['edit'] ); ?>"><?php esc_html_e( 'Open', 'eo-seo' ); ?></a>
									<?php endif; ?>
									<a class="eo-seo-button eo-seo-button--small eo-seo-button--link" href="<?php echo esc_url( $eo_seo_item['url'] ); ?>" target="_blank" rel="noopener">
										<?php esc_html_e( 'View', 'eo-seo' ); ?>
										<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'eo-seo' ); ?></span>
									</a>
								</span>
							</li>
						<?php endforeach; ?>
					</ol>
					<?php
					$eo_seo_more = count( $eo_seo_list ) - 1;
					if ( $eo_seo_more > 0 ) :
						/* translators: %s: number of pages. */
						$eo_seo_more_label = sprintf( _n( 'Show %s other page', 'Show the %s other pages', $eo_seo_more, 'eo-seo' ), number_format_i18n( $eo_seo_more ) );
						?>
						<button type="button" class="eo-seo-button eo-seo-button--link eo-seo-opps__more" aria-expanded="false" data-eo-seo-opps-more data-more="<?php echo esc_attr( $eo_seo_more_label ); ?>" data-less="<?php esc_attr_e( 'Show less', 'eo-seo' ); ?>" hidden><?php echo esc_html( $eo_seo_more_label ); ?></button>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
</section>

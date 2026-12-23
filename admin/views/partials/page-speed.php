<?php
/**
 * View: dashboard card "Speed of the home page" (PageSpeed Insights through Site Kit).
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $speed State and measures (Dashboard_Page::speed()).
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_ready = 'ready' === $speed['status'];
?>
<section class="eo-seo-card eo-seo-speed" id="eo-seo-speed" data-eo-seo-speed<?php echo $speed['refresh'] ? ' data-refresh' : ''; ?>>
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Speed of the home page', 'eo-seo' ); ?></h2>
		<p><?php esc_html_e( 'Measured by Google PageSpeed Insights, through Site Kit.', 'eo-seo' ); ?></p>
	</header>

	<?php if ( 'absent' === $speed['status'] ) : ?>
		<p class="eo-seo-help"><?php esc_html_e( 'The Site Kit extension by Google is not active: EO SEO uses it to measure the speed. Everything else works without it.', 'eo-seo' ); ?></p>
	<?php elseif ( 'disconnected' === $speed['status'] ) : ?>
		<p class="eo-seo-help"><?php esc_html_e( 'Site Kit is active, but PageSpeed Insights is not connected in it yet (Site Kit › Settings).', 'eo-seo' ); ?></p>
	<?php elseif ( 'denied' === $speed['status'] ) : ?>
		<p class="eo-seo-help"><?php esc_html_e( 'Your account has no access to PageSpeed Insights: sign in with Google in Site Kit to measure the speed.', 'eo-seo' ); ?></p>
	<?php endif; ?>

	<?php if ( $speed['devices'] ) : ?>
		<div class="eo-seo-speed__devices">
			<?php foreach ( $speed['devices'] as $eo_seo_device ) : ?>
				<div class="eo-seo-speed__device">
					<h3 class="eo-seo-subtitle"><?php echo esc_html( $eo_seo_device['label'] ); ?></h3>
					<p class="eo-seo-speed__score">
						<span class="eo-seo-badge eo-seo-badge--<?php echo esc_attr( $eo_seo_device['level'] ); ?>" aria-hidden="true"></span>
						<strong><?php echo esc_html( $eo_seo_device['score'] . '/100' ); ?></strong>
						<span class="eo-seo-help">
							<?php
							/* translators: %s: date. */
							echo esc_html( sprintf( __( 'measured on %s', 'eo-seo' ), wp_date( get_option( 'date_format' ), $eo_seo_device['time'] ) ) );
							?>
						</span>
					</p>
					<?php
					$eo_seo_groups = array(
						'field' => $eo_seo_device['origin'] ? __( 'Real visitors over 28 days (whole site)', 'eo-seo' ) : __( 'Real visitors over 28 days', 'eo-seo' ),
						'lab'   => __( 'Simulated visit', 'eo-seo' ),
					);
					foreach ( $eo_seo_groups as $eo_seo_group => $eo_seo_group_label ) :
						?>
						<h4><?php echo esc_html( $eo_seo_group_label ); ?></h4>
						<?php if ( 'field' === $eo_seo_group && ! $eo_seo_device['field'] ) : ?>
							<p class="eo-seo-help"><?php esc_html_e( 'Google does not have enough visits to give these figures.', 'eo-seo' ); ?></p>
						<?php else : ?>
							<ul class="eo-seo-speed__metrics">
								<?php foreach ( $eo_seo_device[ $eo_seo_group ] as $eo_seo_metric ) : ?>
									<li>
										<span class="eo-seo-badge eo-seo-badge--<?php echo esc_attr( $eo_seo_metric['level'] ); ?>" aria-hidden="true"></span>
										<span><?php echo esc_html( $eo_seo_metric['label'] ); ?></span>
										<strong><?php echo esc_html( $eo_seo_metric['value'] ); ?></strong>
										<span class="screen-reader-text"><?php echo esc_html( $speed['levels'][ $eo_seo_metric['level'] ] ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>

	<p class="eo-seo-help" data-eo-seo-speed-status aria-live="polite"><?php echo esc_html( $speed['error'] ); ?></p>

	<?php if ( $eo_seo_ready || $speed['enabled'] ) : ?>
		<div class="eo-seo-google__actions">
			<?php if ( $eo_seo_ready && $speed['enabled'] ) : ?>
				<button type="button" class="eo-seo-button" data-eo-seo-speed-measure hidden><?php echo $speed['devices'] ? esc_html__( 'Measure again', 'eo-seo' ) : esc_html__( 'Measure now', 'eo-seo' ); ?></button>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="eo_seo_page_speed" />
				<input type="hidden" name="do" value="<?php echo $speed['enabled'] ? 'disable' : 'enable'; ?>" />
				<?php wp_nonce_field( 'eo_seo_page_speed' ); ?>
				<button type="submit" class="eo-seo-button<?php echo $speed['enabled'] ? ' eo-seo-button--danger' : ' eo-seo-button--primary'; ?>"><?php $speed['enabled'] ? esc_html_e( 'Stop measuring', 'eo-seo' ) : esc_html_e( 'Measure the speed', 'eo-seo' ); ?></button>
			</form>
		</div>
		<?php if ( ! $speed['enabled'] ) : ?>
			<p class="eo-seo-help"><?php esc_html_e( 'The address of the home page is sent to Google, which loads it on a mobile and on a computer. Measured again once a week, when you open this dashboard.', 'eo-seo' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
</section>

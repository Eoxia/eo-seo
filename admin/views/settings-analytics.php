<?php
/**
 * View: settings, "Webmaster tools" section, Google Analytics through Site Kit.
 * Shown when Site Kit is active, or when its figures are used.
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $analytics State (Settings_Page::analytics()).
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_ga    = $analytics['state'];
$eo_seo_ready = 'ready' === $analytics['status'];
?>
<section class="eo-seo-card eo-seo-google" id="eo-seo-analytics">
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Google Analytics, through Site Kit', 'eo-seo' ); ?></h2>
		<p><?php esc_html_e( 'Search Console tells how people find a page. Analytics tells what they do next: do they stay, how long, do they contact you? EO SEO shows both together, in the dashboard and in the editor.', 'eo-seo' ); ?></p>
	</header>

	<ul class="eo-seo-google__facts">
		<?php if ( 'absent' === $analytics['status'] ) : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--improve" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Site Kit is no longer active: the figures shown are the last ones copied.', 'eo-seo' ); ?></span>
			</li>
		<?php elseif ( 'disconnected' === $analytics['status'] ) : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--improve" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Site Kit is active, but Analytics is not connected in it yet.', 'eo-seo' ); ?></span>
			</li>
		<?php elseif ( 'denied' === $analytics['status'] ) : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--improve" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Analytics is connected in Site Kit, but your account has no access to it: sign in with Google in Site Kit.', 'eo-seo' ); ?></span>
			</li>
		<?php else : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Analytics is connected in Site Kit, and your account has access to it.', 'eo-seo' ); ?></span>
			</li>
		<?php endif; ?>
		<?php if ( $eo_seo_ga['enabled'] && '' !== $eo_seo_ga['error'] ) : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--problem" aria-hidden="true"></span>
				<span><?php echo esc_html( $eo_seo_ga['error'] ); ?></span>
			</li>
		<?php endif; ?>
		<?php if ( $eo_seo_ga['enabled'] && $eo_seo_ga['time'] ) : ?>
			<li>
				<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
				<span>
					<?php
					/* translators: %s: date and time. */
					echo esc_html( sprintf( __( 'Figures copied on %s.', 'eo-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $eo_seo_ga['time'] ) ) );
					?>
				</span>
			</li>
		<?php endif; ?>
	</ul>

	<div class="eo-seo-google__actions">
		<?php if ( $eo_seo_ready ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="eo_seo_analytics" />
				<input type="hidden" name="do" value="<?php echo $eo_seo_ga['enabled'] ? 'refresh' : 'enable'; ?>" />
				<?php wp_nonce_field( 'eo_seo_analytics' ); ?>
				<button type="submit" class="eo-seo-button<?php echo $eo_seo_ga['enabled'] ? '' : ' eo-seo-button--primary'; ?>"><?php $eo_seo_ga['enabled'] ? esc_html_e( 'Update the figures now', 'eo-seo' ) : esc_html_e( 'Use the Analytics figures', 'eo-seo' ); ?></button>
			</form>
		<?php elseif ( 'absent' !== $analytics['status'] ) : ?>
			<a class="eo-seo-button eo-seo-button--primary" href="<?php echo esc_url( $analytics['site_kit_url'] ); ?>"><?php esc_html_e( 'Open Site Kit', 'eo-seo' ); ?></a>
		<?php endif; ?>
		<?php if ( $eo_seo_ga['enabled'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="eo_seo_analytics" />
				<input type="hidden" name="do" value="disable" />
				<?php wp_nonce_field( 'eo_seo_analytics' ); ?>
				<button type="submit" class="eo-seo-button eo-seo-button--danger"><?php esc_html_e( 'Stop using them', 'eo-seo' ); ?></button>
			</form>
		<?php endif; ?>
	</div>
	<p class="eo-seo-help"><?php esc_html_e( 'EO SEO only reads: visits from the search engines, by landing page, without any data about the visitors. Site Kit answers only to a person who has access to Analytics: the copy is updated once a day, when one of them opens the EO SEO dashboard or a content.', 'eo-seo' ); ?></p>
</section>

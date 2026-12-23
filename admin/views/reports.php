<?php
/**
 * View: periodic reports.
 *
 * @package EoSeo
 *
 * @var array<int, array<string, mixed>> $reports      Reports, newest first.
 * @var array<string, mixed>|null        $report       Report shown.
 * @var array<int, array<string, mixed>> $sections     Its sections.
 * @var string                           $frequency    Label of the frequency.
 * @var bool                             $scheduled    Whether reports are written on their own.
 * @var string[]                         $recipients   Recipients.
 * @var string                           $settings_url Settings of the report.
 */

defined( 'ABSPATH' ) || exit;

use EoSeo\Admin\Admin;
use EoSeo\Admin\Ui;
use EoSeo\Periodic_Report;

$eo_seo_post = admin_url( 'admin-post.php' );
?>
<div class="wrap eo-seo-app">
	<?php Ui::header( 'eo-seo-report', __( 'SEO reports', 'eo-seo' ), __( 'The figures of Google and the actions made on the site, period after period.', 'eo-seo' ) ); ?>

	<div class="eo-seo-card eo-seo-scan">
		<div class="eo-seo-scan__text">
			<h2 class="eo-seo-card__title"><?php echo esc_html( $frequency ); ?></h2>
			<p class="eo-seo-help">
				<?php
				echo esc_html(
					$scheduled
						/* translators: %s: email addresses. */
						? sprintf( __( 'Written and sent to %s a few days after the end of each period, once Google has given its last figures.', 'eo-seo' ), implode( ', ', $recipients ) )
						: __( 'No report is written on its own: choose a frequency in the settings.', 'eo-seo' )
				);
				?>
				<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Settings of the report', 'eo-seo' ); ?></a>
			</p>
		</div>
		<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
			<input type="hidden" name="action" value="eo_seo_report" />
			<input type="hidden" name="do" value="generate" />
			<?php wp_nonce_field( 'eo_seo_report' ); ?>
			<button type="submit" class="eo-seo-button eo-seo-button--primary"><?php esc_html_e( 'Write a report now', 'eo-seo' ); ?></button>
		</form>
	</div>

	<?php if ( ! $report ) : ?>
		<div class="eo-seo-card"><p class="eo-seo-help"><?php esc_html_e( 'No report yet.', 'eo-seo' ); ?></p></div>
	<?php else : ?>
		<div class="eo-seo-settings">
			<nav class="eo-seo-sidenav" aria-label="<?php esc_attr_e( 'Reports', 'eo-seo' ); ?>">
				<?php foreach ( $reports as $eo_seo_report ) : ?>
					<a href="<?php echo esc_url( Admin::page_url( 'eo-seo-report', array( 'report' => $eo_seo_report['id'] ) ) ); ?>" class="eo-seo-sidenav__link<?php echo $eo_seo_report['id'] === $report['id'] ? ' is-current' : ''; ?>"<?php echo $eo_seo_report['id'] === $report['id'] ? ' aria-current="page"' : ''; ?>>
						<strong><?php echo esc_html( wp_date( get_option( 'date_format' ), $eo_seo_report['time'] ) ); ?></strong>
						<span><?php echo esc_html( Periodic_Report::title( $eo_seo_report ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>

			<div class="eo-seo-settings__main">
				<section class="eo-seo-card">
					<header class="eo-seo-card__head">
						<h2 class="eo-seo-card__title"><?php echo esc_html( Periodic_Report::title( $report ) ); ?></h2>
						<?php if ( $report['sent'] ) : ?>
							<p>
								<?php
								/* translators: %s: date and time. */
								echo esc_html( sprintf( __( 'Sent by email on %s.', 'eo-seo' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['sent'] ) ) );
								?>
							</p>
						<?php endif; ?>
					</header>
					<div class="eo-seo-google__actions">
						<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
							<input type="hidden" name="action" value="eo_seo_report" />
							<input type="hidden" name="do" value="send" />
							<input type="hidden" name="report" value="<?php echo esc_attr( $report['id'] ); ?>" />
							<?php wp_nonce_field( 'eo_seo_report' ); ?>
							<button type="submit" class="eo-seo-button">
								<?php
								/* translators: %s: email addresses. */
								echo esc_html( sprintf( __( 'Send to %s', 'eo-seo' ), implode( ', ', $recipients ) ) );
								?>
							</button>
						</form>
						<details class="eo-seo-confirm">
							<summary class="eo-seo-button eo-seo-button--small"><?php esc_html_e( 'Delete this report', 'eo-seo' ); ?></summary>
							<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" class="eo-seo-confirm__box">
								<input type="hidden" name="action" value="eo_seo_report" />
								<input type="hidden" name="do" value="delete" />
								<input type="hidden" name="report" value="<?php echo esc_attr( $report['id'] ); ?>" />
								<?php wp_nonce_field( 'eo_seo_report' ); ?>
								<button type="submit" class="eo-seo-button eo-seo-button--small eo-seo-button--danger-solid"><?php esc_html_e( 'Confirm the deletion', 'eo-seo' ); ?></button>
							</form>
						</details>
					</div>
				</section>

				<?php foreach ( $sections as $eo_seo_section ) : ?>
					<section class="eo-seo-card">
						<header class="eo-seo-card__head">
							<h2 class="eo-seo-card__title"><?php echo esc_html( $eo_seo_section['title'] ); ?></h2>
							<?php if ( '' !== $eo_seo_section['text'] ) : ?>
								<p><?php echo esc_html( $eo_seo_section['text'] ); ?></p>
							<?php endif; ?>
						</header>
						<?php if ( $eo_seo_section['figures'] ) : ?>
							<div class="eo-seo-opps__tiles">
								<?php foreach ( $eo_seo_section['figures'] as $eo_seo_figure ) : ?>
									<div class="eo-seo-opps__tile">
										<span class="eo-seo-opps__label"><?php echo esc_html( $eo_seo_figure['label'] ); ?></span>
										<strong><?php echo esc_html( $eo_seo_figure['value'] ); ?></strong>
										<?php if ( '' !== $eo_seo_figure['change'] ) : ?>
											<span class="eo-seo-opps__delta"><?php echo esc_html( $eo_seo_figure['change'] ); ?></span>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<?php if ( $eo_seo_section['rows'] ) : ?>
							<div class="eo-seo-report__table">
								<table class="eo-seo-table">
									<thead>
										<tr>
											<?php foreach ( $eo_seo_section['head'] as $eo_seo_label ) : ?>
												<th scope="col"><?php echo esc_html( $eo_seo_label ); ?></th>
											<?php endforeach; ?>
										</tr>
									</thead>
									<tbody>
										<?php foreach ( $eo_seo_section['rows'] as $eo_seo_row ) : ?>
											<tr>
												<?php foreach ( $eo_seo_row as $eo_seo_value ) : ?>
													<td><?php echo esc_html( $eo_seo_value ); ?></td>
												<?php endforeach; ?>
											</tr>
										<?php endforeach; ?>
									</tbody>
								</table>
							</div>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</div>

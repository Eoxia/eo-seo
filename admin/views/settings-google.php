<?php
/**
 * View: settings, "Webmaster tools" section, connection to Google Search Console.
 * Outside the settings form: each action has its own form (admin-post.php).
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $google State of the connection (Settings_Page::google()).
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_post = admin_url( 'admin-post.php' );
?>
<section class="eo-seo-card eo-seo-google" id="eo-seo-google">
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Google Search Console', 'eo-seo' ); ?></h2>
		<p><?php esc_html_e( 'Connect the site to your Google account: EO SEO verifies the site, adds it to Search Console, sends the sitemap, then reads what Google really shows (searches, clicks, positions).', 'eo-seo' ); ?></p>
	</header>

	<?php if ( '' !== $google['lost'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $google['lost'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( $google['connected'] ) : ?>
		<?php /* Step 3: connected. */ ?>
		<ul class="eo-seo-google__facts">
			<li>
				<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
				<span>
				<?php
				printf(
					/* translators: %s: email of the Google account. */
					esc_html__( 'Connected with the Google account %s.', 'eo-seo' ),
					'<strong>' . esc_html( '' !== $google['email'] ? $google['email'] : __( '(unknown)', 'eo-seo' ) ) . '</strong>'
				);
				?>
				</span>
			</li>
			<?php if ( '' !== $google['property'] ) : ?>
				<li>
					<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
					<span>
					<?php
					printf(
						/* translators: %s: Search Console property. */
						esc_html__( 'Search Console property: %s', 'eo-seo' ),
						'<strong>' . esc_html( $google['property'] ) . '</strong>'
					);
					?>
					</span>
				</li>
				<li>
					<span class="eo-seo-badge eo-seo-badge--<?php echo $google['sitemap_sent'] ? 'good' : 'unknown'; ?>" aria-hidden="true"></span>
					<span>
					<?php if ( $google['sitemap_sent'] ) : ?>
						<?php
						printf(
							/* translators: %s: date. */
							esc_html__( 'Sitemap sent to Google on %s.', 'eo-seo' ),
							esc_html( wp_date( get_option( 'date_format' ), $google['sitemap_sent'] ) )
						);
						?>
					<?php elseif ( '' !== $google['obstacle'] ) : ?>
						<?php echo esc_html( $google['obstacle'] ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Sitemap not sent to Google yet.', 'eo-seo' ); ?>
					<?php endif; ?>
					</span>
				</li>
				<?php if ( is_wp_error( $google['sitemap'] ) ) : ?>
					<li>
						<span class="eo-seo-badge eo-seo-badge--unknown" aria-hidden="true"></span>
						<span><?php echo esc_html( $google['sitemap']->get_error_message() ); ?></span>
					</li>
				<?php elseif ( is_array( $google['sitemap'] ) ) : ?>
					<?php $eo_seo_map = $google['sitemap']; ?>
					<li>
						<span class="eo-seo-badge eo-seo-badge--<?php echo $eo_seo_map['errors'] || ! $eo_seo_map['known'] ? 'problem' : ( $eo_seo_map['warnings'] ? 'improve' : ( $eo_seo_map['read'] ? 'good' : 'unknown' ) ); ?>" aria-hidden="true"></span>
						<span>
							<?php
							if ( ! $eo_seo_map['known'] ) {
								esc_html_e( 'Google no longer has this sitemap: send it again.', 'eo-seo' );
							} elseif ( ! $eo_seo_map['read'] ) {
								esc_html_e( 'Google has not read the sitemap yet.', 'eo-seo' );
							} else {
								echo esc_html(
									sprintf(
										/* translators: 1: date, 2: number of errors, 3: number of warnings. */
										__( 'Last read by Google on %1$s. Errors: %2$s, warnings: %3$s.', 'eo-seo' ),
										wp_date( get_option( 'date_format' ), $eo_seo_map['read'] ),
										number_format_i18n( $eo_seo_map['errors'] ),
										number_format_i18n( $eo_seo_map['warnings'] )
									)
								);
							}
							?>
						</span>
					</li>
				<?php endif; ?>
			<?php else : ?>
				<li>
					<span class="eo-seo-badge eo-seo-badge--improve" aria-hidden="true"></span>
					<span>
					<?php
					printf(
						/* translators: %s: address of the site. */
						esc_html__( 'This Google account has no Search Console property for %s yet.', 'eo-seo' ),
						'<strong>' . esc_html( $google['site_url'] ) . '</strong>'
					);
					?>
					</span>
				</li>
			<?php endif; ?>
		</ul>

		<?php if ( '' !== $google['property'] ) : ?>
			<?php if ( is_wp_error( $google['summary'] ) ) : ?>
				<p class="eo-seo-help"><?php echo esc_html( $google['summary']->get_error_message() ); ?></p>
			<?php elseif ( is_array( $google['summary'] ) ) : ?>
				<h3 class="eo-seo-subtitle">
					<?php
					printf(
						/* translators: 1: start date, 2: end date. */
						esc_html__( 'Google search, from %1$s to %2$s', 'eo-seo' ),
						esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['summary']['start'] ) ) ),
						esc_html( wp_date( get_option( 'date_format' ), strtotime( $google['summary']['end'] ) ) )
					);
					?>
				</h3>
				<div class="eo-seo-grid eo-seo-grid--stats">
					<div class="eo-seo-stat">
						<span class="eo-seo-stat__label"><?php esc_html_e( 'Clicks', 'eo-seo' ); ?></span>
						<span class="eo-seo-stat__value"><?php echo esc_html( number_format_i18n( $google['summary']['clicks'] ) ); ?></span>
					</div>
					<div class="eo-seo-stat">
						<span class="eo-seo-stat__label"><?php esc_html_e( 'Impressions', 'eo-seo' ); ?></span>
						<span class="eo-seo-stat__value"><?php echo esc_html( number_format_i18n( $google['summary']['impressions'] ) ); ?></span>
					</div>
					<div class="eo-seo-stat">
						<span class="eo-seo-stat__label"><?php esc_html_e( 'Click-through rate', 'eo-seo' ); ?></span>
						<span class="eo-seo-stat__value"><?php echo esc_html( number_format_i18n( $google['summary']['ctr'] * 100, 1 ) . ' %' ); ?></span>
					</div>
					<div class="eo-seo-stat">
						<span class="eo-seo-stat__label"><?php esc_html_e( 'Average position', 'eo-seo' ); ?></span>
						<span class="eo-seo-stat__value"><?php echo esc_html( $google['summary']['position'] ? number_format_i18n( $google['summary']['position'], 1 ) : '–' ); ?></span>
					</div>
				</div>
			<?php endif; ?>

			<?php $eo_seo_sync = $google['sync']; ?>
			<p class="eo-seo-google__sync">
				<?php if ( '' !== $eo_seo_sync['error'] ) : ?>
					<span class="eo-seo-badge eo-seo-badge--problem" aria-hidden="true"></span>
					<span>
						<?php
						/* translators: %s: error message. */
						echo esc_html( sprintf( __( 'The last copy of the figures failed: %s', 'eo-seo' ), $eo_seo_sync['error'] ) );
						?>
					</span>
				<?php elseif ( $eo_seo_sync['time'] ) : ?>
					<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
					<span>
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: date and time, 2: number of rows (pages per day), 3: number of searches, 4: number of days kept. */
								__( 'Figures copied on %1$s: %2$s rows of pages per day and %3$s searches, kept %4$s days (Settings › Tools).', 'eo-seo' ),
								wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $eo_seo_sync['time'] ),
								number_format_i18n( $eo_seo_sync['pages'] ),
								number_format_i18n( $eo_seo_sync['queries'] ),
								number_format_i18n( $google['retention'] )
							)
						);
						?>
					</span>
				<?php else : ?>
					<span class="eo-seo-badge eo-seo-badge--unknown" aria-hidden="true"></span>
					<span><?php esc_html_e( 'The figures of each page are not copied yet: the first copy runs in the background in a few minutes, then every day.', 'eo-seo' ); ?></span>
				<?php endif; ?>
			</p>
		<?php endif; ?>

		<div class="eo-seo-google__actions">
			<?php if ( '' !== $google['property'] ) : ?>
				<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
					<input type="hidden" name="action" value="eo_seo_google_sync" />
					<?php wp_nonce_field( 'eo_seo_google_sync' ); ?>
					<button type="submit" class="eo-seo-button"><?php esc_html_e( 'Update the figures now', 'eo-seo' ); ?></button>
				</form>
				<?php if ( '' === $google['obstacle'] ) : ?>
					<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
						<input type="hidden" name="action" value="eo_seo_google_sitemap" />
						<?php wp_nonce_field( 'eo_seo_google_sitemap' ); ?>
						<button type="submit" class="eo-seo-button"><?php $google['sitemap_sent'] ? esc_html_e( 'Send the sitemap to Google again', 'eo-seo' ) : esc_html_e( 'Send the sitemap to Google', 'eo-seo' ); ?></button>
					</form>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( '' === $google['property'] ) : ?>
				<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
					<input type="hidden" name="action" value="eo_seo_google_add_site" />
					<?php wp_nonce_field( 'eo_seo_google_add_site' ); ?>
					<button type="submit" class="eo-seo-button eo-seo-button--primary"><?php esc_html_e( 'Add this site to Search Console', 'eo-seo' ); ?></button>
				</form>
				<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
					<input type="hidden" name="action" value="eo_seo_google_detect" />
					<?php wp_nonce_field( 'eo_seo_google_detect' ); ?>
					<button type="submit" class="eo-seo-button"><?php esc_html_e( 'Look again', 'eo-seo' ); ?></button>
				</form>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
				<input type="hidden" name="action" value="eo_seo_google_disconnect" />
				<?php wp_nonce_field( 'eo_seo_google_disconnect' ); ?>
				<button type="submit" class="eo-seo-button eo-seo-button--danger"><?php esc_html_e( 'Disconnect', 'eo-seo' ); ?></button>
			</form>
		</div>
		<?php if ( '' === $google['property'] ) : ?>
			<p class="eo-seo-help"><?php esc_html_e( 'EO SEO asks Google for a verification code, adds it to the home page (field "Google" below), then asks Google to check it. The site must be online: a local site cannot be verified.', 'eo-seo' ); ?></p>
		<?php endif; ?>

	<?php elseif ( $google['has_client'] ) : ?>
		<?php /* Step 2: client saved, not connected. */ ?>
		<ul class="eo-seo-google__facts">
			<li>
				<span class="eo-seo-badge eo-seo-badge--good" aria-hidden="true"></span>
				<span>
				<?php
				printf(
					/* translators: %s: Google Cloud client ID. */
					esc_html__( 'Google Cloud client: %s', 'eo-seo' ),
					'<code>' . esc_html( $google['client_id'] ) . '</code>'
				);
				?>
				</span>
			</li>
		</ul>
		<div class="eo-seo-google__actions">
			<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
				<input type="hidden" name="action" value="eo_seo_google_connect" />
				<?php wp_nonce_field( 'eo_seo_google_connect' ); ?>
				<button type="submit" class="eo-seo-button eo-seo-button--primary"><?php esc_html_e( 'Connect with Google', 'eo-seo' ); ?></button>
			</form>
			<?php if ( ! $google['uses_constants'] ) : ?>
				<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>">
					<input type="hidden" name="action" value="eo_seo_google_client" />
					<input type="hidden" name="forget" value="1" />
					<?php wp_nonce_field( 'eo_seo_google_client' ); ?>
					<button type="submit" class="eo-seo-button eo-seo-button--link"><?php esc_html_e( 'Change the Google Cloud client', 'eo-seo' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<p class="eo-seo-help"><?php esc_html_e( 'Use the Google account that manages (or will manage) the Search Console of this site. As long as Google has not reviewed your Google Cloud app, it shows the warning "Google hasn\'t verified this app": click "Advanced", then "Go to…".', 'eo-seo' ); ?></p>
		<?php include EO_SEO_DIR . 'admin/views/partials/google-redirect.php'; ?>

	<?php else : ?>
		<?php /* Step 1: Google Cloud client. */ ?>
		<details class="eo-seo-google__guide" open>
			<summary><?php esc_html_e( 'Create the Google Cloud client (about 15 minutes, once for all your sites)', 'eo-seo' ); ?></summary>
			<ol>
				<li>
					<?php
					printf(
						/* translators: %s: link to the Google Cloud console. */
						esc_html__( 'Open the %s with the Google account that manages Search Console, and create a project (for example "EO SEO"). The same project can serve all your sites.', 'eo-seo' ),
						'<a href="https://console.cloud.google.com/projectcreate" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Cloud console', 'eo-seo' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eo-seo' ) . '</span></a>'
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: 1: link to the Search Console API, 2: link to the Site Verification API. */
						esc_html__( 'Enable two APIs in this project: %1$s and %2$s.', 'eo-seo' ),
						'<a href="https://console.cloud.google.com/apis/library/searchconsole.googleapis.com" target="_blank" rel="noopener noreferrer">Google Search Console API<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eo-seo' ) . '</span></a>',
						'<a href="https://console.cloud.google.com/apis/library/siteverification.googleapis.com" target="_blank" rel="noopener noreferrer">Site Verification API<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eo-seo' ) . '</span></a>'
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s: link to Google Auth Platform. */
						esc_html__( 'In %s, choose the "External" audience. In "Branding", fill in the app name, the support email, the address of your home page and of your privacy policy, and add to "Authorized domains" the domain of these pages and the one of this site. Then, in "Audience", click "Publish app" (in production): left in testing, the access stops after 7 days.', 'eo-seo' ),
						'<a href="https://console.cloud.google.com/auth/overview" target="_blank" rel="noopener noreferrer">Google Auth Platform<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eo-seo' ) . '</span></a>'
					);
					?>
				</li>
				<li>
					<?php
					printf(
						/* translators: %s: link to the clients of Google Auth Platform. */
						esc_html__( 'In %s, create a client of type "Web application" and add the address below to its "Authorized redirect URIs".', 'eo-seo' ),
						'<a href="https://console.cloud.google.com/auth/clients" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Clients', 'eo-seo' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'eo-seo' ) . '</span></a>'
					);
					?>
				</li>
				<li><?php esc_html_e( 'Copy the client ID and the client secret given by Google into the fields below.', 'eo-seo' ); ?></li>
			</ol>
			<?php include EO_SEO_DIR . 'admin/views/partials/google-redirect.php'; ?>
			<p class="eo-seo-help"><?php esc_html_e( 'Already done for another site? Keep the same project and the same client: add the redirect URI of this site to the client, add its domain to "Authorized domains" (Branding), then paste the same client ID and secret below.', 'eo-seo' ); ?></p>
		</details>

		<form method="post" action="<?php echo esc_url( $eo_seo_post ); ?>" class="eo-seo-google__client">
			<input type="hidden" name="action" value="eo_seo_google_client" />
			<?php wp_nonce_field( 'eo_seo_google_client' ); ?>
			<div class="eo-seo-form-row">
				<label class="eo-seo-input-label" for="eo-seo-google-id"><?php esc_html_e( 'Client ID', 'eo-seo' ); ?></label>
				<input type="text" id="eo-seo-google-id" class="eo-seo-input eo-seo-input--code" name="client_id" value="<?php echo esc_attr( $google['client_id'] ); ?>" placeholder="123456789-abc.apps.googleusercontent.com" autocomplete="off" spellcheck="false" required />
			</div>
			<div class="eo-seo-form-row">
				<label class="eo-seo-input-label" for="eo-seo-google-secret"><?php esc_html_e( 'Client secret', 'eo-seo' ); ?></label>
				<input type="password" id="eo-seo-google-secret" class="eo-seo-input eo-seo-input--code" name="client_secret" value="" autocomplete="new-password" spellcheck="false" />
				<p class="eo-seo-help"><?php esc_html_e( 'Stored encrypted. You can also set it in wp-config.php with the constants EO_SEO_GOOGLE_CLIENT_ID and EO_SEO_GOOGLE_CLIENT_SECRET.', 'eo-seo' ); ?></p>
			</div>
			<button type="submit" class="eo-seo-button eo-seo-button--primary"><?php esc_html_e( 'Save the client', 'eo-seo' ); ?></button>
		</form>
	<?php endif; ?>
</section>

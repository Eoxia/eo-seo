<?php
/**
 * View: settings, "Periodic report" section.
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $settings Settings.
 * @var string               $option   Option name.
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_report = $settings['report'];
$eo_seo_name   = $option . '[report]';
?>
<section class="eo-seo-card">
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Periodic report', 'eo-seo' ); ?></h2>
		<p>
			<?php esc_html_e( 'A summary written a few days after the end of each period, sent by email and kept on the site (the last 24).', 'eo-seo' ); ?>
			<a href="<?php echo esc_url( EoSeo\Admin\Admin::page_url( 'eo-seo-report' ) ); ?>"><?php esc_html_e( 'See the reports', 'eo-seo' ); ?></a>
		</p>
	</header>
	<div class="eo-seo-form-row">
		<label class="eo-seo-input-label" for="eo-seo-report-frequency"><?php esc_html_e( 'Frequency', 'eo-seo' ); ?></label>
		<select id="eo-seo-report-frequency" class="eo-seo-input" name="<?php echo esc_attr( $eo_seo_name ); ?>[frequency]">
			<?php foreach ( EoSeo\Admin\Report_Page::frequencies() as $eo_seo_key => $eo_seo_label ) : ?>
				<option value="<?php echo esc_attr( $eo_seo_key ); ?>" <?php selected( $eo_seo_report['frequency'], $eo_seo_key ); ?>><?php echo esc_html( $eo_seo_label ); ?></option>
			<?php endforeach; ?>
		</select>
	</div>
	<div class="eo-seo-form-row">
		<label class="eo-seo-input-label" for="eo-seo-report-recipients"><?php esc_html_e( 'Recipients', 'eo-seo' ); ?></label>
		<input type="text" id="eo-seo-report-recipients" class="eo-seo-input" name="<?php echo esc_attr( $eo_seo_name ); ?>[recipients]" value="<?php echo esc_attr( $eo_seo_report['recipients'] ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" autocomplete="off" />
		<p class="eo-seo-help"><?php esc_html_e( 'Email addresses, separated by commas. Empty: the administration address of the site.', 'eo-seo' ); ?></p>
	</div>
</section>

<section class="eo-seo-card">
	<header class="eo-seo-card__head">
		<h2 class="eo-seo-card__title"><?php esc_html_e( 'Content of the report', 'eo-seo' ); ?></h2>
		<p><?php esc_html_e( 'The state of the contents and of the 404 errors is always there.', 'eo-seo' ); ?></p>
	</header>
	<?php
	EoSeo\Admin\Ui::toggle( $eo_seo_name . '[search]', (bool) $eo_seo_report['search'], __( 'Search Console figures', 'eo-seo' ), __( 'Clicks, impressions and position against the period before, best pages and searches.', 'eo-seo' ) );
	EoSeo\Admin\Ui::toggle( $eo_seo_name . '[analytics]', (bool) $eo_seo_report['analytics'], __( 'Analytics figures', 'eo-seo' ), __( 'Visits from the search engines, from the last copy: it is updated when a person who has access to Analytics opens EO SEO.', 'eo-seo' ) );
	EoSeo\Admin\Ui::toggle( $eo_seo_name . '[actions]', (bool) $eo_seo_report['actions'], __( 'Actions on the site', 'eo-seo' ), __( 'SEO fields changed, proposals of the AI applied, redirections created, 404 errors handled, with their author.', 'eo-seo' ) );
	?>
</section>

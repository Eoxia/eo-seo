<?php
/**
 * View: periodic report, HTML of the email (styles inline: mail readers ignore the others).
 *
 * @package EoSeo
 *
 * @var string                           $title    Title.
 * @var string                           $site     Site name.
 * @var array<int, array<string, mixed>> $sections Sections (Periodic_Report::sections()).
 * @var string                           $url      Address of the report in the administration.
 */

defined( 'ABSPATH' ) || exit;

$eo_seo_cell = 'padding:6px 8px;border-bottom:1px solid #e2e4e7;text-align:left;vertical-align:top;';
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="utf-8" />
	<title><?php echo esc_html( $title ); ?></title>
</head>
<body style="margin:0;padding:24px;background:#f6f7f7;color:#1e1e1e;font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;">
	<div style="max-width:720px;margin:0 auto;padding:24px;background:#ffffff;border:1px solid #e2e4e7;">
		<p style="margin:0;color:#646970;"><?php echo esc_html( $site ); ?></p>
		<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;"><?php echo esc_html( $title ); ?></h1>

		<?php foreach ( $sections as $eo_seo_section ) : ?>
			<h2 style="margin:28px 0 4px;font-size:17px;"><?php echo esc_html( $eo_seo_section['title'] ); ?></h2>
			<?php if ( '' !== $eo_seo_section['text'] ) : ?>
				<p style="margin:0 0 8px;color:#646970;"><?php echo esc_html( $eo_seo_section['text'] ); ?></p>
			<?php endif; ?>
			<?php if ( $eo_seo_section['figures'] ) : ?>
				<table role="presentation" style="width:100%;border-collapse:collapse;">
					<?php foreach ( $eo_seo_section['figures'] as $eo_seo_figure ) : ?>
						<tr>
							<td style="<?php echo esc_attr( $eo_seo_cell ); ?>"><?php echo esc_html( $eo_seo_figure['label'] ); ?></td>
							<td style="<?php echo esc_attr( $eo_seo_cell ); ?>"><strong><?php echo esc_html( $eo_seo_figure['value'] ); ?></strong></td>
							<td style="<?php echo esc_attr( $eo_seo_cell ); ?>"><?php echo esc_html( $eo_seo_figure['change'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
			<?php if ( $eo_seo_section['rows'] ) : ?>
				<table style="width:100%;border-collapse:collapse;">
					<tr>
						<?php foreach ( $eo_seo_section['head'] as $eo_seo_label ) : ?>
							<th scope="col" style="<?php echo esc_attr( $eo_seo_cell ); ?>"><?php echo esc_html( $eo_seo_label ); ?></th>
						<?php endforeach; ?>
					</tr>
					<?php foreach ( $eo_seo_section['rows'] as $eo_seo_row ) : ?>
						<tr>
							<?php foreach ( $eo_seo_row as $eo_seo_value ) : ?>
								<td style="<?php echo esc_attr( $eo_seo_cell ); ?>word-break:break-word;"><?php echo esc_html( $eo_seo_value ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endif; ?>
		<?php endforeach; ?>

		<p style="margin:28px 0 0;"><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'See the report in the administration of the site', 'eo-seo' ); ?></a></p>
		<p style="margin:8px 0 0;color:#646970;font-size:12px;"><?php esc_html_e( 'Sent by EO SEO. The frequency, the content and the recipients are set in EO SEO › Settings › Periodic report.', 'eo-seo' ); ?></p>
	</div>
</body>
</html>

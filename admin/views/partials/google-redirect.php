<?php
/**
 * View: redirect address to add to the Google Cloud client, with a copy button.
 *
 * @package EoSeo
 *
 * @var array<string, mixed> $google State of the connection.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="eo-seo-form-row eo-seo-google__redirect">
	<label class="eo-seo-input-label" for="eo-seo-google-redirect"><?php esc_html_e( 'Authorized redirect URI of this site', 'eo-seo' ); ?></label>
	<div class="eo-seo-inline">
		<input type="text" id="eo-seo-google-redirect" class="eo-seo-input eo-seo-input--code" value="<?php echo esc_attr( $google['redirect_uri'] ); ?>" readonly />
		<button type="button" class="eo-seo-button" data-eo-seo-copy="eo-seo-google-redirect" hidden><?php esc_html_e( 'Copy', 'eo-seo' ); ?></button>
	</div>
</div>

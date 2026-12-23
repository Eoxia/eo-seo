<?php
/**
 * Screen "Reports".
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Periodic_Report;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the periodic reports, shows one, writes a new one, sends or deletes them.
 */
final class Report_Page {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_eo_seo_report', array( self::class, 'handle' ) );
	}

	/**
	 * Labels of the frequencies.
	 *
	 * @return array<string, string>
	 */
	public static function frequencies(): array {
		return array(
			'off'       => __( 'No automatic report', 'eo-seo' ),
			'weekly'    => __( 'Every week', 'eo-seo' ),
			'monthly'   => __( 'Every month', 'eo-seo' ),
			'quarterly' => __( 'Every quarter', 'eo-seo' ),
		);
	}

	/**
	 * Renders the screen.
	 */
	public static function render(): void {
		$id           = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Navigation.
		$reports      = Periodic_Report::all();
		$report       = Periodic_Report::get( $id ) ?? $reports[0] ?? null;
		$sections     = $report ? Periodic_Report::sections( $report ) : array();
		$setting      = Periodic_Report::settings()['frequency'];
		$frequency    = self::frequencies()[ $setting ];
		$scheduled    = 'off' !== $setting;
		$recipients   = Periodic_Report::recipients();
		$settings_url = Admin::page_url( 'eo-seo-settings', array( 'tab' => 'report' ) );

		include EO_SEO_DIR . 'admin/views/reports.php';
	}

	/**
	 * Writes, sends or deletes a report.
	 */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'eo-seo' ), 403 );
		}
		check_admin_referer( 'eo_seo_report' );

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$id = isset( $_POST['report'] ) ? sanitize_key( wp_unslash( $_POST['report'] ) ) : '';

		if ( 'generate' === $do ) {
			$id = Periodic_Report::generate_now()['id'];
			Actions::notice( 'success', esc_html__( 'Report written. It was not sent by email.', 'eo-seo' ) );
		} elseif ( 'delete' === $do ) {
			Periodic_Report::delete( $id );
			$id = '';
			Actions::notice( 'success', esc_html__( 'Report deleted.', 'eo-seo' ) );
		} elseif ( 'send' === $do ) {
			$report = Periodic_Report::get( $id );
			if ( $report && Periodic_Report::send( $report ) ) {
				/* translators: %s: email addresses. */
				Actions::notice( 'success', esc_html( sprintf( __( 'Report sent to %s.', 'eo-seo' ), implode( ', ', Periodic_Report::recipients() ) ) ) );
			} else {
				Actions::notice( 'error', esc_html__( 'The email could not be sent: check that the site can send emails.', 'eo-seo' ) );
			}
		}

		wp_safe_redirect( Admin::page_url( 'eo-seo-report', '' !== $id ? array( 'report' => $id ) : array() ) );
		exit;
	}
}

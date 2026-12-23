<?php
/**
 * Form handlers of the Google connection (Settings › Webmaster tools).
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Google\Alert;
use EoSeo\Google\Analytics;
use EoSeo\Google\Connection;
use EoSeo\Google\Page_Speed;
use EoSeo\Google\Search_Console;
use EoSeo\Google\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Saves the Google Cloud client, connects and disconnects the site, adds it to Search Console.
 * Only administrators (manage_options); every form has its nonce, the Google answer its state.
 */
final class Google_Actions {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_post_eo_seo_google_client', array( self::class, 'client' ) );
		add_action( 'admin_post_eo_seo_google_connect', array( self::class, 'connect' ) );
		add_action( 'admin_post_' . Connection::CALLBACK_ACTION, array( self::class, 'callback' ) );
		add_action( 'admin_post_eo_seo_google_disconnect', array( self::class, 'disconnect' ) );
		add_action( 'admin_post_eo_seo_google_add_site', array( self::class, 'add_site' ) );
		add_action( 'admin_post_eo_seo_google_detect', array( self::class, 'detect' ) );
		add_action( 'admin_post_eo_seo_google_sync', array( self::class, 'sync' ) );
		add_action( 'admin_post_eo_seo_google_sitemap', array( self::class, 'sitemap' ) );
		add_action( 'admin_notices', array( self::class, 'lost_notice' ) );
		add_action( 'admin_post_eo_seo_analytics', array( self::class, 'analytics' ) );
		add_action( 'admin_post_eo_seo_page_speed', array( self::class, 'page_speed' ) );
	}

	/**
	 * Copies the Search Console figures now.
	 */
	public static function sync(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_sync' );

		$synced = Stats::sync();
		if ( is_wp_error( $synced ) ) {
			Actions::notice( 'error', $synced->get_error_message() );
		} else {
			Actions::notice( 'success', __( 'Search Console figures updated.', 'eo-seo' ) );
		}

		self::back();
	}

	/**
	 * Sends the sitemap to Google again (from the settings or the site review).
	 */
	public static function sitemap(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_sitemap' );

		$property = Connection::data()['property'];
		$sent     = Connection::is_connected() && '' !== $property
			? Search_Console::send_sitemap( $property )
			: new \WP_Error( 'eo_seo_google_not_connected', __( 'The site is not connected to Search Console.', 'eo-seo' ) );

		if ( is_wp_error( $sent ) ) {
			Actions::notice( 'error', esc_html( $sent->get_error_message() ) );
		} else {
			Actions::notice( 'success', esc_html__( 'Sitemap sent to Google, which reads it again when it chooses to (from a few minutes to a few days).', 'eo-seo' ) );
		}

		$referer = wp_get_referer();
		wp_safe_redirect( $referer && ! str_contains( $referer, 'eo-seo-settings' ) ? $referer : self::screen_url() );
		exit;
	}

	/**
	 * Access to Search Console lost: said on the WordPress dashboard and on the EO SEO screens.
	 */
	public static function lost_notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || ! current_user_can( 'manage_options' ) || ! ( 'dashboard' === $screen->id || Admin::is_own_screen( $screen->id ) ) ) {
			return;
		}
		// The section of the settings where the site is connected again already says it.
		if ( str_ends_with( $screen->id, '_page_eo-seo-settings' ) && isset( $_GET['tab'] ) && 'webmaster' === $_GET['tab'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation.
			return;
		}

		$message = Alert::message();
		if ( '' === $message ) {
			return;
		}

		wp_admin_notice(
			'<strong>EO SEO</strong> — ' . esc_html( $message ) . ' <a class="button button-small" href="' . esc_url( self::screen_url() ) . '">' . esc_html__( 'Connect again', 'eo-seo' ) . '</a>',
			array(
				'type'        => 'error',
				'dismissible' => true,
			)
		);
	}

	/**
	 * Uses, updates or stops using the Analytics figures of Site Kit.
	 */
	public static function analytics(): void {
		self::check();
		check_admin_referer( 'eo_seo_analytics' );

		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'disable' === $do ) {
			Analytics::disable();
			Actions::notice( 'success', __( 'The Analytics figures are no longer used, and their copy is deleted.', 'eo-seo' ) );
		} else {
			$copied = 'enable' === $do ? Analytics::enable() : Analytics::refresh();
			if ( is_wp_error( $copied ) ) {
				Actions::notice( 'error', $copied->get_error_message() );
			} else {
				Actions::notice( 'success', __( 'Analytics figures updated.', 'eo-seo' ) );
			}
		}

		wp_safe_redirect( Admin::page_url( 'eo-seo-settings', array( 'tab' => 'webmaster' ) ) . '#eo-seo-analytics' );
		exit;
	}

	/**
	 * Measures the speed of the home page, or stops (the open dashboard runs the measures).
	 */
	public static function page_speed(): void {
		self::check();
		check_admin_referer( 'eo_seo_page_speed' );

		if ( isset( $_POST['do'] ) && 'disable' === $_POST['do'] ) {
			Page_Speed::disable();
			Actions::notice( 'success', __( 'The speed is no longer measured, and the measures are deleted.', 'eo-seo' ) );
		} else {
			Page_Speed::enable();
		}

		wp_safe_redirect( Admin::page_url( 'eo-seo' ) . '#eo-seo-speed' );
		exit;
	}

	/**
	 * Address of the Google section of the settings.
	 */
	public static function screen_url(): string {
		return Admin::page_url( 'eo-seo-settings', array( 'tab' => 'webmaster' ) ) . '#eo-seo-google';
	}

	/**
	 * Saves (or forgets) the Google Cloud client.
	 */
	public static function client(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_client' );

		if ( isset( $_POST['forget'] ) ) {
			Connection::forget_client();
			Actions::notice( 'success', __( 'Google Cloud client removed. The site is no longer connected to Google.', 'eo-seo' ) );
			self::back();
		}

		$id     = isset( $_POST['client_id'] ) ? sanitize_text_field( wp_unslash( $_POST['client_id'] ) ) : '';
		$secret = isset( $_POST['client_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['client_secret'] ) ) : '';
		$saved  = Connection::save_client( $id, $secret );

		if ( is_wp_error( $saved ) ) {
			Actions::notice( 'error', $saved->get_error_message() );
		} else {
			Actions::notice( 'success', __( 'Google Cloud client saved. You can now connect the site to Google.', 'eo-seo' ) );
		}

		self::back();
	}

	/**
	 * Sends the administrator to the Google consent screen.
	 */
	public static function connect(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_connect' );

		if ( ! Connection::has_client() ) {
			Actions::notice( 'error', __( 'Save the Google Cloud client first.', 'eo-seo' ) );
			self::back();
		}

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google consent screen (fixed host).
		wp_redirect( Connection::auth_url() );
		exit;
	}

	/**
	 * Answer of Google, then search of the property of the site.
	 */
	public static function callback(): void {
		self::check();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Checked with the single-use OAuth state.
		$error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable

		if ( '' !== $error || '' === $code ) {
			Actions::notice( 'warning', __( 'The connection to Google was cancelled.', 'eo-seo' ) );
			self::back();
		}

		$connected = Connection::handle_callback( $code, $state );
		if ( is_wp_error( $connected ) ) {
			Actions::notice( 'error', $connected->get_error_message() );
			self::back();
		}

		self::notice_detect( Search_Console::detect() );
		self::back();
	}

	/**
	 * Looks for the property of the site again (added in Search Console by hand meanwhile).
	 */
	public static function detect(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_detect' );

		self::notice_detect( Search_Console::detect() );
		self::back();
	}

	/**
	 * Adds and verifies the site in Search Console.
	 */
	public static function add_site(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_add_site' );

		$added = Search_Console::add_site();
		if ( is_wp_error( $added ) ) {
			Actions::notice( 'error', $added->get_error_message() );
		} else {
			Actions::notice( 'success', __( 'The site is verified and added to Search Console. Its sitemap was sent to Google. The first figures appear after a few days.', 'eo-seo' ) );
		}

		self::back();
	}

	/**
	 * Disconnects the site from Google.
	 */
	public static function disconnect(): void {
		self::check();
		check_admin_referer( 'eo_seo_google_disconnect' );

		Connection::disconnect();
		Actions::notice( 'success', __( 'The site is disconnected from Google and its access was removed from the Google account.', 'eo-seo' ) );
		self::back();
	}

	/**
	 * Message after the search of the property.
	 *
	 * @param string|\WP_Error $property Property found, empty when none.
	 */
	private static function notice_detect( $property ): void {
		if ( is_wp_error( $property ) ) {
			Actions::notice( 'error', $property->get_error_message() );
		} elseif ( '' === $property ) {
			Actions::notice( 'warning', __( 'Connected to Google. This site is not in the Search Console of this account yet: add it below.', 'eo-seo' ) );
		} else {
			/* translators: %s: Search Console property (address or sc-domain:…). */
			Actions::notice( 'success', sprintf( __( 'Connected to Google. Search Console property: %s.', 'eo-seo' ), $property ) );
		}
	}

	/**
	 * Stops unless the user is an administrator.
	 */
	private static function check(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'eo-seo' ), 403 );
		}
	}

	/**
	 * Back to the Google section.
	 */
	private static function back(): void {
		wp_safe_redirect( self::screen_url() );
		exit;
	}
}

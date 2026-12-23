<?php
/**
 * Alert when the site loses its access to Search Console.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use EoSeo\Admin\Google_Actions;
use EoSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Two losses need a person: Google refuses the access of the site (removed in the Google account,
 * client deleted), or the account no longer has access to the property. A site never connected,
 * disconnected on purpose, or a passing failure of Google or of the network raises no alert.
 *
 * The state lives in the data of the connection, so it ends with the next connection.
 */
final class Alert {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'eo_seo_google_access_lost', array( self::class, 'send' ) );
	}

	/**
	 * Whether an access is lost.
	 */
	public static function is_active(): bool {
		return '' !== self::message();
	}

	/**
	 * What was lost, for a person.
	 *
	 * @return string Empty when nothing is lost.
	 */
	public static function message(): string {
		$data = Connection::data();

		if ( '' !== $data['error'] ) {
			/* translators: %s: reason given by Google. */
			return sprintf( __( 'The connection to Google Search Console was lost: %s', 'eo-seo' ), $data['error'] );
		}
		if ( $data['property_lost'] && Connection::is_connected() ) {
			/* translators: 1: email of the Google account, 2: Search Console property. */
			return sprintf( __( 'The Google account %1$s no longer has access to the Search Console property %2$s: give it back its access in Search Console, or connect another account.', 'eo-seo' ), '' !== $data['email'] ? $data['email'] : __( '(unknown)', 'eo-seo' ), $data['property'] );
		}

		return '';
	}

	/**
	 * After Google refused a request about the property (403): lost for good, or another reason
	 * (quota, API turned off)? The list of the properties of the account tells.
	 *
	 * @param string $property Property.
	 */
	public static function check_property( string $property ): void {
		$sites = Search_Console::sites();
		if ( is_wp_error( $sites ) || in_array( $property, Search_Console::readable( $sites ), true ) ) {
			return;
		}

		if ( ! Connection::data()['property_lost'] ) {
			Connection::save( array( 'property_lost' => time() ) );
		}
		self::send();
	}

	/**
	 * Emails the alert, once per loss (unless turned off in the settings).
	 */
	public static function send(): void {
		$message = self::message();
		if ( '' === $message || Connection::data()['alert_sent'] || ! Settings::get( 'google_alert' ) ) {
			return;
		}

		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$sent = wp_mail(
			(string) get_option( 'admin_email' ),
			/* translators: %s: site name. */
			sprintf( __( '[%s] Google Search Console: access lost', 'eo-seo' ), $site ),
			implode(
				"\n\n",
				array(
					$message,
					__( 'The figures of the site are no longer updated until it is connected again:', 'eo-seo' ) . "\n" . Google_Actions::screen_url(),
					/* translators: %s: address of the site. */
					sprintf( __( 'Sent once by EO SEO, on %s. This alert can be turned off in EO SEO › Settings › Webmaster tools.', 'eo-seo' ), home_url( '/' ) ),
				)
			)
		);

		if ( $sent ) {
			Connection::save( array( 'alert_sent' => time() ) );
		}
	}
}

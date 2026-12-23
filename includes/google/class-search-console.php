<?php
/**
 * Google Search Console, through the connection of the site.
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use EoSeo\Compat;
use EoSeo\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the Search Console property of the site, adds and verifies the site when it is
 * missing, sends the sitemap, and reads the performance figures.
 */
final class Search_Console {

	/**
	 * Cache of the figures of the last 28 days.
	 */
	public const SUMMARY_TRANSIENT = 'eo_seo_gsc_summary';

	/**
	 * Cache of the state of the sitemap at Google.
	 */
	public const SITEMAP_TRANSIENT = 'eo_seo_gsc_sitemap';

	private const API          = 'https://www.googleapis.com/webmasters/v3/';
	private const VERIFICATION = 'https://www.googleapis.com/siteVerification/v1/';

	/**
	 * Permissions that give access to the figures.
	 */
	private const READ_LEVELS = array( 'siteOwner', 'siteFullUser', 'siteRestrictedUser' );

	/**
	 * Address of the site as a URL-prefix property.
	 */
	public static function site_url(): string {
		return trailingslashit( home_url() );
	}

	/**
	 * Properties of the Google account.
	 *
	 * @return array<int, array{siteUrl: string, permissionLevel: string}>|WP_Error
	 */
	public static function sites() {
		$answer = Connection::request( 'GET', self::API . 'sites' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		return array_values( array_filter( (array) ( $answer['siteEntry'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Addresses of the properties whose figures the account can read.
	 *
	 * @param array<int, array{siteUrl: string, permissionLevel: string}> $sites Properties of the account.
	 * @return string[]
	 */
	public static function readable( array $sites ): array {
		return array_column( array_filter( $sites, static fn( $site ) => in_array( $site['permissionLevel'] ?? '', self::READ_LEVELS, true ) ), 'siteUrl' );
	}

	/**
	 * Property of the account that covers the site: a domain property first, then the
	 * longest URL prefix of the home address.
	 *
	 * @param array<int, array{siteUrl: string, permissionLevel: string}> $sites Properties of the account.
	 * @param string                                                      $home  Home address (with a trailing slash).
	 * @return string Property, empty when none covers the site.
	 */
	public static function match_property( array $sites, string $home ): string {
		$host   = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		$domain = preg_replace( '/^www\./', '', $host );
		$best   = '';
		$score  = 0;

		foreach ( $sites as $site ) {
			$url = (string) ( $site['siteUrl'] ?? '' );
			if ( ! in_array( $site['permissionLevel'] ?? '', self::READ_LEVELS, true ) ) {
				continue;
			}

			if ( str_starts_with( $url, 'sc-domain:' ) ) {
				$name = strtolower( substr( $url, 10 ) );
				// The domain property covers its sub-domains (www, shop…).
				$covers = $name === $host || $name === $domain || str_ends_with( $host, '.' . $name );
				$value  = $covers ? 10000 + strlen( $name ) : 0;
			} else {
				$value = str_starts_with( strtolower( $home ), strtolower( trailingslashit( $url ) ) ) ? strlen( $url ) : 0;
			}

			if ( $value > $score ) {
				$best  = $url;
				$score = $value;
			}
		}

		return $best;
	}

	/**
	 * After the connection: finds the property of the site and sends the sitemap.
	 *
	 * @return string|WP_Error Property found, empty when the site is not in Search Console yet.
	 */
	public static function detect() {
		$sites = self::sites();
		if ( is_wp_error( $sites ) ) {
			return $sites;
		}

		$property = self::match_property( $sites, self::site_url() );
		Connection::save(
			array(
				'property'      => $property,
				'property_lost' => 0,
				'alert_sent'    => 0,
			)
		);
		delete_transient( self::SUMMARY_TRANSIENT );

		if ( '' !== $property ) {
			self::submit_sitemap( $property );
			Stats::schedule();
		}

		return $property;
	}

	/**
	 * Adds the site to Search Console: gets a verification code, prints it on the home page
	 * (setting "Google" of the webmaster tools), asks Google to check it, adds the property
	 * and sends the sitemap.
	 *
	 * @return string|WP_Error Property added.
	 */
	public static function add_site() {
		$site = array(
			'type'       => 'SITE',
			'identifier' => self::site_url(),
		);

		$token = Connection::request(
			'POST',
			self::VERIFICATION . 'token',
			array(
				'site'               => $site,
				'verificationMethod' => 'META',
			)
		);
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		if ( ! preg_match( '/content=["\']([^"\']+)["\']/i', (string) ( $token['token'] ?? '' ), $match ) ) {
			return new WP_Error( 'eo_seo_google_token', __( 'Google did not give a verification code.', 'eo-seo' ) );
		}

		// Same value as a code pasted by hand in the "Google" field.
		$settings                           = Settings::all();
		$settings['verification']['google'] = $match[1];
		update_option( Settings::OPTION, $settings );

		if ( Compat::has_conflict() ) {
			return new WP_Error(
				'eo_seo_google_conflict',
				/* translators: %s: verification code. */
				sprintf( __( 'Another SEO plugin prints the head of the pages, so EO SEO cannot add the verification code. Paste this Google code in its settings, then click "Add this site" again: %s', 'eo-seo' ), $match[1] )
			);
		}

		$verified = Connection::request( 'POST', self::VERIFICATION . 'webResource?verificationMethod=META', array( 'site' => $site ) );
		if ( is_wp_error( $verified ) ) {
			return new WP_Error(
				'eo_seo_google_verify',
				__( 'Google could not find the verification code on the home page. The site must be online and reachable by Google (not a local site), and a page cache may still serve the old home page: empty it and try again.', 'eo-seo' ) . ' (' . $verified->get_error_message() . ')'
			);
		}

		$added = Connection::request( 'PUT', self::API . 'sites/' . rawurlencode( self::site_url() ) );
		if ( is_wp_error( $added ) ) {
			return $added;
		}

		Connection::save(
			array(
				'property'      => self::site_url(),
				'property_lost' => 0,
				'alert_sent'    => 0,
			)
		);
		delete_transient( self::SUMMARY_TRANSIENT );
		self::submit_sitemap( self::site_url() );
		Stats::schedule();

		return self::site_url();
	}

	/**
	 * Sends the sitemap of WordPress to Search Console, when EO SEO serves it.
	 *
	 * @param string $property Property.
	 * @return bool Whether it was sent.
	 */
	public static function submit_sitemap( string $property ): bool {
		return true === self::send_sitemap( $property );
	}

	/**
	 * Why the sitemap cannot be sent from here.
	 *
	 * @return string Empty when it can.
	 */
	public static function sitemap_obstacle(): string {
		if ( Compat::has_conflict() ) {
			/* translators: %s: plugin names. */
			return sprintf( __( 'The sitemap is served by %s: send it from this plugin or from Search Console.', 'eo-seo' ), implode( ', ', Compat::active_plugins() ) );
		}
		if ( ! wp_sitemaps_get_server()->sitemaps_enabled() ) {
			return __( 'The sitemap of WordPress is turned off: see the site review.', 'eo-seo' );
		}

		return '';
	}

	/**
	 * Sends the sitemap of WordPress to Search Console: Google reads it again when it wants to.
	 *
	 * @param string $property Property.
	 * @return true|WP_Error
	 */
	public static function send_sitemap( string $property ) {
		$obstacle = self::sitemap_obstacle();
		if ( '' !== $obstacle ) {
			return new WP_Error( 'eo_seo_sitemap', $obstacle );
		}

		$sitemap = (string) get_sitemap_url( 'index' );
		$answer  = Connection::request( 'PUT', self::sitemap_endpoint( $property, $sitemap ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		delete_transient( self::SITEMAP_TRANSIENT );

		Connection::save(
			array(
				'sitemap'      => $sitemap,
				'sitemap_sent' => time(),
			)
		);

		return true;
	}

	/**
	 * Address of a sitemap in the API.
	 *
	 * @param string $property Property.
	 * @param string $sitemap  Address of the sitemap.
	 */
	private static function sitemap_endpoint( string $property, string $sitemap ): string {
		return self::API . 'sites/' . rawurlencode( $property ) . '/sitemaps/' . rawurlencode( $sitemap );
	}

	/**
	 * What Google says of the sitemap: last reading, errors, warnings. Cached 12 hours.
	 *
	 * @param bool $cached_only Never ask Google: null when nothing is cached.
	 * @return array{known: bool, read: int, pending: bool, errors: int, warnings: int}|WP_Error|null
	 */
	public static function sitemap_status( bool $cached_only = false ) {
		$data = Connection::data();
		if ( '' === $data['property'] || '' === $data['sitemap'] ) {
			return null;
		}
		$cached = get_transient( self::SITEMAP_TRANSIENT );
		if ( is_array( $cached ) || $cached_only ) {
			return is_array( $cached ) ? $cached : null;
		}

		$answer = Connection::request( 'GET', self::sitemap_endpoint( $data['property'], $data['sitemap'] ) );
		if ( is_wp_error( $answer ) ) {
			$error = $answer->get_error_data();
			if ( 404 !== (int) ( is_array( $error ) ? $error['status'] ?? 0 : 0 ) ) {
				return $answer;
			}
			$answer = null; // Removed in Search Console.
		}

		$status = array(
			'known'    => null !== $answer,
			'read'     => (int) strtotime( (string) ( $answer['lastDownloaded'] ?? '' ) ),
			'pending'  => ! empty( $answer['isPending'] ),
			'errors'   => (int) ( $answer['errors'] ?? 0 ),
			'warnings' => (int) ( $answer['warnings'] ?? 0 ),
		);
		set_transient( self::SITEMAP_TRANSIENT, $status, 12 * HOUR_IN_SECONDS );

		return $status;
	}

	/**
	 * Search analytics request (web search).
	 *
	 * @param string               $property Property.
	 * @param array<string, mixed> $body     Request: startDate, endDate, dimensions, rowLimit, startRow.
	 * @return array<int, array{keys?: string[], clicks: float, impressions: float, ctr: float, position: float}>|WP_Error Rows.
	 */
	public static function analytics( string $property, array $body ) {
		$answer = Connection::request(
			'POST',
			self::API . 'sites/' . rawurlencode( $property ) . '/searchAnalytics/query',
			$body + array( 'type' => 'web' )
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		return array_values( array_filter( (array) ( $answer['rows'] ?? array() ), 'is_array' ) );
	}

	/**
	 * Clicks, impressions, CTR and average position of the site over the last 28 days of data
	 * (Search Console figures are about 3 days late). Cached 12 hours.
	 *
	 * @return array{clicks: int, impressions: int, ctr: float, position: float, start: string, end: string}|WP_Error
	 */
	public static function summary() {
		$cached = get_transient( self::SUMMARY_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$property = Connection::data()['property'];
		if ( '' === $property ) {
			return new WP_Error( 'eo_seo_google_property', __( 'The site is not in Search Console yet.', 'eo-seo' ) );
		}

		$end    = gmdate( 'Y-m-d', strtotime( '-3 days' ) );
		$start  = gmdate( 'Y-m-d', strtotime( '-30 days' ) );
		$answer = self::analytics(
			$property,
			array(
				'startDate' => $start,
				'endDate'   => $end,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}

		$row     = (array) ( $answer[0] ?? array() );
		$summary = array(
			'clicks'      => (int) ( $row['clicks'] ?? 0 ),
			'impressions' => (int) ( $row['impressions'] ?? 0 ),
			'ctr'         => (float) ( $row['ctr'] ?? 0 ),
			'position'    => (float) ( $row['position'] ?? 0 ),
			'start'       => $start,
			'end'         => $end,
		);
		set_transient( self::SUMMARY_TRANSIENT, $summary, 12 * HOUR_IN_SECONDS );

		return $summary;
	}
}

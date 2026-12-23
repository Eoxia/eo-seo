<?php
/**
 * Connection of the site to Google (OAuth 2.0, Google Cloud client of the administrator).
 *
 * @package EoSeo
 */

namespace EoSeo\Google;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the OAuth client and the tokens of the site (option eo_seo_google, not autoloaded)
 * and sends the authenticated requests to the Google APIs.
 *
 * The client ID and secret come from a Google Cloud project of the administrator. They may
 * also be set in wp-config.php (EO_SEO_GOOGLE_CLIENT_ID and EO_SEO_GOOGLE_CLIENT_SECRET),
 * then they are never stored in the database.
 */
final class Connection {

	public const OPTION = 'eo_seo_google';

	/**
	 * Action of admin-post.php that receives the answer of Google.
	 */
	public const CALLBACK_ACTION = 'eo_seo_google';

	/**
	 * Scopes: Search Console (read, add the site, send the sitemap), site verification, email of the account.
	 */
	public const SCOPES = array(
		'openid',
		'email',
		'https://www.googleapis.com/auth/webmasters',
		'https://www.googleapis.com/auth/siteverification',
	);

	private const AUTH_URL   = 'https://accounts.google.com/o/oauth2/v2/auth';
	private const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
	private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

	/**
	 * Stored data.
	 *
	 * @return array{client_id: string, client_secret: string, refresh_token: string, access_token: string, expires: int, email: string, property: string, sitemap: string, sitemap_sent: int, connected_at: int, connected_by: int, error: string, property_lost: int, alert_sent: int}
	 */
	public static function data(): array {
		$data = get_option( self::OPTION, array() );

		return wp_parse_args(
			is_array( $data ) ? $data : array(),
			array(
				'client_id'     => '',
				'client_secret' => '',
				'refresh_token' => '',
				'access_token'  => '',
				'expires'       => 0,
				'email'         => '',
				'property'      => '',
				'sitemap'       => '',
				'sitemap_sent'  => 0,
				'connected_at'  => 0,
				'connected_by'  => 0,
				'error'         => '',
				'property_lost' => 0,
				'alert_sent'    => 0,
			)
		);
	}

	/**
	 * Saves some keys of the stored data.
	 *
	 * @param array<string, mixed> $changes Keys to change.
	 */
	public static function save( array $changes ): void {
		update_option( self::OPTION, array_merge( self::data(), $changes ), false );
	}

	/**
	 * Whether the client comes from wp-config.php.
	 */
	public static function uses_constants(): bool {
		return defined( 'EO_SEO_GOOGLE_CLIENT_ID' ) && defined( 'EO_SEO_GOOGLE_CLIENT_SECRET' );
	}

	/**
	 * Client ID.
	 */
	public static function client_id(): string {
		return self::uses_constants() ? (string) constant( 'EO_SEO_GOOGLE_CLIENT_ID' ) : self::data()['client_id'];
	}

	/**
	 * Client secret.
	 */
	private static function client_secret(): string {
		return self::uses_constants() ? (string) constant( 'EO_SEO_GOOGLE_CLIENT_SECRET' ) : Crypto::decrypt( self::data()['client_secret'] );
	}

	/**
	 * Whether a Google Cloud client is set.
	 */
	public static function has_client(): bool {
		return '' !== self::client_id() && '' !== self::client_secret();
	}

	/**
	 * Whether the site is connected to a Google account.
	 */
	public static function is_connected(): bool {
		return self::has_client() && '' !== Crypto::decrypt( self::data()['refresh_token'] );
	}

	/**
	 * Saves the Google Cloud client typed in the settings.
	 *
	 * @param string $client_id     Client ID.
	 * @param string $client_secret Client secret (empty: the saved one is kept).
	 * @return true|WP_Error
	 */
	public static function save_client( string $client_id, string $client_secret ) {
		$client_id = trim( $client_id );
		if ( ! preg_match( '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', $client_id ) ) {
			return new WP_Error( 'eo_seo_google_client_id', __( 'This client ID does not look like a Google one: it ends with .apps.googleusercontent.com.', 'eo-seo' ) );
		}

		$changes = array( 'client_id' => $client_id );
		$secret  = trim( $client_secret );
		if ( '' !== $secret ) {
			$changes['client_secret'] = Crypto::encrypt( $secret );
		} elseif ( '' === Crypto::decrypt( self::data()['client_secret'] ) ) {
			return new WP_Error( 'eo_seo_google_client_secret', __( 'Paste the client secret too.', 'eo-seo' ) );
		}

		// Another client: the tokens of the old one no longer work.
		if ( self::data()['client_id'] !== $client_id ) {
			self::forget_tokens();
		}

		self::save( $changes );

		return true;
	}

	/**
	 * Address where Google sends the administrator back: to add to the Google Cloud client.
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK_ACTION );
	}

	/**
	 * Address of the Google consent screen.
	 *
	 * @return string Address, with a single-use state tied to the current user.
	 */
	public static function auth_url(): string {
		$state = wp_generate_password( 32, false );
		set_transient( 'eo_seo_google_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );

		return add_query_arg(
			rawurlencode_deep(
				array(
					'client_id'              => self::client_id(),
					'redirect_uri'           => self::redirect_uri(),
					'response_type'          => 'code',
					'scope'                  => implode( ' ', self::SCOPES ),
					'access_type'            => 'offline',
					'prompt'                 => 'consent',
					'include_granted_scopes' => 'true',
					'state'                  => $state,
				)
			),
			self::AUTH_URL
		);
	}

	/**
	 * Answer of Google: checks the state and turns the code into tokens.
	 *
	 * @param string $code  Authorization code.
	 * @param string $state State sent back by Google.
	 * @return true|WP_Error
	 */
	public static function handle_callback( string $code, string $state ) {
		$key      = 'eo_seo_google_state_' . get_current_user_id();
		$expected = (string) get_transient( $key );
		delete_transient( $key );

		if ( '' === $expected || ! hash_equals( $expected, $state ) ) {
			return new WP_Error( 'eo_seo_google_state', __( 'The connection request expired. Click "Connect with Google" again.', 'eo-seo' ) );
		}

		$tokens = self::token_request(
			array(
				'code'          => $code,
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
				'client_id'     => self::client_id(),
				'client_secret' => self::client_secret(),
			)
		);
		if ( is_wp_error( $tokens ) ) {
			return $tokens;
		}

		if ( empty( $tokens['refresh_token'] ) ) {
			return new WP_Error( 'eo_seo_google_refresh', __( 'Google did not give a lasting access. Remove EO SEO from the third-party access of your Google account, then connect again.', 'eo-seo' ) );
		}

		$granted = explode( ' ', (string) ( $tokens['scope'] ?? '' ) );
		if ( ! in_array( 'https://www.googleapis.com/auth/webmasters', $granted, true ) ) {
			return new WP_Error( 'eo_seo_google_scope', __( 'Access to Search Console was not granted. Connect again and tick every box on the Google screen.', 'eo-seo' ) );
		}

		self::save(
			array(
				'refresh_token' => Crypto::encrypt( (string) $tokens['refresh_token'] ),
				'access_token'  => Crypto::encrypt( (string) $tokens['access_token'] ),
				'expires'       => time() + (int) ( $tokens['expires_in'] ?? 3600 ),
				'email'         => self::email_from_id_token( (string) ( $tokens['id_token'] ?? '' ) ),
				'property'      => '',
				'connected_at'  => time(),
				'connected_by'  => get_current_user_id(),
				'error'         => '',
				'property_lost' => 0,
				'alert_sent'    => 0,
			)
		);

		return true;
	}

	/**
	 * Disconnects the site: revokes the access at Google, then forgets the tokens.
	 * The Google Cloud client is kept, to connect again in one click.
	 */
	public static function disconnect(): void {
		$token = Crypto::decrypt( self::data()['refresh_token'] );
		if ( '' !== $token ) {
			wp_remote_post(
				self::REVOKE_URL,
				array(
					'timeout' => 10,
					'body'    => array( 'token' => $token ),
				)
			);
		}

		self::forget_tokens();
	}

	/**
	 * Forgets the client too (the "Change the Google Cloud client" link).
	 */
	public static function forget_client(): void {
		self::disconnect();
		self::save(
			array(
				'client_id'     => '',
				'client_secret' => '',
			)
		);
	}

	/**
	 * Valid access token, refreshed when it expired.
	 *
	 * @return string|WP_Error
	 */
	public static function access_token() {
		$data  = self::data();
		$token = Crypto::decrypt( $data['access_token'] );

		if ( '' !== $token && $data['expires'] > time() + 60 ) {
			return $token;
		}

		$refresh = Crypto::decrypt( $data['refresh_token'] );
		if ( '' === $refresh || ! self::has_client() ) {
			return new WP_Error( 'eo_seo_google_not_connected', __( 'The site is not connected to Google.', 'eo-seo' ) );
		}

		$tokens = self::token_request(
			array(
				'refresh_token' => $refresh,
				'grant_type'    => 'refresh_token',
				'client_id'     => self::client_id(),
				'client_secret' => self::client_secret(),
			)
		);

		if ( is_wp_error( $tokens ) ) {
			// Access removed in the Google account, or client deleted: a person must connect again.
			if ( in_array( $tokens->get_error_code(), array( 'invalid_grant', 'invalid_client', 'unauthorized_client' ), true ) ) {
				self::forget_tokens();
				self::save( array( 'error' => $tokens->get_error_message() ) );

				/**
				 * Fires when Google refuses the access of the site: a person must connect it again.
				 */
				do_action( 'eo_seo_google_access_lost' );
			}
			return $tokens;
		}

		self::save(
			array(
				'access_token' => Crypto::encrypt( (string) $tokens['access_token'] ),
				'expires'      => time() + (int) ( $tokens['expires_in'] ?? 3600 ),
			)
		);

		return (string) $tokens['access_token'];
	}

	/**
	 * Authenticated request to a Google API.
	 *
	 * @param string                    $method HTTP method.
	 * @param string                    $url    Address.
	 * @param array<string, mixed>|null $body   JSON body.
	 * @return array<string, mixed>|WP_Error Decoded answer (empty array when Google answers without content).
	 */
	public static function request( string $method, string $url, ?array $body = null ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 20,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
		} elseif ( in_array( $method, array( 'POST', 'PUT' ), true ) ) {
			$args['headers']['Content-Length'] = '0';
		}

		$response = wp_remote_request( $url, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'eo_seo_google_http', __( 'Google could not be reached. Try again in a moment.', 'eo-seo' ) );
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : array();

		if ( $code >= 300 ) {
			$message = (string) ( $decoded['error']['message'] ?? '' );
			return new WP_Error(
				'eo_seo_google_api',
				/* translators: 1: HTTP status code, 2: message of Google (in English). */
				sprintf( __( 'Google refused the request (%1$d): %2$s', 'eo-seo' ), $code, '' !== $message ? $message : __( 'no detail given.', 'eo-seo' ) ),
				array( 'status' => $code )
			);
		}

		return $decoded;
	}

	/**
	 * Request to the token endpoint.
	 *
	 * @param array<string, string> $body Form fields.
	 * @return array<string, mixed>|WP_Error Tokens, or the error of Google (its code as error code).
	 */
	private static function token_request( array $body ) {
		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'eo_seo_google_http', __( 'Google could not be reached. Try again in a moment.', 'eo-seo' ) );
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$decoded = is_array( $decoded ) ? $decoded : array();

		if ( ! empty( $decoded['access_token'] ) ) {
			return $decoded;
		}

		$error    = sanitize_key( (string) ( $decoded['error'] ?? 'eo_seo_google_token' ) );
		$messages = array(
			'invalid_client'        => __( 'Google does not recognize this client: check the client ID and secret.', 'eo-seo' ),
			'invalid_grant'         => __( 'The access to the Google account was removed or expired. Connect again.', 'eo-seo' ),
			'redirect_uri_mismatch' => __( 'The authorized redirect address of the Google Cloud client is not the one shown here.', 'eo-seo' ),
		);

		return new WP_Error( $error, $messages[ $error ] ?? __( 'Google refused the connection.', 'eo-seo' ) );
	}

	/**
	 * Forgets the tokens of the site (the client is kept).
	 */
	private static function forget_tokens(): void {
		self::save(
			array(
				'refresh_token' => '',
				'access_token'  => '',
				'expires'       => 0,
				'email'         => '',
				'property'      => '',
				'sitemap'       => '',
				'sitemap_sent'  => 0,
				'connected_at'  => 0,
				'connected_by'  => 0,
				'error'         => '',
				'property_lost' => 0,
				'alert_sent'    => 0,
			)
		);
		delete_transient( Search_Console::SUMMARY_TRANSIENT );
		delete_transient( Search_Console::SITEMAP_TRANSIENT );
	}

	/**
	 * Email of the Google account, read in the ID token (received straight from Google over HTTPS).
	 *
	 * @param string $id_token ID token (JWT).
	 */
	private static function email_from_id_token( string $id_token ): string {
		$parts = explode( '.', $id_token );
		if ( count( $parts ) < 2 ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- JWT payload.
		$payload = json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true );

		return is_array( $payload ) ? sanitize_email( (string) ( $payload['email'] ?? '' ) ) : '';
	}
}

<?php
/**
 * Connection to Google Search Console. Google is never called: every request is answered by a fake.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Google\Connection;
use EoSeo\Google\Crypto;
use EoSeo\Google\Search_Console;
use EoSeo\Settings;

/**
 * OAuth client, tokens, property, site verification and figures.
 */
final class GoogleTest extends TestCase {

	private const CLIENT_ID = '123456789-abcdef.apps.googleusercontent.com';

	/**
	 * Requests sent to Google: method and address.
	 *
	 * @var array<int, array{method: string, url: string, body: mixed}>
	 */
	private array $sent = array();

	/**
	 * Fake answers, by "METHOD address start".
	 *
	 * @var array<string, array{0: int, 1: array<string, mixed>}>
	 */
	private array $answers = array();

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->sent    = array();
		$this->answers = array();
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	/**
	 * Answers the requests to Google; any other external request fails the test.
	 *
	 * @param mixed                $pre  Short-circuit value.
	 * @param array<string, mixed> $args Request arguments.
	 * @param string               $url  Address.
	 * @return array<string, mixed>
	 */
	public function fake_http( $pre, array $args, string $url ): array {
		$method       = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		$this->sent[] = array(
			'method' => $method,
			'url'    => $url,
			'body'   => $args['body'] ?? null,
		);

		foreach ( $this->answers as $key => $answer ) {
			[ $m, $start ] = explode( ' ', $key, 2 );
			if ( $m === $method && str_starts_with( $url, $start ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $answer[1] ),
					'response' => array(
						'code'    => $answer[0],
						'message' => '',
					),
					'cookies'  => array(),
				);
			}
		}

		$this->fail( 'Unexpected request: ' . $method . ' ' . $url );
	}

	/**
	 * Saves a client and fake tokens.
	 */
	private function connect(): void {
		Connection::save_client( self::CLIENT_ID, 'secret-value' );
		Connection::save(
			array(
				'refresh_token' => Crypto::encrypt( 'refresh-1' ),
				'access_token'  => Crypto::encrypt( 'access-1' ),
				'expires'       => time() + 3000,
				'email'         => 'owner@example.com',
			)
		);
	}

	/**
	 * Encrypted values are read back, and never stored in clear.
	 */
	public function test_crypto_round_trip(): void {
		$encrypted = Crypto::encrypt( 'a secret' );

		$this->assertStringNotContainsString( 'a secret', $encrypted );
		$this->assertSame( 'a secret', Crypto::decrypt( $encrypted ) );
		$this->assertSame( '', Crypto::decrypt( 'eoseo1:broken' ) );
		$this->assertSame( '', Crypto::encrypt( '' ) );
	}

	/**
	 * The client ID must look like a Google one; the secret is stored encrypted.
	 */
	public function test_save_client(): void {
		$this->assertWPError( Connection::save_client( 'not-an-id', 'secret' ) );
		$this->assertWPError( Connection::save_client( self::CLIENT_ID, '' ) );

		$this->assertTrue( Connection::save_client( self::CLIENT_ID, 'secret-value' ) );
		$this->assertTrue( Connection::has_client() );
		$this->assertFalse( Connection::is_connected() );
		$this->assertStringNotContainsString( 'secret-value', (string) wp_json_encode( get_option( Connection::OPTION ) ) );

		// Empty secret: the saved one is kept.
		$this->assertTrue( Connection::save_client( self::CLIENT_ID, '' ) );
		$this->assertTrue( Connection::has_client() );
	}

	/**
	 * The consent screen asks for an offline access with the Search Console scopes.
	 */
	public function test_auth_url(): void {
		Connection::save_client( self::CLIENT_ID, 'secret-value' );
		$query = array();
		wp_parse_str( (string) wp_parse_url( Connection::auth_url(), PHP_URL_QUERY ), $query );

		$this->assertSame( self::CLIENT_ID, $query['client_id'] );
		$this->assertSame( 'offline', $query['access_type'] );
		$this->assertStringContainsString( 'https://www.googleapis.com/auth/webmasters', $query['scope'] );
		$this->assertSame( Connection::redirect_uri(), $query['redirect_uri'] );
		$this->assertNotEmpty( $query['state'] );
	}

	/**
	 * A wrong state is refused without calling Google; a right one stores the tokens.
	 */
	public function test_callback(): void {
		Connection::save_client( self::CLIENT_ID, 'secret-value' );
		$query = array();
		wp_parse_str( (string) wp_parse_url( Connection::auth_url(), PHP_URL_QUERY ), $query );

		$this->assertWPError( Connection::handle_callback( 'code', 'wrong-state' ) );
		$this->assertSame( array(), $this->sent );

		// The state is single-use: get a new one.
		wp_parse_str( (string) wp_parse_url( Connection::auth_url(), PHP_URL_QUERY ), $query );
		$payload = rtrim( strtr( base64_encode( (string) wp_json_encode( array( 'email' => 'owner@example.com' ) ) ), '+/', '-_' ), '=' );

		$this->answers['POST https://oauth2.googleapis.com/token'] = array(
			200,
			array(
				'access_token'  => 'access-1',
				'refresh_token' => 'refresh-1',
				'expires_in'    => 3599,
				'scope'         => 'openid email https://www.googleapis.com/auth/webmasters https://www.googleapis.com/auth/siteverification',
				'id_token'      => 'header.' . $payload . '.signature',
			),
		);

		$this->assertTrue( Connection::handle_callback( 'code', $query['state'] ) );
		$this->assertTrue( Connection::is_connected() );
		$this->assertSame( 'owner@example.com', Connection::data()['email'] );
		$this->assertStringNotContainsString( 'refresh-1', (string) wp_json_encode( get_option( Connection::OPTION ) ) );
	}

	/**
	 * An expired access token is refreshed; a revoked access disconnects the site.
	 */
	public function test_refresh_and_revoked_access(): void {
		$this->connect();
		Connection::save( array( 'expires' => time() - 10 ) );

		$this->answers['POST https://oauth2.googleapis.com/token'] = array(
			200,
			array(
				'access_token' => 'access-2',
				'expires_in'   => 3599,
			),
		);
		$this->assertSame( 'access-2', Connection::access_token() );

		Connection::save( array( 'expires' => time() - 10 ) );
		$this->answers['POST https://oauth2.googleapis.com/token'] = array( 400, array( 'error' => 'invalid_grant' ) );

		$this->assertWPError( Connection::access_token() );
		$this->assertFalse( Connection::is_connected() );
		$this->assertNotSame( '', Connection::data()['error'] );
		$this->assertTrue( Connection::has_client() );
	}

	/**
	 * Domain property first, then the longest URL prefix; unverified properties are skipped.
	 */
	public function test_match_property(): void {
		$home = 'https://www.example.com/blog/';

		$this->assertSame(
			'sc-domain:example.com',
			Search_Console::match_property(
				array(
					array(
						'siteUrl'         => 'https://www.example.com/',
						'permissionLevel' => 'siteOwner',
					),
					array(
						'siteUrl'         => 'sc-domain:example.com',
						'permissionLevel' => 'siteFullUser',
					),
				),
				$home
			)
		);

		$this->assertSame(
			'https://www.example.com/blog/',
			Search_Console::match_property(
				array(
					array(
						'siteUrl'         => 'https://www.example.com/',
						'permissionLevel' => 'siteOwner',
					),
					array(
						'siteUrl'         => 'https://www.example.com/blog/',
						'permissionLevel' => 'siteOwner',
					),
					array(
						'siteUrl'         => 'sc-domain:other.com',
						'permissionLevel' => 'siteOwner',
					),
				),
				$home
			)
		);

		$this->assertSame(
			'',
			Search_Console::match_property(
				array(
					array(
						'siteUrl'         => 'sc-domain:example.com',
						'permissionLevel' => 'siteUnverifiedUser',
					),
					array(
						'siteUrl'         => 'http://www.example.com/',
						'permissionLevel' => 'siteOwner',
					),
				),
				$home
			)
		);
	}

	/**
	 * Adding the site: verification code printed on the home page, verified, property added, sitemap sent.
	 */
	public function test_add_site(): void {
		$this->connect();
		$this->answers['POST https://www.googleapis.com/siteVerification/v1/token']       = array(
			200,
			array(
				'method' => 'META',
				'token'  => '<meta name="google-site-verification" content="abc_DEF-123" />',
			),
		);
		$this->answers['POST https://www.googleapis.com/siteVerification/v1/webResource'] = array( 200, array( 'id' => 'x' ) );
		$this->answers['PUT https://www.googleapis.com/webmasters/v3/sites/']             = array( 204, array() );

		$this->assertSame( Search_Console::site_url(), Search_Console::add_site() );
		Settings::flush();
		$this->assertSame( 'abc_DEF-123', Settings::get( 'verification' )['google'] );
		$this->assertSame( Search_Console::site_url(), Connection::data()['property'] );

		$urls = array_column( $this->sent, 'url' );
		$this->assertContains( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( Search_Console::site_url() ), $urls );
		$this->assertContains( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( Search_Console::site_url() ) . '/sitemaps/' . rawurlencode( (string) get_sitemap_url( 'index' ) ), $urls );
	}

	/**
	 * A failed verification explains what to check, and the property is not saved.
	 */
	public function test_add_site_not_verified(): void {
		$this->connect();
		$this->answers['POST https://www.googleapis.com/siteVerification/v1/token']       = array(
			200,
			array( 'token' => '<meta name="google-site-verification" content="abc" />' ),
		);
		$this->answers['POST https://www.googleapis.com/siteVerification/v1/webResource'] = array( 400, array( 'error' => array( 'message' => 'The necessary verification token could not be found on your site.' ) ) );

		$result = Search_Console::add_site();
		$this->assertWPError( $result );
		$this->assertSame( 'eo_seo_google_verify', $result->get_error_code() );
		$this->assertSame( '', Connection::data()['property'] );
	}

	/**
	 * Figures of the site, cached.
	 */
	public function test_summary(): void {
		$this->connect();
		Connection::save( array( 'property' => 'sc-domain:example.org' ) );
		$this->answers['POST https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.org/searchAnalytics/query'] = array(
			200,
			array(
				'rows' => array(
					array(
						'clicks'      => 12,
						'impressions' => 340,
						'ctr'         => 0.035,
						'position'    => 8.4,
					),
				),
			),
		);

		$summary = Search_Console::summary();
		$this->assertSame( 12, $summary['clicks'] );
		$this->assertSame( 340, $summary['impressions'] );

		Search_Console::summary();
		$this->assertCount( 1, $this->sent, 'Second call served from the cache.' );
	}

	/**
	 * Disconnecting revokes the access at Google and keeps the client.
	 */
	public function test_disconnect(): void {
		$this->connect();
		$this->answers['POST https://oauth2.googleapis.com/revoke'] = array( 200, array() );

		Connection::disconnect();

		$this->assertSame( 'https://oauth2.googleapis.com/revoke', $this->sent[0]['url'] );
		$this->assertFalse( Connection::is_connected() );
		$this->assertTrue( Connection::has_client() );
	}
}

<?php
/**
 * Normalization of the addresses.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Url;

/**
 * Url.
 */
final class UrlTest extends TestCase {

	/**
	 * Sources typed in every usual form give the same address.
	 *
	 * @dataProvider provide_sources
	 *
	 * @param string $typed    Typed address.
	 * @param string $expected Normalized source.
	 */
	public function test_normalize_source( string $typed, string $expected ): void {
		$this->assertSame( $expected, Url::normalize_source( $typed ) );
	}

	/**
	 * Typed sources.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function provide_sources(): array {
		return array(
			'path with trailing slash' => array( '/old-page/', '/old-page' ),
			'path without slash'       => array( 'old-page', '/old-page' ),
			'full address'             => array( 'http://example.org/old-page/', '/old-page' ),
			'host in capitals'         => array( 'http://EXAMPLE.org/old-page', '/old-page' ),
			'spaces around'            => array( '  /old-page/  ', '/old-page' ),
			'query string kept'        => array( '/old-page/?id=3', '/old-page?id=3' ),
			'accents encoded'          => array( '/café/', '/caf%C3%A9' ),
			'accents already encoded'  => array( '/caf%c3%a9/', '/caf%C3%A9' ),
			'home page'                => array( 'http://example.org/', '/' ),
		);
	}

	/**
	 * An empty address or an address of another site is refused.
	 */
	public function test_normalize_source_refuses_other_sites(): void {
		$this->assertWPError( Url::normalize_source( '' ) );
		$this->assertWPError( Url::normalize_source( 'https://other.example.com/page/' ) );
	}

	/**
	 * In a WordPress installed in a sub-folder, paths are read from the home page.
	 */
	public function test_normalize_source_in_a_sub_folder(): void {
		update_option( 'home', 'http://example.org/blog' );

		$this->assertSame( '/blog/old-page', Url::normalize_source( '/old-page/' ) );
		$this->assertSame( '/blog/old-page', Url::normalize_source( '/blog/old-page/' ) );
		$this->assertSame( '/blog/old-page', Url::normalize_source( 'http://example.org/blog/old-page' ) );
	}

	/**
	 * Targets of the site become paths, targets of other sites stay full addresses.
	 */
	public function test_normalize_target(): void {
		$this->assertSame( '/new-page/', Url::normalize_target( 'http://example.org/new-page/' ) );
		$this->assertSame( '/new-page/', Url::normalize_target( 'new-page/' ) );
		// Another site: an IP address of the documentation (no DNS lookup in the tests), allowed as external.
		add_filter( 'http_request_host_is_external', '__return_true' );
		$this->assertSame( 'https://203.0.113.5/page/', Url::normalize_target( 'https://203.0.113.5/page/' ) );
		$this->assertWPError( Url::normalize_target( '' ) );
	}

	/**
	 * Targets in a sub-folder are relative to the home page.
	 */
	public function test_normalize_target_in_a_sub_folder(): void {
		update_option( 'home', 'http://example.org/blog' );

		$this->assertSame( '/new-page/', Url::normalize_target( '/blog/new-page/' ) );
		$this->assertSame( 'http://example.org/blog/new-page/', Url::target_url( '/new-page/' ) );
	}

	/**
	 * Full addresses are rebuilt from the normalized forms.
	 */
	public function test_full_addresses(): void {
		$this->assertSame( 'http://example.org/old-page', Url::source_url( '/old-page' ) );
		$this->assertSame( 'http://example.org/new-page/', Url::target_url( '/new-page/' ) );
		$this->assertSame( 'https://other.example.com/', Url::target_url( 'https://other.example.com/' ) );
	}

	/**
	 * Same site with http or https; a domain that only starts the same is another site.
	 */
	public function test_target_of_the_same_site(): void {
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		add_filter( 'http_request_host_is_external', '__return_true' );

		$this->assertSame( '/page/?a=1#b', Url::normalize_target( 'http://' . $host . '/page/?a=1#b' ) );
		$this->assertSame( '/page/', Url::normalize_target( 'https://' . $host . '/page/' ) );
		$this->assertSame( '/', Url::normalize_target( 'https://' . $host ) );

		add_filter( 'pre_option_home', static fn() => 'http://93.184.216.3' );
		$this->assertSame( 'http://93.184.216.34/x', Url::normalize_target( 'http://93.184.216.34/x' ) );
	}
}

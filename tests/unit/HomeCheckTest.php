<?php
/**
 * Check of the home page.
 *
 * @package EoSeo
 */

namespace EoSeo\Tests;

use EoSeo\Home_Check;

/**
 * Home_Check, with the requests of the site to itself answered by the test.
 */
final class HomeCheckTest extends TestCase {

	/**
	 * HTML of the home page served to the check.
	 *
	 * @var string
	 */
	private string $html = '';

	/**
	 * Answer of the http:// address: code and location.
	 *
	 * @var array{0: int, 1: string}
	 */
	private array $http_answer = array( 301, 'https://example.org/' );

	/**
	 * Answer of the address with www: code and location.
	 *
	 * @var array{0: int, 1: string}
	 */
	private array $www_answer = array( 301, 'https://example.org/' );

	/**
	 * Sitemap served to the check.
	 *
	 * @var string
	 */
	private string $sitemap = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"></urlset>';

	/**
	 * Runs before each test.
	 */
	public function set_up(): void {
		parent::set_up();
		update_option( 'home', 'https://example.org' );
		$this->html = '<!DOCTYPE html><html lang="fr-FR"><head><meta name="viewport" content="width=device-width"><title>Eoxia – WordPress agency</title>'
			. '<meta name="description" content="Sites and plugins."><link rel="canonical" href="https://example.org/"></head><body><h1>Eoxia</h1></body></html>';
		add_filter( 'pre_http_request', array( $this, 'answer' ), 10, 3 );
	}

	/**
	 * Answers the requests of the check.
	 *
	 * @param false|array $pre  Answer.
	 * @param array       $args Arguments.
	 * @param string      $url  Address.
	 * @return array<string, mixed>
	 */
	public function answer( $pre, array $args, string $url ): array {
		$sitemap = str_contains( $url, 'sitemap' );
		if ( ! $sitemap && ( str_starts_with( $url, 'http://' ) || str_starts_with( $url, 'https://www.' ) ) ) {
			$answer = str_starts_with( $url, 'http://' ) ? $this->http_answer : $this->www_answer;
			return array(
				'headers'  => array( 'location' => $answer[1] ),
				'body'     => '',
				'response' => array(
					'code'    => $answer[0],
					'message' => '',
				),
				'cookies'  => array(),
			);
		}

		return array(
			'headers'  => array(),
			'body'     => $sitemap ? $this->sitemap : $this->html,
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Status of each result, keyed by ID.
	 *
	 * @param array<string, mixed> $result Result of run() or last().
	 * @return array<string, string>
	 */
	private static function statuses( array $result ): array {
		return array_column( $result['items'], 'status', 'id' );
	}

	/**
	 * A clean home page passes every check.
	 */
	public function test_clean_home_page(): void {
		$statuses = self::statuses( Home_Check::run() );

		$this->assertSame( array( 'good' ), array_values( array_unique( $statuses ) ) );
		$this->assertCount( 9, $statuses );
	}

	/**
	 * Duplicates and missing tags are reported.
	 */
	public function test_problems(): void {
		$this->html        = '<html><head><title>A</title><title>B</title><meta name="robots" content="noindex, follow"></head><body><h1>A</h1><h1>B</h1></body></html>';
		$this->http_answer = array( 302, 'https://example.org/' );

		$statuses = self::statuses( Home_Check::run() );

		$this->assertSame( 'error', $statuses['home_title'] );
		$this->assertSame( 'warning', $statuses['home_description'] );
		$this->assertSame( 'error', $statuses['home_noindex'] );
		$this->assertSame( 'warning', $statuses['home_h1'] );
		$this->assertSame( 'warning', $statuses['home_basics'] );
		$this->assertSame( 'error', $statuses['https_redirect'] );
	}

	/**
	 * The other form of the address, and a sitemap search engines cannot read.
	 */
	public function test_www_and_sitemap(): void {
		$this->www_answer = array( 200, '' );
		$this->sitemap    = '<br />Warning: something' . $this->sitemap;
		$statuses         = self::statuses( Home_Check::run() );
		$this->assertSame( 'error', $statuses['www_redirect'] );
		$this->assertSame( 'error', $statuses['sitemap_valid'] );

		$this->www_answer = array( 302, 'https://example.org/' );
		$this->assertSame( 'warning', self::statuses( Home_Check::run() )['www_redirect'] );

		// Stored by a version that did not measure them.
		$stored = get_option( Home_Check::OPTION );
		unset( $stored['facts']['www'], $stored['facts']['sitemap'] );
		update_option( Home_Check::OPTION, $stored );
		$this->assertArrayNotHasKey( 'www_redirect', self::statuses( Home_Check::last() ) );
	}

	/**
	 * An index of sitemaps: its files are read too.
	 */
	public function test_sitemap_index(): void {
		$this->sitemap = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://example.org/wp-sitemap-posts-page-1.xml</loc></sitemap><sitemap><loc>https://elsewhere.example/a.xml</loc></sitemap></sitemapindex>';
		Home_Check::run();

		$this->assertSame( 1, get_option( Home_Check::OPTION )['facts']['sitemap']['parts'] );
	}

	/**
	 * Only measures are stored: the messages are written in the language of the reader,
	 * not of the person (or the cron) that ran the check.
	 */
	public function test_messages_in_the_language_of_the_reader(): void {
		$translate = static fn( string $text, string $original, string $domain ): string => 'eo-seo' === $domain ? 'FR ' . $text : $text;

		// The nightly check runs in another language.
		add_filter( 'gettext', $translate, 10, 3 );
		Home_Check::run();
		remove_filter( 'gettext', $translate, 10 );

		$stored = get_option( Home_Check::OPTION );
		$this->assertStringNotContainsString( 'FR ', (string) wp_json_encode( $stored ) );

		$result = Home_Check::last();
		$this->assertSame( 'One title: "Eoxia – WordPress agency".', array_column( $result['items'], 'message', 'id' )['home_title'] );
	}

	/**
	 * A home page that does not answer 200 gives one error.
	 */
	public function test_home_page_not_loaded(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer' ), 10 );
		add_filter( 'pre_http_request', static fn() => new \WP_Error( 'http_request_failed', 'Timeout.' ) );

		$result = Home_Check::run();

		$this->assertSame( array( 'home_status', 'https_redirect', 'www_redirect', 'sitemap_valid' ), array_column( $result['items'], 'id' ) );
		$this->assertStringContainsString( 'Timeout.', $result['items'][0]['message'] );
	}

	/**
	 * A result stored by an older version (sentences, no measures) counts as never checked.
	 */
	public function test_older_result_is_ignored(): void {
		update_option(
			Home_Check::OPTION,
			array(
				'time'  => time(),
				'items' => array(
					array(
						'id'      => 'home_title',
						'status'  => 'good',
						'label'   => 'Titre',
						'message' => 'Un seul titre',
					),
				),
			)
		);

		$this->assertNull( Home_Check::last() );
	}
}

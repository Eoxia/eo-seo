<?php
/**
 * Check of the home page as search engines get it (request of the site to itself).
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the home page of the site (and its http:// address) and reads its HTML: one title,
 * one meta description, one canonical, no noindex, one H1, language and viewport, and the
 * redirection of http to https. The request goes to the site itself only, from the dashboard
 * button or the nightly maintenance; the result is kept a day. Also reads the sitemap, and the other
 * form of the address (with or without www).
 *
 * Only the measures are stored (codes, counts, title): the messages are written when they are read,
 * in the language of the person who reads them, not of the one (or the cron) that ran the check.
 */
final class Home_Check {

	/**
	 * Option holding the last result.
	 */
	public const OPTION = 'eo_seo_home_check';

	/**
	 * Files of the sitemap loaded besides its index.
	 */
	private const SITEMAP_PARTS = 3;

	/**
	 * Last result, in the language of the current user.
	 *
	 * @return array{time: int, items: array<int, array{id: string, status: string, label: string, message: string}>}|null
	 *         Null when the home page was never checked (or only by an older version, which stored sentences).
	 */
	public static function last(): ?array {
		$stored = get_option( self::OPTION );
		if ( ! is_array( $stored ) || ! isset( $stored['time'], $stored['facts'] ) || ! is_array( $stored['facts'] ) ) {
			return null;
		}

		return array(
			'time'  => (int) $stored['time'],
			'items' => self::items( $stored['facts'] ),
		);
	}

	/**
	 * Checks the home page now.
	 *
	 * @return array{time: int, items: array<int, array{id: string, status: string, label: string, message: string}>}
	 */
	public static function run(): array {
		$args = array(
			'timeout'     => 15,
			'redirection' => 3,
			/** This filter is documented in wp-includes/class-wp-http-streams.php */
			'sslverify'   => (bool) apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter of the loopback requests.
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
		);

		$response = wp_remote_get( home_url( '/' ), $args );
		$facts    = array(
			'code'  => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
			'error' => is_wp_error( $response ) ? $response->get_error_message() : '',
		);
		if ( 200 === $facts['code'] ) {
			$facts['html'] = self::measure_html( (string) wp_remote_retrieve_body( $response ) );
		}
		$facts['https']   = self::measure_https_redirect( $args );
		$facts['www']     = self::measure_www( $args );
		$facts['sitemap'] = self::measure_sitemap( $args );

		update_option(
			self::OPTION,
			array(
				'time'  => time(),
				'facts' => $facts,
			),
			false
		);

		return (array) self::last();
	}

	/**
	 * Measures of the HTML of the home page.
	 *
	 * @param string $html HTML.
	 * @return array{titles: int, title: string, descriptions: int, canonicals: int, noindex: bool, h1: int, lang: bool, viewport: bool}
	 */
	public static function measure_html( string $html ): array {
		$head   = preg_match( '#<head\b.*?</head>#is', $html, $match ) ? $match[0] : $html;
		$titles = preg_match_all( '#<title\b[^>]*>(.*?)</title>#is', $head, $title_matches );

		return array(
			'titles'       => (int) $titles,
			'title'        => $titles ? trim( wp_strip_all_tags( html_entity_decode( $title_matches[1][0], ENT_QUOTES, 'UTF-8' ) ) ) : '',
			'descriptions' => (int) preg_match_all( '#<meta\s[^>]*name=["\']description["\'][^>]*>#i', $head ),
			'canonicals'   => (int) preg_match_all( '#<link\s[^>]*rel=["\']canonical["\'][^>]*>#i', $head ),
			'noindex'      => (bool) preg_match( '#<meta\s[^>]*name=["\']robots["\'][^>]*content=["\'][^"\']*noindex#i', $head ),
			'h1'           => (int) preg_match_all( '#<h1\b#i', $html ),
			'lang'         => (bool) preg_match( '#<html\b[^>]*\slang=["\'][^"\']+["\']#i', $html ),
			'viewport'     => (bool) preg_match( '#<meta\s[^>]*name=["\']viewport["\']#i', $head ),
		);
	}

	/**
	 * Checks of the HTML of the home page.
	 *
	 * @param string $html HTML.
	 * @return array<int, array{id: string, status: string, label: string, message: string}>
	 */
	public static function read_html( string $html ): array {
		return self::html_items( self::measure_html( $html ) );
	}

	/**
	 * Answer of the http:// address of the site.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @return array{https: bool, code: int, location: string, error: string}
	 */
	private static function measure_https_redirect( array $args ): array {
		$home   = home_url( '/' );
		$result = array(
			'https'    => str_starts_with( $home, 'https://' ),
			'code'     => 0,
			'location' => '',
			'error'    => '',
		);
		if ( ! $result['https'] ) {
			return $result;
		}

		$response = wp_remote_head( 'http://' . substr( $home, 8 ), array_merge( $args, array( 'redirection' => 0 ) ) );
		if ( is_wp_error( $response ) ) {
			$result['error'] = $response->get_error_message();
		} else {
			$result['code']     = (int) wp_remote_retrieve_response_code( $response );
			$result['location'] = (string) wp_remote_retrieve_header( $response, 'location' );
		}

		return $result;
	}

	/**
	 * Answer of the other form of the address: with www for a site without, and the reverse.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @return array{host: string, code: int, location: string}|null Null when there is no other form (IP address, local name). Code 0: no answer.
	 */
	private static function measure_www( array $args ): ?array {
		$home = home_url( '/' );
		$host = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		if ( ! str_contains( $host, '.' ) || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(local|localhost|test)$/', $host ) ) {
			return null;
		}

		$other    = str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
		$response = wp_remote_head( (string) preg_replace( '#^(https?://)[^/:]+#i', '${1}' . $other, $home ), array_merge( $args, array( 'redirection' => 0 ) ) );
		$failed   = is_wp_error( $response );

		return array(
			'host'     => $other,
			'code'     => $failed ? 0 : (int) wp_remote_retrieve_response_code( $response ),
			'location' => $failed ? '' : (string) wp_remote_retrieve_header( $response, 'location' ),
		);
	}

	/**
	 * Reads the sitemap as a search engine: its index, then its first parts.
	 *
	 * @param array<string, mixed> $args Request arguments.
	 * @return array{url: string, code: int, error: string, valid: bool, parts: int}|null The first address that fails, or the index. Null when WordPress serves no sitemap.
	 */
	private static function measure_sitemap( array $args ): ?array {
		$index = wp_sitemaps_get_server()->sitemaps_enabled() ? (string) get_sitemap_url( 'index' ) : '';
		if ( '' === $index ) {
			return null;
		}

		$result = self::read_sitemap( $index, $args );
		$parts  = $result['urls'];
		foreach ( array_slice( $parts, 0, self::SITEMAP_PARTS ) as $url ) {
			$part = self::read_sitemap( $url, $args );
			if ( ! $part['valid'] ) {
				$result = $part;
				break;
			}
		}
		unset( $result['urls'] );

		return $result + array( 'parts' => count( $parts ) );
	}

	/**
	 * Loads one file of the sitemap.
	 *
	 * @param string               $url  Address.
	 * @param array<string, mixed> $args Request arguments.
	 * @return array{url: string, code: int, error: string, valid: bool, urls: string[]} Urls: files listed by an index.
	 */
	private static function read_sitemap( string $url, array $args ): array {
		$response = wp_remote_get( $url, $args );
		$result   = array(
			'url'   => $url,
			'code'  => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
			'error' => is_wp_error( $response ) ? $response->get_error_message() : '',
			'valid' => false,
			'urls'  => array(),
		);
		if ( 200 !== $result['code'] ) {
			return $result;
		}

		$previous = libxml_use_internal_errors( true );
		// Untouched body: a space or a warning printed before the XML makes it unreadable for Google too.
		$xml = simplexml_load_string( (string) wp_remote_retrieve_body( $response ), \SimpleXMLElement::class, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$result['valid'] = false !== $xml && in_array( $xml->getName(), array( 'sitemapindex', 'urlset' ), true );
		if ( $result['valid'] && 'sitemapindex' === $xml->getName() ) {
			foreach ( $xml->sitemap as $sitemap ) {
				$loc = trim( (string) $sitemap->loc );
				// Only the files of the site itself are loaded.
				if ( wp_parse_url( $loc, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ) ) {
					$result['urls'][] = $loc;
				}
			}
		}

		return $result;
	}

	/**
	 * Results of the stored measures, in the language of the current user.
	 *
	 * @param array<string, mixed> $facts Measures stored by run().
	 * @return array<int, array{id: string, status: string, label: string, message: string}>
	 */
	public static function items( array $facts ): array {
		$code = (int) ( $facts['code'] ?? 0 );

		if ( 200 === $code && is_array( $facts['html'] ?? null ) ) {
			$items = self::html_items( $facts['html'] );
		} else {
			$items = array(
				self::item(
					'home_status',
					'error',
					__( 'Home page', 'eo-seo' ),
					0 === $code
						/* translators: %s: error message. */
						? sprintf( __( 'The home page could not be loaded: %s', 'eo-seo' ), (string) ( $facts['error'] ?? '' ) )
						/* translators: %d: HTTP status code. */
						: sprintf( __( 'The home page answers with the HTTP code %d instead of 200.', 'eo-seo' ), $code )
				),
			);
		}

		$items[] = self::https_item( (array) ( $facts['https'] ?? array() ) );
		// Not measured by the older versions, or nothing to measure.
		if ( is_array( $facts['www'] ?? null ) ) {
			$items[] = self::www_item( $facts['www'] );
		}
		if ( is_array( $facts['sitemap'] ?? null ) ) {
			$items[] = self::sitemap_item( $facts['sitemap'] );
		}

		return $items;
	}

	/**
	 * Results of the measures of the HTML.
	 *
	 * @param array<string, mixed> $html Result of measure_html().
	 * @return array<int, array{id: string, status: string, label: string, message: string}>
	 */
	private static function html_items( array $html ): array {
		$items = array();

		$titles  = (int) ( $html['titles'] ?? 0 );
		$title   = (string) ( $html['title'] ?? '' );
		$items[] = 1 === $titles && '' !== $title
			/* translators: %s: title of the home page. */
			? self::item( 'home_title', 'good', __( 'Title of the home page', 'eo-seo' ), sprintf( __( 'One title: "%s".', 'eo-seo' ), $title ) )
			: self::item(
				'home_title',
				'error',
				__( 'Title of the home page', 'eo-seo' ),
				$titles > 1
					/* translators: %d: number of title tags. */
					? sprintf( __( '%d title tags: the theme or another plugin prints one too.', 'eo-seo' ), $titles )
					: __( 'No title: the theme must support the "title-tag" feature.', 'eo-seo' )
			);

		$descriptions = (int) ( $html['descriptions'] ?? 0 );
		$items[]      = self::item(
			'home_description',
			1 === $descriptions ? 'good' : ( $descriptions > 1 ? 'error' : 'warning' ),
			__( 'Meta description of the home page', 'eo-seo' ),
			1 === $descriptions
				? __( 'One meta description.', 'eo-seo' )
				: ( $descriptions > 1
					/* translators: %d: number of meta descriptions. */
					? sprintf( __( '%d meta descriptions: another plugin or the theme prints one too.', 'eo-seo' ), $descriptions )
					: __( 'No meta description: set the description template of the home page (Settings › Search appearance).', 'eo-seo' ) )
		);

		$canonicals = (int) ( $html['canonicals'] ?? 0 );
		$items[]    = self::item(
			'home_canonical',
			$canonicals > 1 ? 'error' : 'good',
			__( 'Canonical URL of the home page', 'eo-seo' ),
			$canonicals > 1
				/* translators: %d: number of canonical links. */
				? sprintf( __( '%d canonical links: search engines may ignore them all.', 'eo-seo' ), $canonicals )
				: __( 'No duplicate canonical link.', 'eo-seo' )
		);

		$noindex = ! empty( $html['noindex'] );
		$items[] = self::item(
			'home_noindex',
			$noindex ? 'error' : 'good',
			__( 'Indexing of the home page', 'eo-seo' ),
			$noindex ? __( 'The home page asks search engines not to index it (noindex).', 'eo-seo' ) : __( 'The home page may be indexed.', 'eo-seo' )
		);

		$h1      = (int) ( $html['h1'] ?? 0 );
		$items[] = self::item(
			'home_h1',
			1 === $h1 ? 'good' : 'warning',
			__( 'H1 heading of the home page', 'eo-seo' ),
			1 === $h1
				? __( 'One H1 heading.', 'eo-seo' )
				: ( $h1
					/* translators: %d: number of H1 headings. */
					? sprintf( __( '%d H1 headings: keep only one (often the site title of the header is one too).', 'eo-seo' ), $h1 )
					: __( 'No H1 heading on the home page.', 'eo-seo' ) )
		);

		$lang     = ! empty( $html['lang'] );
		$viewport = ! empty( $html['viewport'] );
		$items[]  = self::item(
			'home_basics',
			$lang && $viewport ? 'good' : 'warning',
			__( 'Language and mobile display', 'eo-seo' ),
			$lang && $viewport
				? __( 'The page declares its language and its mobile display (viewport).', 'eo-seo' )
				: implode(
					' ',
					array_filter(
						array(
							$lang ? '' : __( 'No lang attribute on the <html> tag.', 'eo-seo' ),
							$viewport ? '' : __( 'No viewport meta tag: the page is not adapted to mobiles.', 'eo-seo' ),
						)
					)
				)
		);

		return $items;
	}

	/**
	 * Result of the redirection from http to https: it must be permanent.
	 *
	 * @param array<string, mixed> $https Result of measure_https_redirect().
	 * @return array{id: string, status: string, label: string, message: string}
	 */
	private static function https_item( array $https ): array {
		$label = __( 'Redirection from http to https', 'eo-seo' );

		if ( empty( $https['https'] ) ) {
			return self::item( 'https_redirect', 'warning', $label, __( 'The site does not use HTTPS: nothing to redirect yet.', 'eo-seo' ) );
		}
		if ( '' !== (string) ( $https['error'] ?? '' ) ) {
			/* translators: %s: error message. */
			return self::item( 'https_redirect', 'warning', $label, sprintf( __( 'The http:// address could not be checked: %s', 'eo-seo' ), (string) $https['error'] ) );
		}

		$code = (int) ( $https['code'] ?? 0 );
		if ( in_array( $code, array( 301, 308 ), true ) && str_starts_with( (string) ( $https['location'] ?? '' ), 'https://' ) ) {
			return self::item( 'https_redirect', 'good', $label, __( 'The http:// address redirects permanently to https://.', 'eo-seo' ) );
		}

		return self::item(
			'https_redirect',
			'error',
			$label,
			in_array( $code, array( 302, 303, 307 ), true )
				? __( 'The http:// address redirects to https:// temporarily (302): the redirection must be permanent (301), on the server.', 'eo-seo' )
				/* translators: %d: HTTP status code. */
				: sprintf( __( 'The http:// address does not redirect to https:// (code %d): set up a 301 redirection on the server (hosting panel or .htaccess).', 'eo-seo' ), $code )
		);
	}

	/**
	 * Result of the other form of the address: one of the two must redirect to the other.
	 *
	 * @param array<string, mixed> $www Result of measure_www().
	 * @return array{id: string, status: string, label: string, message: string}
	 */
	private static function www_item( array $www ): array {
		$label    = __( 'Address with and without www', 'eo-seo' );
		$host     = (string) ( $www['host'] ?? '' );
		$code     = (int) ( $www['code'] ?? 0 );
		$to_home  = strtolower( (string) wp_parse_url( (string) ( $www['location'] ?? '' ), PHP_URL_HOST ) ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$redirect = $code >= 300 && $code < 400;

		if ( $redirect && $to_home ) {
			return in_array( $code, array( 301, 308 ), true )
				/* translators: %s: domain name. */
				? self::item( 'www_redirect', 'good', $label, sprintf( __( '%s redirects permanently to the address of the site.', 'eo-seo' ), $host ) )
				/* translators: 1: domain name, 2: HTTP status code. */
				: self::item( 'www_redirect', 'warning', $label, sprintf( __( '%1$s redirects temporarily (%2$d) to the address of the site: the redirection must be permanent (301), on the server.', 'eo-seo' ), $host, $code ) );
		}
		if ( 200 === $code ) {
			/* translators: %s: domain name. */
			return self::item( 'www_redirect', 'error', $label, sprintf( __( '%s shows the site too, without redirection: search engines may see two copies. Set up a 301 redirection on the server.', 'eo-seo' ), $host ) );
		}

		// No answer, an error, or another site: no copy of this one.
		/* translators: %s: domain name. */
		return self::item( 'www_redirect', 'good', $label, sprintf( __( '%s does not show the site: no copy for the search engines.', 'eo-seo' ), $host ) );
	}

	/**
	 * Result of the reading of the sitemap.
	 *
	 * @param array<string, mixed> $sitemap Result of measure_sitemap().
	 * @return array{id: string, status: string, label: string, message: string}
	 */
	private static function sitemap_item( array $sitemap ): array {
		$label = __( 'Reading of the sitemap', 'eo-seo' );
		$url   = (string) ( $sitemap['url'] ?? '' );
		$code  = (int) ( $sitemap['code'] ?? 0 );

		if ( ! empty( $sitemap['valid'] ) ) {
			$parts = (int) ( $sitemap['parts'] ?? 0 );
			/* translators: %d: number of files. */
			return self::item( 'sitemap_valid', 'good', $label, sprintf( _n( 'The sitemap is readable: %d file listed.', 'The sitemap is readable: %d files listed.', $parts, 'eo-seo' ), $parts ) );
		}
		if ( 0 === $code ) {
			/* translators: %s: error message. */
			return self::item( 'sitemap_valid', 'warning', $label, sprintf( __( 'The sitemap could not be loaded: %s', 'eo-seo' ), (string) ( $sitemap['error'] ?? '' ) ) );
		}

		return self::item(
			'sitemap_valid',
			'error',
			$label,
			200 === $code
				/* translators: %s: address. */
				? sprintf( __( '%s is not valid XML: a plugin or the theme probably prints something before it.', 'eo-seo' ), $url )
				/* translators: 1: address, 2: HTTP status code. */
				: sprintf( __( '%1$s answers with the HTTP code %2$d instead of 200.', 'eo-seo' ), $url, $code )
		);
	}

	/**
	 * One result.
	 *
	 * @param string $id      ID.
	 * @param string $status  good, warning or error.
	 * @param string $label   Label.
	 * @param string $message Message.
	 * @return array{id: string, status: string, label: string, message: string}
	 */
	private static function item( string $id, string $status, string $label, string $message ): array {
		return compact( 'id', 'status', 'label', 'message' );
	}
}

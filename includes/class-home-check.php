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
 * button or the nightly maintenance; the result is kept a day.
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
		$facts['https'] = self::measure_https_redirect( $args );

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

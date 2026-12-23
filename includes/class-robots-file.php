<?php
/**
 * Back to the robots.txt of WordPress.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * A physical robots.txt (left by an old SEO plugin…) is served instead of the one of WordPress and
 * makes the rules of EO SEO useless. This class deletes it and empties the extra rules, after a copy
 * of both. It never writes any file.
 */
final class Robots_File {

	/**
	 * Option holding the copies of what was removed, newest first.
	 */
	public const BACKUP_OPTION = 'eo_seo_robots_backup';

	/**
	 * Copies kept.
	 */
	private const MAX_BACKUPS = 5;

	/**
	 * Biggest file copied, in bytes (Google itself reads 500 KB).
	 */
	private const MAX_SIZE = 512000;

	/**
	 * Path of the physical file, at the root of the site.
	 */
	public static function path(): string {
		$root = ABSPATH;
		// WordPress in its own folder, site at the root: the file is next to index.php, above ABSPATH.
		$folder = trim( (string) wp_parse_url( site_url(), PHP_URL_PATH ), '/' );
		$home   = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' === $home && '' !== $folder && str_ends_with( untrailingslashit( wp_normalize_path( $root ) ), '/' . $folder ) ) {
			$root = substr( untrailingslashit( wp_normalize_path( $root ) ), 0, -strlen( $folder ) );
		}

		/**
		 * Filters the path of the physical robots.txt file.
		 *
		 * @param string $path Path.
		 */
		return (string) apply_filters( 'eo_seo_robots_path', trailingslashit( $root ) . 'robots.txt' );
	}

	/**
	 * Whether a physical file replaces the robots.txt of WordPress.
	 */
	public static function exists(): bool {
		return is_file( self::path() );
	}

	/**
	 * Content of the physical file.
	 *
	 * @return string|null Null when there is none, or when it cannot be read.
	 */
	public static function content(): ?string {
		$path = self::path();
		if ( ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) > self::MAX_SIZE ) {
			return null;
		}
		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		return false === $content ? null : wp_check_invalid_utf8( $content, true );
	}

	/**
	 * The robots.txt visitors get: the physical file, else the one WordPress generates (see do_robots()).
	 */
	public static function served(): string {
		if ( self::exists() ) {
			return (string) self::content();
		}

		$path    = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$output  = "User-agent: *\n";
		$output .= "Disallow: {$path}/wp-admin/\n";
		$output .= "Allow: {$path}/wp-admin/admin-ajax.php\n";

		/** This filter is documented in wp-includes/functions.php */
		return (string) apply_filters( 'robots_txt', $output, get_option( 'blog_public' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
	}

	/**
	 * Whether there is something to remove: a physical file or extra rules.
	 */
	public static function is_customized(): bool {
		return self::exists() || '' !== trim( (string) Settings::get( 'robots_rules' ) );
	}

	/**
	 * Whether the current user may delete the physical file: on a network, every site shares it.
	 */
	public static function can_reset(): bool {
		return current_user_can( is_multisite() && self::exists() ? 'manage_network_options' : 'manage_options' );
	}

	/**
	 * Back to the default robots.txt: copy, physical file deleted, extra rules emptied.
	 *
	 * @return true|\WP_Error Nothing changed on error.
	 */
	public static function reset(): bool|\WP_Error {
		if ( ! Site_Audit::serves_robots_txt() ) {
			return new \WP_Error( 'eo_seo_robots_folder', __( 'WordPress is installed in a sub-folder: robots.txt is not generated, these rules do not apply.', 'eo-seo' ) );
		}
		if ( ! self::can_reset() ) {
			return new \WP_Error( 'eo_seo_forbidden', __( 'The robots.txt file is shared by every site of the network: only a network administrator can delete it.', 'eo-seo' ) );
		}

		$exists  = self::exists();
		$content = self::content();
		$rules   = trim( (string) Settings::get( 'robots_rules' ) );
		if ( $exists && null === $content ) {
			return new \WP_Error( 'eo_seo_robots_unreadable', __( 'The robots.txt file cannot be read, so no copy can be kept: nothing was changed. Delete it with the file manager of your hosting.', 'eo-seo' ) );
		}
		if ( ! $exists && '' === $rules ) {
			return true;
		}

		$previous = self::backups();
		$backup   = array(
			'time'  => time(),
			'user'  => get_current_user_id(),
			'file'  => $content,
			'rules' => $rules,
		);
		$backups  = array_slice( array_merge( array( $backup ), $previous ), 0, self::MAX_BACKUPS );
		update_option( self::BACKUP_OPTION, $backups, false );
		if ( self::backups() !== $backups ) {
			return new \WP_Error( 'eo_seo_robots_backup', __( 'The copy could not be saved: nothing was changed.', 'eo-seo' ) );
		}

		if ( $exists ) {
			wp_delete_file( self::path() );
			clearstatcache( true, self::path() );
			if ( self::exists() ) {
				update_option( self::BACKUP_OPTION, $previous, false );
				return new \WP_Error( 'eo_seo_robots_locked', __( 'The server does not let WordPress delete the robots.txt file (file permissions): nothing was changed. Delete it with the file manager of your hosting or by FTP.', 'eo-seo' ) );
			}
		}

		if ( '' !== $rules ) {
			$settings                 = Settings::all();
			$settings['robots_rules'] = '';
			update_option( Settings::OPTION, $settings );
		}

		return true;
	}

	/**
	 * Copies of what was removed, newest first.
	 *
	 * @return array<int, array{time: int, user: int, file: string|null, rules: string}>
	 */
	public static function backups(): array {
		$backups = get_option( self::BACKUP_OPTION, array() );

		return is_array( $backups ) ? array_values( $backups ) : array();
	}
}

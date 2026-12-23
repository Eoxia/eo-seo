<?php
/**
 * Installation: database tables and scheduled events.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the tables (redirections, 404 log, Google figures) on every site.
 */
final class Installer {

	/**
	 * Version of the database schema and of the stored indicators: raise it when the rules of the
	 * indicator change too, so that the site is scanned again.
	 */
	public const DB_VERSION = '5';

	/**
	 * Option that stores the installed schema version.
	 */
	public const DB_OPTION = 'eo_seo_db_version';

	/**
	 * Option storing the time of the first activation.
	 */
	public const INSTALLED_OPTION = 'eo_seo_installed';

	/**
	 * Scheduled daily cleanup.
	 */
	public const CRON_HOOK = 'eo_seo_daily';

	/**
	 * Hooks used while the plugin runs.
	 */
	public static function init(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 200 );
		add_action( 'admin_init', array( self::class, 'maybe_upgrade' ) );
	}

	/**
	 * Activation, network-wide or on one site.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( is_multisite() && $network_wide ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install();
				restore_current_blog();
			}
			return;
		}

		self::install();
	}

	/**
	 * Deactivation: the data is kept, only the scheduled event is removed.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( Site_Scan::BATCH_HOOK );
		wp_clear_scheduled_hook( Google\Stats::SYNC_HOOK );
	}

	/**
	 * Installs the plugin on a site created after a network activation.
	 *
	 * @param \WP_Site $site New site.
	 */
	public static function on_new_site( \WP_Site $site ): void {
		if ( ! is_plugin_active_for_network( plugin_basename( EO_SEO_FILE ) ) ) {
			return;
		}

		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Upgrades the tables after an update of the plugin, and computes the indicators again.
	 */
	public static function maybe_upgrade(): void {
		if ( self::DB_VERSION !== get_option( self::DB_OPTION ) ) {
			self::install();
			Site_Scan::start();
		}
		// Sites installed before this option existed.
		if ( false === get_option( self::INSTALLED_OPTION ) ) {
			add_option( self::INSTALLED_OPTION, time() );
		}
	}

	/**
	 * Creates or upgrades the tables of the current site.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset     = $wpdb->get_charset_collate();
		$redirection = Redirections::table();
		$not_found   = Not_Found_Log::table();

		dbDelta(
			"CREATE TABLE {$redirection} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				source varchar(2048) NOT NULL,
				source_hash char(32) NOT NULL,
				target varchar(2048) NOT NULL DEFAULT '',
				type smallint(3) unsigned NOT NULL DEFAULT 301,
				origin varchar(20) NOT NULL DEFAULT 'manual',
				hits bigint(20) unsigned NOT NULL DEFAULT 0,
				last_hit datetime DEFAULT NULL,
				created datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY source_hash (source_hash)
			) {$charset};
			CREATE TABLE {$not_found} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				url varchar(2048) NOT NULL,
				url_hash char(32) NOT NULL,
				hits bigint(20) unsigned NOT NULL DEFAULT 1,
				first_seen datetime NOT NULL,
				last_seen datetime NOT NULL,
				referrer varchar(2048) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'new',
				PRIMARY KEY  (id),
				UNIQUE KEY url_hash (url_hash),
				KEY status (status)
			) {$charset};
			" . Google\Stats::schema( $charset ) . Google\Analytics::schema( $charset )
		);

		update_option( self::DB_OPTION, self::DB_VERSION, false );
		// First activation: start of the 404 log (kept across updates).
		add_option( self::INSTALLED_OPTION, time() );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}
}

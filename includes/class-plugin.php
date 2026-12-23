<?php
/**
 * Plugin bootstrap.
 *
 * @package EoSeo
 */

namespace EoSeo;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module.
 */
final class Plugin {

	/**
	 * Boots the plugin (plugins_loaded).
	 */
	public static function boot(): void {
		Installer::init();
		Settings::init();
		Fields::init();
		Status::init();
		Site_Scan::init();
		Archive_Pages::init();
		Image_Alt::init();
		Redirections::init();
		Not_Found_Log::init();
		Proposals::init();
		Activity_Log::init();
		Abilities::init();
		Rest::init();
		Breadcrumbs::init();
		Google\Stats::init();
		Google\Alert::init();
		add_action( Installer::CRON_HOOK, array( self::class, 'daily' ) );

		// Front output is skipped when another SEO plugin handles it.
		if ( ! Compat::has_conflict() ) {
			Frontend::init();
			Sitemaps::init();
			Noindex_Lists::init();
			Schema::init();
			Admin_Bar::init();
		}

		if ( is_admin() ) {
			Admin\Admin::init();
		}
	}

	/**
	 * Daily maintenance.
	 */
	public static function daily(): void {
		Not_Found_Log::purge();
		Proposals::purge_expired();
		Proposals::merge_duplicates();
		Site_Scan::start();
		Home_Check::run();
		// Search Console figures: old days deleted, then the new ones copied (when connected).
		Google\Stats::purge();
		if ( Google\Connection::is_connected() ) {
			Google\Stats::sync();
		}
		// Access already lost, but the email could not be sent.
		Google\Alert::send();
		// After the copy of the figures, which it reads.
		Periodic_Report::run();
	}
}

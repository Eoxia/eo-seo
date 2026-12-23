<?php
/**
 * Screen "Settings".
 *
 * @package EoSeo
 */

namespace EoSeo\Admin;

use EoSeo\Compat;
use EoSeo\Google\Alert;
use EoSeo\Google\Analytics;
use EoSeo\Google\Connection;
use EoSeo\Google\Search_Console;
use EoSeo\Google\Stats;
use EoSeo\Robots_File;
use EoSeo\Settings;
use EoSeo\Site_Audit;
use EoSeo\Variables;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, one tab per form (options.php saves the tab given in _tab).
 */
final class Settings_Page {

	/**
	 * Tabs: label and short description.
	 *
	 * @return array<string, array{label: string, description: string}>
	 */
	public static function tabs(): array {
		return array(
			'appearance' => array(
				'label'       => __( 'Search appearance', 'eo-seo' ),
				'description' => __( 'Title and description templates', 'eo-seo' ),
			),
			'indexing'   => array(
				'label'       => __( 'Indexing', 'eo-seo' ),
				'description' => __( 'What search engines see, sitemap, robots.txt', 'eo-seo' ),
			),
			'identity'   => array(
				'label'       => __( 'Identity', 'eo-seo' ),
				'description' => __( 'Organization, logo, address', 'eo-seo' ),
			),
			'social'     => array(
				'label'       => __( 'Social networks', 'eo-seo' ),
				'description' => __( 'Accounts of the site, sharing image', 'eo-seo' ),
			),
			'webmaster'  => array(
				'label'       => __( 'Webmaster tools', 'eo-seo' ),
				'description' => __( 'Google, Bing, Ahrefs, Pinterest…', 'eo-seo' ),
			),
			'report'     => array(
				'label'       => __( 'Periodic report', 'eo-seo' ),
				'description' => __( 'Summary by email, frequency, recipients', 'eo-seo' ),
			),
			'tools'      => array(
				'label'       => __( 'Tools', 'eo-seo' ),
				'description' => __( '404 log, Google figures, uninstallation', 'eo-seo' ),
			),
		);
	}

	/**
	 * Renders the screen.
	 */
	public static function render(): void {
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'appearance'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Tab navigation.
		$tab  = isset( $tabs[ $tab ] ) ? $tab : 'appearance';

		$settings   = Settings::all();
		$option     = Settings::OPTION;
		$post_types = Settings::post_types();
		$taxonomies = Settings::taxonomies();
		$variables  = Variables::available();
		$separators = Settings::SEPARATORS;
		$contexts   = self::template_contexts( $post_types, $taxonomies );
		$google     = 'webmaster' === $tab ? self::google() : null;
		$analytics  = 'webmaster' === $tab ? self::analytics() : null;
		// Another SEO plugin may serve robots.txt; from a sub-folder, WordPress does not.
		$robots = 'indexing' === $tab && Site_Audit::serves_robots_txt() && ! Compat::has_conflict() ? self::robots() : null;

		include EO_SEO_DIR . 'admin/views/settings.php';
	}

	/**
	 * State of robots.txt, for the "Indexing" section.
	 *
	 * @return array<string, mixed>
	 */
	private static function robots(): array {
		return array(
			'file'       => Robots_File::exists(),
			'served'     => Robots_File::served(),
			'customized' => Robots_File::is_customized(),
			'allowed'    => Robots_File::can_reset(),
			'backups'    => Robots_File::backups(),
		);
	}

	/**
	 * State of the Google connection, for the "Webmaster tools" section.
	 *
	 * @return array<string, mixed>
	 */
	private static function google(): array {
		$data      = Connection::data();
		$connected = Connection::is_connected();

		return array(
			'has_client'     => Connection::has_client(),
			'uses_constants' => Connection::uses_constants(),
			'client_id'      => Connection::client_id(),
			'redirect_uri'   => Connection::redirect_uri(),
			'connected'      => $connected,
			'email'          => $data['email'],
			'property'       => $data['property'],
			'sitemap_sent'   => (int) $data['sitemap_sent'],
			'lost'           => Alert::message(),
			'site_url'       => Search_Console::site_url(),
			'sync'           => Stats::state(),
			'retention'      => Stats::retention(),
			// Read from Google only once connected (the administrator agreed), cached 12 hours.
			'summary'        => $connected && '' !== $data['property'] ? Search_Console::summary() : null,
			'sitemap'        => $connected ? Search_Console::sitemap_status() : null,
			'obstacle'       => $connected ? Search_Console::sitemap_obstacle() : '',
		);
	}

	/**
	 * Analytics through Site Kit: shown when Site Kit is active, or when its figures are used.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function analytics(): ?array {
		$status = Analytics::status();
		$state  = Analytics::state();
		if ( 'absent' === $status && ! $state['enabled'] ) {
			return null;
		}

		return array(
			'status'       => $status,
			'state'        => $state,
			'site_kit_url' => admin_url( 'admin.php?page=googlesitekit-dashboard' ),
		);
	}

	/**
	 * Labels of the template contexts.
	 *
	 * @param \WP_Post_Type[] $post_types Post types.
	 * @param \WP_Taxonomy[]  $taxonomies Taxonomies.
	 * @return array<string, string>
	 */
	private static function template_contexts( array $post_types, array $taxonomies ): array {
		$contexts = array( 'home' => __( 'Home page', 'eo-seo' ) );

		foreach ( $post_types as $name => $type ) {
			$contexts[ 'post_type:' . $name ] = $type->labels->name;
			if ( $type->has_archive ) {
				/* translators: %s: post type name. */
				$contexts[ 'archive:' . $name ] = sprintf( __( 'Archive of %s', 'eo-seo' ), $type->labels->name );
			}
		}
		foreach ( $taxonomies as $name => $taxonomy ) {
			$contexts[ 'taxonomy:' . $name ] = $taxonomy->labels->name;
		}

		$contexts['author'] = __( 'Author archives', 'eo-seo' );
		$contexts['date']   = __( 'Date archives', 'eo-seo' );
		$contexts['search'] = __( 'Search results', 'eo-seo' );

		return $contexts;
	}
}

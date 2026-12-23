<?php
/**
 * Uninstallation: data is deleted only if the administrator asked for it (Settings › Tools).
 *
 * @package EoSeo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Deletes the data of the current site when "Keep the EO SEO data" is turned off (delete_data).
 */
function eo_seo_uninstall_site(): void {
	global $wpdb;

	$settings = get_option( 'eo_seo_settings', array() );
	if ( empty( $settings['delete_data'] ) ) {
		return;
	}

	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstallation: drops the plugin tables and metas.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}eo_seo_redirections, {$wpdb->prefix}eo_seo_404, {$wpdb->prefix}eo_seo_gsc_pages, {$wpdb->prefix}eo_seo_gsc_queries, {$wpdb->prefix}eo_seo_ga_pages" );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_eo_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_eo_seo_' ) . '%' ) );
	$wpdb->query( $wpdb->prepare( "DELETE p, m FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type = %s", 'eo_seo_proposal' ) );
	// phpcs:enable

	// Google connection: the access is revoked at Google before the tokens are deleted.
	require_once __DIR__ . '/includes/google/class-crypto.php';
	require_once __DIR__ . '/includes/google/class-connection.php';
	require_once __DIR__ . '/includes/google/class-search-console.php';
	\EoSeo\Google\Connection::disconnect();
	delete_transient( 'eo_seo_gsc_summary' );
	delete_transient( 'eo_seo_gsc_sitemap' );
	delete_transient( 'eo_seo_gsc_opportunities' );
	delete_transient( 'eo_seo_analytics_lock' );

	wp_clear_scheduled_hook( 'eo_seo_gsc_sync' );

	foreach ( array( 'eo_seo_google', 'eo_seo_analytics', 'eo_seo_page_speed', 'eo_seo_gsc_sync', 'eo_seo_settings', 'eo_seo_db_version', 'eo_seo_redirections_count', 'eo_seo_scan', 'eo_seo_home_check', 'eo_seo_settings_log', 'eo_seo_robots_backup', 'eo_seo_activity', 'eo_seo_reports', 'eo_seo_report_last', 'eo_seo_installed' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( 'eo_seo_404_count' );
	delete_transient( 'eo_seo_scan_lock' );
	// Date of the last cohabitation notice shown to each user.
	delete_metadata( 'user', 0, 'eo_seo_compat_notice', '', true );
	wp_clear_scheduled_hook( 'eo_seo_daily' );
	wp_clear_scheduled_hook( 'eo_seo_scan_batch' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $eo_seo_site_id ) {
		switch_to_blog( (int) $eo_seo_site_id );
		eo_seo_uninstall_site();
		restore_current_blog();
	}
} else {
	eo_seo_uninstall_site();
}

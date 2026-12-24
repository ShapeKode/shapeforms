<?php
/**
 * Uninstall routine for ShapeForms.
 *
 * @package ShapeFormsLite
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

/**
 * Removes ShapeForms data for the current site, honoring that site's own opt-in flag.
 *
 * @return void
 */
$shapeforms_lite_uninstall_site = static function () use ( $wpdb ) {
	$settings = get_option( 'shapeforms_lite_settings', array() );

	if ( empty( $settings['uninstall_data'] ) ) {
		return;
	}

	// Resolve the table names against the *current* site prefix (it changes per blog).
	$forms_table   = esc_sql( $wpdb->prefix . 'shapeforms_forms' );
	$entries_table = esc_sql( $wpdb->prefix . 'shapeforms_entries' );

	delete_option( 'shapeforms_lite_db_version' );
	delete_option( 'shapeforms_lite_settings' );
	delete_option( 'shapeforms_lite_autoload_migrated' );
	delete_option( 'shapeforms_connections' ); // Integration connections (may hold API keys).
	delete_option( 'shapeforms_lite_ai_api_keys' ); // AI provider keys, one per provider.
	delete_option( 'shapeforms_lite_ai_provider' ); // Which AI provider is selected.
	delete_option( 'shapeforms_lite_ai_models' );   // Optional per-provider model overrides.
	delete_option( 'shapeforms_migration_map' );    // Form Migrator: source form => ShapeForms form.

	/*
	 * The AI model catalogue is cached per provider, and generations are rate
	 * limited per user; both are transients keyed by a suffix, so they need a
	 * pattern sweep rather than named deletes. They expire on their own within
	 * twelve hours, but leaving rows behind after an uninstall is exactly the
	 * kind of residue this file exists to prevent.
	 */
	$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		"DELETE FROM `{$wpdb->options}`
		 WHERE option_name LIKE '\\_transient\\_shapeforms_ai\\_%'
			OR option_name LIKE '\\_transient\\_timeout\\_shapeforms_ai\\_%'"
	);

	// Appsero usage-statistics choices and its weekly event.
	delete_option( 'shapeforms_allow_tracking' );
	delete_option( 'shapeforms_tracking_notice' );
	delete_option( 'shapeforms_tracking_last_send' );
	delete_option( 'shapeforms_tracking_skipped' );
	wp_clear_scheduled_hook( 'shapeforms_tracker_send_event' );

	// Cached form lists for the block and Elementor pickers.
	delete_transient( 'shapeforms_lite_block_form_options' );
	delete_transient( 'shapeforms_lite_elementor_form_options' );

	// Clear any pending integration-dispatch cron events for this site.
	wp_clear_scheduled_hook( 'shapeforms_integration_dispatch' );

	$wpdb->query( "DROP TABLE IF EXISTS `{$forms_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS `{$entries_table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
};

if ( is_multisite() ) {
	// Network uninstall: clean every subsite (tables are created per-site on activation).
	$shapeforms_lite_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);

	foreach ( $shapeforms_lite_site_ids as $shapeforms_lite_site_id ) {
		switch_to_blog( (int) $shapeforms_lite_site_id );
		$shapeforms_lite_uninstall_site();
		restore_current_blog();
	}
} else {
	$shapeforms_lite_uninstall_site();
}

<?php
/**
 * Uninstall: remove plugin data (settings, entries table, door posts + meta).
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'advk_settings' );
delete_option( 'advk_db_version' );
delete_option( 'advk_prize_map' );
delete_option( 'advk_donations' );
delete_option( 'advk_notified' );
delete_option( 'advk_reminder_subscribers' );
delete_option( 'advk_reminder_last_sent' );

// Remove the daily reminder cron event, if scheduled.
$advk_reminder_ts = wp_next_scheduled( 'advk_daily_reminder' );
if ( $advk_reminder_ts ) {
	wp_unschedule_event( $advk_reminder_ts, 'advk_daily_reminder' );
}

global $wpdb;
$advk_table = $wpdb->prefix . 'advk_entries';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-off uninstall cleanup; table name derived from $wpdb->prefix, no user input.
$wpdb->query( "DROP TABLE IF EXISTS {$advk_table}" );

// Remove door CPT posts + their meta.
$advk_door_posts = get_posts(
	array(
		'post_type'   => 'advk_door',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
foreach ( $advk_door_posts as $advk_pid ) {
	wp_delete_post( $advk_pid, true );
}

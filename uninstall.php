<?php
/**
 * Background jobs are always removed. Data is removed only when "Delete data on uninstall" is ticked.
 * Tickets, RSVPs and attendees are never touched.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Removing this plugin's own tables and rows.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'amet' );
}
foreach ( array( 'amet_start_message', 'amet_run_queue', 'amet_reminder_due', 'amet_catch_up', 'amet_daily', 'amet_hourly' ) as $amet_hook ) {
	wp_unschedule_hook( $amet_hook );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", 'amet_lock' ) );

$amet_settings = get_option( 'amet_settings', array() );
if ( empty( $amet_settings['delete_on_uninstall'] ) ) {
	return;
}

foreach ( array( 'messages', 'recipients', 'optouts', 'reminders' ) as $amet_t ) {
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'amet_' . $amet_t ) );
}
foreach ( array( 'amet_settings', 'amet_secret', 'amet_capture_key', 'amet_db_version' ) as $amet_opt ) {
	delete_option( $amet_opt );
}
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_amet_selection_' ) . '%', $wpdb->esc_like( '_transient_timeout_amet_selection_' ) . '%' ) );
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_amet_error_' ) . '%', $wpdb->esc_like( '_transient_timeout_amet_error_' ) . '%' ) );
$amet_reminder_ids = get_posts( array( 'post_type' => 'amet_reminder', 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) );
foreach ( $amet_reminder_ids as $amet_reminder_id ) {
	wp_delete_post( $amet_reminder_id, true );
}
foreach ( array( '_amet_skip_global', '_amet_survey_link' ) as $amet_key ) {
	delete_post_meta_by_key( $amet_key );
}

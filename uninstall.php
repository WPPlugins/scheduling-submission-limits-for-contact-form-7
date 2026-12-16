<?php
/**
 * Uninstall routine for Scheduling & Submission Limits for Contact Form 7.
 *
 * @package SLCF7
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Runs plugin uninstall cleanup.
 */
function slcf7_uninstall() {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-slcf7-db.php';
	SLCF7_DB::drop_table();

	// Remove all plugin post meta from Contact Form 7 forms.
	$slcf7_meta_keys = array(
		'_slcf7_settings',
		'_slcf7_submission_count',
		'_slcf7_last_reset',
	);

	foreach ( $slcf7_meta_keys as $slcf7_meta_key ) {
		delete_post_meta_by_key( $slcf7_meta_key );
	}

	// Clear scheduled WP-Cron hook.
	$slcf7_timestamp = wp_next_scheduled( 'slcf7_cron_reset_counters' );
	while ( $slcf7_timestamp ) {
		wp_unschedule_event( $slcf7_timestamp, 'slcf7_cron_reset_counters' );
		$slcf7_timestamp = wp_next_scheduled( 'slcf7_cron_reset_counters' );
	}
}

slcf7_uninstall();

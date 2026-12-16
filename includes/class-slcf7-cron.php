<?php
/**
 * WP-Cron handler for automated submission counter resets.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-Cron handler for automated counter resets.
 */
class SLCF7_Cron {

	const HOOK = 'slcf7_cron_reset_counters';

	/**
	 * Initializes cron hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'add_cron_schedules' ) );
		add_action( self::HOOK, array( __CLASS__, 'run_resets' ) );

		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/**
	 * Registers custom cron intervals if needed.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public static function add_cron_schedules( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'scheduling-submission-limits-for-contact-form-7' ),
			);
		}
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'scheduling-submission-limits-for-contact-form-7' ),
			);
		}
		return $schedules;
	}

	/**
	 * Schedules the hourly counter check event.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), 'hourly', self::HOOK );
		}
	}

	/**
	 * Unschedules the counter check event.
	 */
	public static function unschedule() {
		$timestamp = wp_next_scheduled( self::HOOK );
		while ( $timestamp ) {
			wp_unschedule_event( $timestamp, self::HOOK );
			$timestamp = wp_next_scheduled( self::HOOK );
		}
	}

	/**
	 * Checks all CF7 forms and resets counters when their configured interval has elapsed.
	 */
	public static function run_resets() {
		$form_ids = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		if ( empty( $form_ids ) ) {
			return;
		}

		$now = time();

		foreach ( $form_ids as $form_id ) {
			if ( ! metadata_exists( 'post', $form_id, SLCF7_Settings::META_KEY ) ) {
				continue;
			}
			$settings = SLCF7_Settings::get( $form_id );
			$freq     = $settings['reset_frequency'];

			if ( 'none' === $freq ) {
				continue;
			}

			$last_reset = absint( get_post_meta( $form_id, SLCF7_Settings::LAST_RESET_META_KEY, true ) );
			if ( 0 === $last_reset ) {
				update_post_meta( $form_id, SLCF7_Settings::LAST_RESET_META_KEY, $now );
				continue;
			}

			$should_reset = false;
			if ( 'daily' === $freq ) {
				$should_reset = ( wp_date( 'Y-m-d', $now ) !== wp_date( 'Y-m-d', $last_reset ) );
			} elseif ( 'weekly' === $freq ) {
				$should_reset = ( $now - $last_reset ) >= WEEK_IN_SECONDS;
			} elseif ( 'monthly' === $freq ) {
				$should_reset = ( wp_date( 'Y-m', $now ) !== wp_date( 'Y-m', $last_reset ) );
			}

			if ( $should_reset ) {
				SLCF7_Settings::reset_submission_count( $form_id );
			}
		}
	}
}

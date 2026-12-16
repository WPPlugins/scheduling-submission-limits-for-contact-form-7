<?php
/**
 * Frontend asset loading and per-form Flatpickr configuration.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Frontend script and date picker integration.
 */
class SLCF7_Frontend {

	/**
	 * Initializes frontend hooks.
	 */
	public static function init() {
		add_action( 'wpcf7_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'add_date_config_hidden_field' ) );
	}

	/**
	 * Enqueues bundled Flatpickr and plugin frontend assets when CF7 loads.
	 */
	public static function enqueue_assets() {
		wp_enqueue_style(
			'slcf7-flatpickr',
			SLCF7_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.css',
			array(),
			'4.6.13'
		);

		wp_enqueue_style(
			'slcf7-frontend',
			SLCF7_PLUGIN_URL . 'assets/css/slcf7-frontend.css',
			array( 'slcf7-flatpickr' ),
			SLCF7_VERSION
		);

		wp_enqueue_script(
			'slcf7-flatpickr',
			SLCF7_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.js',
			array(),
			'4.6.13',
			true
		);

		wp_enqueue_script(
			'slcf7-frontend',
			SLCF7_PLUGIN_URL . 'assets/js/slcf7-frontend.js',
			array( 'slcf7-flatpickr' ),
			SLCF7_VERSION,
			true
		);
	}

	/**
	 * Injects per-form Flatpickr date restrictions as a hidden JSON field inside each CF7 form.
	 *
	 * @param array $fields Existing hidden fields.
	 * @return array
	 */
	public static function add_date_config_hidden_field( $fields ) {
		$contact_form = WPCF7_ContactForm::get_current();
		if ( ! $contact_form ) {
			return $fields;
		}

		$form_id  = $contact_form->id();
		$settings = SLCF7_Settings::get( $form_id );
		$now      = time();
		$tz       = wp_timezone();

		$min_date = null;
		$today    = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', wp_date( 'Y-m-d', $now ) . ' 00:00:00', $tz );

		if ( '' !== $settings['date_min_offset'] && $today ) {
			$min_date = $today->modify( intval( $settings['date_min_offset'] ) . ' days' )->format( 'Y-m-d' );
		}

		// Lead time buffer: compute earliest date whose end-of-day is >= now + lead_time_hours.
		$lead_hours = absint( $settings['lead_time_hours'] );
		if ( $lead_hours > 0 ) {
			$lead_date = wp_date( 'Y-m-d', $now + ( $lead_hours * HOUR_IN_SECONDS ) );
			if ( null === $min_date || $lead_date > $min_date ) {
				$min_date = $lead_date;
			}
		}

		$max_date = null;
		if ( '' !== $settings['date_max_offset'] && $today ) {
			$max_date = $today->modify( intval( $settings['date_max_offset'] ) . ' days' )->format( 'Y-m-d' );
		}

		$disabled_dates = array();
		if ( ! empty( $settings['date_disable_holidays'] ) ) {
			$disabled_dates = SLCF7_Settings::parse_holidays( $settings['holidays'] );
		}

		$config = array(
			'minDate'          => $min_date,
			'maxDate'          => $max_date,
			'disabledWeekdays' => array_map( 'intval', (array) $settings['date_disabled_weekdays'] ),
			'disabledDates'    => $disabled_dates,
		);

		$fields['_slcf7_date_config'] = wp_json_encode( $config );
		return $fields;
	}
}

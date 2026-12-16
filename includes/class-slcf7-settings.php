<?php
/**
 * Per-form settings storage and sanitization for Scheduling & Submission Limits for Contact Form 7.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings schema, sanitization, and counters.
 */
class SLCF7_Settings {

	const META_KEY            = '_slcf7_settings';
	const COUNT_META_KEY      = '_slcf7_submission_count';
	const LAST_RESET_META_KEY = '_slcf7_last_reset';

	/**
	 * Returns default per-form settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		$default_hours = array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$is_weekday            = ( $day >= 1 && $day <= 5 );
			$default_hours[ $day ] = array(
				'enabled' => $is_weekday,
				'start'   => '09:00',
				'end'     => '17:00',
			);
		}

		return array(
			// Schedule & Hours.
			'open_datetime'          => '',
			'close_datetime'         => '',
			'enable_business_hours'  => false,
			'business_hours'         => $default_hours,
			'holidays'               => '',
			'lead_time_hours'        => 0,

			// Limits & Quotas.
			'submission_cap'         => 0,
			'reset_frequency'        => 'none',
			'rate_limit_window_val'  => 24,
			'rate_limit_window_unit' => 'hours',
			'rate_limit_ip'          => 0,
			'rate_limit_email'       => 0,
			'rate_limit_user'        => 0,

			// Date Picker Restrictions.
			'date_min_offset'        => '',
			'date_max_offset'        => '',
			'date_disabled_weekdays' => array(),
			'date_disable_holidays'  => true,

			// Access & Email Rules.
			'logged_in_only'         => false,
			'allowed_roles'          => array(),
			'role_caps'              => array(),
			'email_whitelist'        => '',
			'email_blacklist'        => '',

			// Overflow Behavior & Messages.
			'overflow_action'        => 'notice',
			'closed_message'         => __( 'This form is currently closed or has reached its submission limit.', 'scheduling-submission-limits-for-contact-form-7' ),
			'redirect_url'           => '',
			'waitlist_form_id'       => 0,
			'rate_limit_message'     => __( 'You have reached the submission limit for this form. Please try again later.', 'scheduling-submission-limits-for-contact-form-7' ),
		);
	}

	/**
	 * Retrieves merged settings for a Contact Form 7 form ID.
	 *
	 * @param int $form_id Form ID.
	 * @return array
	 */
	public static function get( $form_id ) {
		$defaults = self::get_defaults();
		$saved    = get_post_meta( absint( $form_id ), self::META_KEY, true );

		if ( ! is_array( $saved ) ) {
			return $defaults;
		}

		$merged = wp_parse_args( $saved, $defaults );

		if ( ! is_array( $merged['business_hours'] ) ) {
			$merged['business_hours'] = $defaults['business_hours'];
		} else {
			foreach ( $defaults['business_hours'] as $day => $day_defaults ) {
				if ( isset( $merged['business_hours'][ $day ] ) && is_array( $merged['business_hours'][ $day ] ) ) {
					$merged['business_hours'][ $day ] = wp_parse_args( $merged['business_hours'][ $day ], $day_defaults );
				} else {
					$merged['business_hours'][ $day ] = $day_defaults;
				}
			}
		}

		return $merged;
	}

	/**
	 * Sanitizes and saves settings for a form.
	 *
	 * @param int   $form_id   Form ID.
	 * @param array $raw_input Raw POSTed array.
	 * @return array Sanitized settings.
	 */
	public static function save( $form_id, $raw_input ) {
		$form_id   = absint( $form_id );
		$defaults  = self::get_defaults();
		$raw_input = is_array( $raw_input ) ? $raw_input : array();
		$clean     = array();

		// Schedule & Hours.
		$clean['open_datetime']         = self::sanitize_datetime_local( $raw_input['open_datetime'] ?? '' );
		$clean['close_datetime']        = self::sanitize_datetime_local( $raw_input['close_datetime'] ?? '' );
		$clean['enable_business_hours'] = ! empty( $raw_input['enable_business_hours'] );

		$clean['business_hours'] = array();
		$raw_hours               = isset( $raw_input['business_hours'] ) && is_array( $raw_input['business_hours'] ) ? $raw_input['business_hours'] : array();
		for ( $day = 0; $day <= 6; $day++ ) {
			$day_data                        = isset( $raw_hours[ $day ] ) && is_array( $raw_hours[ $day ] ) ? $raw_hours[ $day ] : array();
			$clean['business_hours'][ $day ] = array(
				'enabled' => ! empty( $day_data['enabled'] ),
				'start'   => self::sanitize_time( $day_data['start'] ?? '09:00', '09:00' ),
				'end'     => self::sanitize_time( $day_data['end'] ?? '17:00', '17:00' ),
			);
		}

		$clean['holidays']        = self::sanitize_date_list( $raw_input['holidays'] ?? '' );
		$clean['lead_time_hours'] = isset( $raw_input['lead_time_hours'] ) ? absint( $raw_input['lead_time_hours'] ) : 0;

		// Limits & Quotas.
		$clean['submission_cap']         = isset( $raw_input['submission_cap'] ) ? absint( $raw_input['submission_cap'] ) : 0;
		$allowed_freq                    = array( 'none', 'daily', 'weekly', 'monthly' );
		$freq                            = isset( $raw_input['reset_frequency'] ) ? sanitize_key( $raw_input['reset_frequency'] ) : 'none';
		$clean['reset_frequency']        = in_array( $freq, $allowed_freq, true ) ? $freq : 'none';
		$clean['rate_limit_window_val']  = isset( $raw_input['rate_limit_window_val'] ) ? max( 1, absint( $raw_input['rate_limit_window_val'] ) ) : 24;
		$unit                            = isset( $raw_input['rate_limit_window_unit'] ) ? sanitize_key( $raw_input['rate_limit_window_unit'] ) : 'hours';
		$clean['rate_limit_window_unit'] = in_array( $unit, array( 'hours', 'days' ), true ) ? $unit : 'hours';
		$clean['rate_limit_ip']          = isset( $raw_input['rate_limit_ip'] ) ? absint( $raw_input['rate_limit_ip'] ) : 0;
		$clean['rate_limit_email']       = isset( $raw_input['rate_limit_email'] ) ? absint( $raw_input['rate_limit_email'] ) : 0;
		$clean['rate_limit_user']        = isset( $raw_input['rate_limit_user'] ) ? absint( $raw_input['rate_limit_user'] ) : 0;

		// Date Picker Restrictions.
		$clean['date_min_offset'] = ( isset( $raw_input['date_min_offset'] ) && '' !== trim( (string) $raw_input['date_min_offset'] ) )
			? (string) intval( $raw_input['date_min_offset'] )
			: '';
		$clean['date_max_offset'] = ( isset( $raw_input['date_max_offset'] ) && '' !== trim( (string) $raw_input['date_max_offset'] ) )
			? (string) intval( $raw_input['date_max_offset'] )
			: '';

		$disabled_weekdays = array();
		if ( isset( $raw_input['date_disabled_weekdays'] ) && is_array( $raw_input['date_disabled_weekdays'] ) ) {
			foreach ( $raw_input['date_disabled_weekdays'] as $wd ) {
				$wd_int = (int) $wd;
				if ( $wd_int >= 0 && $wd_int <= 6 ) {
					$disabled_weekdays[] = $wd_int;
				}
			}
		}
		$clean['date_disabled_weekdays'] = array_values( array_unique( $disabled_weekdays ) );
		$clean['date_disable_holidays']  = ! empty( $raw_input['date_disable_holidays'] );

		// Access & Email Rules.
		$clean['logged_in_only'] = ! empty( $raw_input['logged_in_only'] );

		$allowed_roles = array();
		if ( isset( $raw_input['allowed_roles'] ) && is_array( $raw_input['allowed_roles'] ) ) {
			foreach ( $raw_input['allowed_roles'] as $role_slug ) {
				$allowed_roles[] = sanitize_key( $role_slug );
			}
		}
		$clean['allowed_roles'] = array_values( array_filter( array_unique( $allowed_roles ) ) );

		$role_caps = array();
		if ( isset( $raw_input['role_caps'] ) && is_array( $raw_input['role_caps'] ) ) {
			foreach ( $raw_input['role_caps'] as $role_slug => $cap_val ) {
				$cap_int = absint( $cap_val );
				if ( $cap_int > 0 ) {
					$role_caps[ sanitize_key( $role_slug ) ] = $cap_int;
				}
			}
		}
		$clean['role_caps'] = $role_caps;

		$clean['email_whitelist'] = self::sanitize_domain_list( $raw_input['email_whitelist'] ?? '' );
		$clean['email_blacklist'] = self::sanitize_domain_list( $raw_input['email_blacklist'] ?? '' );

		// Overflow Behavior.
		$overflow_action             = isset( $raw_input['overflow_action'] ) ? sanitize_key( $raw_input['overflow_action'] ) : 'notice';
		$clean['overflow_action']    = in_array( $overflow_action, array( 'notice', 'redirect', 'waitlist' ), true ) ? $overflow_action : 'notice';
		$clean['closed_message']     = isset( $raw_input['closed_message'] )
			? wp_kses_post( wp_unslash( $raw_input['closed_message'] ) )
			: $defaults['closed_message'];
		$clean['redirect_url']       = isset( $raw_input['redirect_url'] ) ? esc_url_raw( trim( (string) $raw_input['redirect_url'] ) ) : '';
		$clean['waitlist_form_id']   = isset( $raw_input['waitlist_form_id'] ) ? absint( $raw_input['waitlist_form_id'] ) : 0;
		$clean['rate_limit_message'] = isset( $raw_input['rate_limit_message'] ) && '' !== trim( (string) $raw_input['rate_limit_message'] )
			? sanitize_text_field( wp_unslash( $raw_input['rate_limit_message'] ) )
			: $defaults['rate_limit_message'];

		update_post_meta( $form_id, self::META_KEY, $clean );

		if ( '' === get_post_meta( $form_id, self::LAST_RESET_META_KEY, true ) ) {
			update_post_meta( $form_id, self::LAST_RESET_META_KEY, time() );
		}

		return $clean;
	}

	/**
	 * Gets current total submission count for a form.
	 *
	 * @param int $form_id Form ID.
	 * @return int
	 */
	public static function get_submission_count( $form_id ) {
		return absint( get_post_meta( absint( $form_id ), self::COUNT_META_KEY, true ) );
	}

	/**
	 * Increments total submission count for a form.
	 *
	 * @param int $form_id Form ID.
	 * @return int New count.
	 */
	public static function increment_submission_count( $form_id ) {
		$form_id = absint( $form_id );
		$count   = self::get_submission_count( $form_id ) + 1;
		update_post_meta( $form_id, self::COUNT_META_KEY, $count );
		return $count;
	}

	/**
	 * Resets total submission count to 0 and updates last reset timestamp.
	 *
	 * @param int $form_id Form ID.
	 */
	public static function reset_submission_count( $form_id ) {
		$form_id = absint( $form_id );
		update_post_meta( $form_id, self::COUNT_META_KEY, 0 );
		update_post_meta( $form_id, self::LAST_RESET_META_KEY, time() );
	}

	/**
	 * Parses comma-separated holidays into an array of YYYY-MM-DD strings.
	 *
	 * @param string $holidays_str Comma-separated dates.
	 * @return array<string>
	 */
	public static function parse_holidays( $holidays_str ) {
		$parts = array_filter( array_map( 'trim', explode( ',', (string) $holidays_str ) ) );
		$valid = array();
		foreach ( $parts as $date_str ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_str ) ) {
				$valid[] = $date_str;
			}
		}
		return array_values( array_unique( $valid ) );
	}

	/**
	 * Parses comma/newline-separated domains into normalized lowercase domains.
	 *
	 * @param string $domains_str Raw domain list.
	 * @return array<string>
	 */
	public static function parse_domains( $domains_str ) {
		$raw   = preg_split( '/[\s,]+/', (string) $domains_str );
		$clean = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $item ) {
				$item = strtolower( ltrim( trim( $item ), '@' ) );
				if ( '' !== $item ) {
					$clean[] = $item;
				}
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * Sanitizes HTML5 datetime-local value (YYYY-MM-DDTHH:MM).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function sanitize_datetime_local( $value ) {
		$value = sanitize_text_field( (string) $value );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $value ) ) {
			return str_replace( ' ', 'T', $value );
		}
		return '';
	}

	/**
	 * Sanitizes HH:MM time string.
	 *
	 * @param string $value    Raw time.
	 * @param string $fallback Fallback time.
	 * @return string
	 */
	private static function sanitize_time( $value, $fallback = '09:00' ) {
		$value = sanitize_text_field( (string) $value );
		return preg_match( '/^(?:[01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
	}

	/**
	 * Sanitizes comma-separated YYYY-MM-DD date list.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	private static function sanitize_date_list( $value ) {
		return implode( ', ', self::parse_holidays( sanitize_text_field( (string) $value ) ) );
	}

	/**
	 * Sanitizes domain whitelist/blacklist string.
	 *
	 * @param string $value Raw string.
	 * @return string
	 */
	private static function sanitize_domain_list( $value ) {
		$domains = self::parse_domains( sanitize_textarea_field( (string) $value ) );
		return implode( ', ', $domains );
	}
}

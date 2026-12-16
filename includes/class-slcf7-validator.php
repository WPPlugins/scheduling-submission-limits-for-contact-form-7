<?php
/**
 * Core scheduling, limits, access control, and overflow enforcement for CF7.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Form availability, access, and rate-limit validator.
 */
class SLCF7_Validator {

	/**
	 * Tracks currently rendering form IDs to prevent waitlist recursion.
	 *
	 * @var array<int, bool>
	 */
	private static $rendering_stack = array();

	/**
	 * Initializes frontend/submission hooks.
	 */
	public static function init() {
		add_filter( 'wpcf7_verify_nonce', array( __CLASS__, 'maybe_enable_cf7_nonce' ), 10, 2 );
		add_filter( 'do_shortcode_tag', array( __CLASS__, 'filter_shortcode_output' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'filter_block_output' ), 10, 2 );
		add_filter( 'wpcf7_validate', array( __CLASS__, 'validate_submission_fields' ), 20, 2 );
		add_action( 'wpcf7_before_send_mail', array( __CLASS__, 'enforce_before_send_mail' ), 10, 3 );
		add_action( 'wpcf7_mail_sent', array( __CLASS__, 'record_submission' ), 10, 1 );
	}

	/**
	 * Enables CF7's REST nonce when user-aware scheduling/limit features are active
	 * so WordPress REST API preserves the logged-in user session during submission.
	 *
	 * @param bool              $is_active    Current nonce active state.
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 * @return bool
	 */
	public static function maybe_enable_cf7_nonce( $is_active, $contact_form ) {
		if ( $is_active || ! $contact_form ) {
			return $is_active;
		}

		if ( is_user_logged_in() ) {
			return true;
		}

		$settings = SLCF7_Settings::get( $contact_form->id() );
		if (
			! empty( $settings['logged_in_only'] ) ||
			! empty( $settings['allowed_roles'] ) ||
			! empty( $settings['role_caps'] ) ||
			absint( $settings['rate_limit_user'] ) > 0
		) {
			return true;
		}

		return $is_active;
	}

	/**
	 * Evaluates whether a form is currently open and accessible to the current user.
	 *
	 * @param int $form_id Form ID.
	 * @return true|WP_Error
	 */
	public static function check_form_availability( $form_id ) {
		$form_id  = absint( $form_id );
		$settings = SLCF7_Settings::get( $form_id );
		$now      = time();
		$tz       = wp_timezone();

		// 1. Global Open / Close Date & Time.
		if ( '' !== $settings['open_datetime'] ) {
			$open_dt = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $settings['open_datetime'], $tz );
			if ( $open_dt && $now < $open_dt->getTimestamp() ) {
				return new WP_Error( 'slcf7_not_open', wp_strip_all_tags( $settings['closed_message'] ) );
			}
		}

		if ( '' !== $settings['close_datetime'] ) {
			$close_dt = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $settings['close_datetime'], $tz );
			if ( $close_dt && $now > $close_dt->getTimestamp() ) {
				return new WP_Error( 'slcf7_closed', wp_strip_all_tags( $settings['closed_message'] ) );
			}
		}

		// 2. Weekly Recurring Business Hours.
		if ( ! empty( $settings['enable_business_hours'] ) ) {
			$weekday      = (int) wp_date( 'w', $now ); // 0 (Sun) - 6 (Sat).
			$current_time = wp_date( 'H:i', $now );
			$day_cfg      = isset( $settings['business_hours'][ $weekday ] ) ? $settings['business_hours'][ $weekday ] : array( 'enabled' => false );

			if ( empty( $day_cfg['enabled'] ) ) {
				return new WP_Error( 'slcf7_outside_hours', wp_strip_all_tags( $settings['closed_message'] ) );
			}

			$start = isset( $day_cfg['start'] ) ? $day_cfg['start'] : '00:00';
			$end   = isset( $day_cfg['end'] ) ? $day_cfg['end'] : '23:59';

			if ( $current_time < $start || $current_time > $end ) {
				return new WP_Error( 'slcf7_outside_hours', wp_strip_all_tags( $settings['closed_message'] ) );
			}
		}

		// 3. Holiday / Exclusion Dates.
		$holidays = SLCF7_Settings::parse_holidays( $settings['holidays'] );
		if ( ! empty( $holidays ) ) {
			$today = wp_date( 'Y-m-d', $now );
			if ( in_array( $today, $holidays, true ) ) {
				return new WP_Error( 'slcf7_holiday', wp_strip_all_tags( $settings['closed_message'] ) );
			}
		}

		// 4. Total Form Submission Cap.
		if ( absint( $settings['submission_cap'] ) > 0 ) {
			$current_count = SLCF7_Settings::get_submission_count( $form_id );
			if ( $current_count >= absint( $settings['submission_cap'] ) ) {
				return new WP_Error( 'slcf7_cap_reached', wp_strip_all_tags( $settings['closed_message'] ) );
			}
		}

		// 5. Access Control: Logged-in only, Allowed Roles, Role-specific Caps.
		$requires_login = ! empty( $settings['logged_in_only'] ) || ! empty( $settings['allowed_roles'] );
		if ( $requires_login && ! is_user_logged_in() ) {
			return new WP_Error(
				'slcf7_login_required',
				__( 'You must be logged in to submit this form.', 'scheduling-submission-limits-for-contact-form-7' )
			);
		}

		if ( is_user_logged_in() ) {
			$user       = wp_get_current_user();
			$user_roles = is_array( $user->roles ) ? $user->roles : array();

			if ( ! empty( $settings['allowed_roles'] ) ) {
				$matching = array_intersect( $user_roles, $settings['allowed_roles'] );
				if ( empty( $matching ) ) {
					return new WP_Error(
						'slcf7_role_restricted',
						__( 'Your user role does not have permission to submit this form.', 'scheduling-submission-limits-for-contact-form-7' )
					);
				}
			}

			if ( ! empty( $settings['role_caps'] ) && is_array( $settings['role_caps'] ) ) {
				$applicable_caps = array();
				foreach ( $user_roles as $role_slug ) {
					if ( isset( $settings['role_caps'][ $role_slug ] ) && absint( $settings['role_caps'][ $role_slug ] ) > 0 ) {
						$applicable_caps[] = absint( $settings['role_caps'][ $role_slug ] );
					}
				}
				if ( ! empty( $applicable_caps ) ) {
					$max_role_cap = max( $applicable_caps );
					$user_count   = SLCF7_DB::count_recent_by_user( $form_id, $user->ID );
					if ( $user_count >= $max_role_cap ) {
						return new WP_Error( 'slcf7_role_cap_reached', $settings['rate_limit_message'] );
					}
				}
			}
		}

		return true;
	}

	/**
	 * Resolves a CF7 numeric ID or 6.x hash string into a numeric post ID.
	 *
	 * @param string|int $raw_id Shortcode/block ID attribute.
	 * @return int
	 */
	private static function resolve_form_id( $raw_id ) {
		$raw_id = trim( (string) $raw_id );
		if ( '' === $raw_id ) {
			return 0;
		}
		if ( ctype_digit( $raw_id ) ) {
			return absint( $raw_id );
		}
		if ( function_exists( 'wpcf7_get_contact_form_by_hash' ) ) {
			$contact_form = wpcf7_get_contact_form_by_hash( $raw_id );
			if ( $contact_form ) {
				return (int) $contact_form->id();
			}
		}
		return 0;
	}

	/**
	 * Handles overflow behavior when rendering [contact-form-7] shortcode.
	 *
	 * @param string $output Shortcode output.
	 * @param string $tag    Shortcode tag name.
	 * @param array  $attr   Shortcode attributes.
	 * @return string
	 */
	public static function filter_shortcode_output( $output, $tag, $attr ) {
		if ( 'contact-form-7' !== $tag || empty( $attr['id'] ) ) {
			return $output;
		}

		$form_id = self::resolve_form_id( $attr['id'] );
		if ( ! $form_id || isset( self::$rendering_stack[ $form_id ] ) ) {
			return $output;
		}

		$availability = self::check_form_availability( $form_id );
		if ( true === $availability ) {
			return $output;
		}

		return self::render_overflow_output( $form_id, $availability );
	}

	/**
	 * Handles overflow behavior when rendering the CF7 Gutenberg block.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @param array  $block         Block data array.
	 * @return string
	 */
	public static function filter_block_output( $block_content, $block ) {
		if ( empty( $block['blockName'] ) || 'contact-form-7/contact-form-selector' !== $block['blockName'] ) {
			return $block_content;
		}

		$raw_id  = isset( $block['attrs']['id'] ) ? $block['attrs']['id'] : '';
		$form_id = self::resolve_form_id( $raw_id );
		if ( ! $form_id || isset( self::$rendering_stack[ $form_id ] ) ) {
			return $block_content;
		}

		$availability = self::check_form_availability( $form_id );
		if ( true === $availability ) {
			return $block_content;
		}

		return self::render_overflow_output( $form_id, $availability );
	}

	/**
	 * Renders the configured overflow output (notice, redirect, or waitlist form).
	 *
	 * @param int      $form_id      Form ID.
	 * @param WP_Error $availability Availability error object.
	 * @return string
	 */
	private static function render_overflow_output( $form_id, $availability ) {
		$settings = SLCF7_Settings::get( $form_id );
		$action   = $settings['overflow_action'];

		// (b) Redirect to custom URL.
		if ( 'redirect' === $action && ! empty( $settings['redirect_url'] ) ) {
			$url = esc_url( $settings['redirect_url'] );
			return sprintf(
				'<div class="slcf7-redirect-notice"><p>%1$s <a href="%2$s">%3$s</a></p><script>window.location.replace(%4$s);</script><noscript><meta http-equiv="refresh" content="0;url=%2$s" /></noscript></div>',
				esc_html__( 'This form is currently unavailable. Redirecting...', 'scheduling-submission-limits-for-contact-form-7' ),
				$url,
				esc_html__( 'Click here if you are not redirected.', 'scheduling-submission-limits-for-contact-form-7' ),
				wp_json_encode( $settings['redirect_url'] )
			);
		}

		// (c) Swap shortcode output to fallback Waitlist CF7 form ID.
		if ( 'waitlist' === $action && ! empty( $settings['waitlist_form_id'] ) ) {
			$waitlist_id = absint( $settings['waitlist_form_id'] );
			if ( $waitlist_id > 0 && $waitlist_id !== $form_id && ! isset( self::$rendering_stack[ $waitlist_id ] ) ) {
				self::$rendering_stack[ $form_id ] = true;
				$waitlist_html                     = do_shortcode( '[contact-form-7 id="' . $waitlist_id . '"]' );
				unset( self::$rendering_stack[ $form_id ] );
				return $waitlist_html;
			}
		}

		// (a) Custom HTML/text closed notice (default).
		$access_codes = array( 'slcf7_login_required', 'slcf7_role_restricted', 'slcf7_role_cap_reached' );
		if ( in_array( $availability->get_error_code(), $access_codes, true ) ) {
			$message = $availability->get_error_message();
		} else {
			$message = ! empty( $settings['closed_message'] )
				? $settings['closed_message']
				: $availability->get_error_message();
		}

		return sprintf(
			'<div class="slcf7-closed-notice" role="status">%s</div>',
			wp_kses_post( wpautop( $message ) )
		);
	}

	/**
	 * Validates field-level rules (email domain whitelist/blacklist, date lead time, holidays, disabled weekdays).
	 *
	 * @param WPCF7_Validation $result Validation result.
	 * @param array            $tags   Array of WPCF7_FormTag objects.
	 * @return WPCF7_Validation
	 */
	public static function validate_submission_fields( $result, $tags ) {
		$contact_form = WPCF7_ContactForm::get_current();
		if ( ! $contact_form ) {
			return $result;
		}

		$form_id  = $contact_form->id();
		$settings = SLCF7_Settings::get( $form_id );

		$whitelist = SLCF7_Settings::parse_domains( $settings['email_whitelist'] );
		$blacklist = SLCF7_Settings::parse_domains( $settings['email_blacklist'] );
		$holidays  = SLCF7_Settings::parse_holidays( $settings['holidays'] );
		$now       = time();
		$tz        = wp_timezone();

		$submission = class_exists( 'WPCF7_Submission' ) ? WPCF7_Submission::get_instance() : null;

		foreach ( $tags as $tag ) {
			$name = $tag->name;
			if ( empty( $name ) ) {
				continue;
			}

			$posted_data = $submission ? $submission->get_posted_data( $name ) : '';
			if ( is_array( $posted_data ) ) {
				$posted_data = reset( $posted_data );
			}
			$raw_val = is_scalar( $posted_data ) ? sanitize_text_field( (string) $posted_data ) : '';
			if ( '' === $raw_val ) {
				continue;
			}

			// Email domain whitelist & blacklist.
			if ( 'email' === $tag->basetype ) {
				$email = strtolower( sanitize_email( $raw_val ) );
				if ( false !== strpos( $email, '@' ) ) {
					$domain = substr( strrchr( $email, '@' ), 1 );

					if ( ! empty( $whitelist ) && ! in_array( $domain, $whitelist, true ) ) {
						$result->invalidate(
							$tag,
							sprintf(
								/* translators: %s: email domain */
								__( 'Email addresses from @%s are not permitted on this form.', 'scheduling-submission-limits-for-contact-form-7' ),
								esc_html( $domain )
							)
						);
						continue;
					}

					if ( ! empty( $blacklist ) && in_array( $domain, $blacklist, true ) ) {
						$result->invalidate(
							$tag,
							sprintf(
								/* translators: %s: email domain */
								__( 'Email addresses from @%s are blocked on this form.', 'scheduling-submission-limits-for-contact-form-7' ),
								esc_html( $domain )
							)
						);
						continue;
					}
				}
			}

			// Date field restrictions + lead time buffer.
			if ( 'date' === $tag->basetype && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_val ) ) {
				$date_obj = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $raw_val . ' 23:59:59', $tz );
				if ( ! $date_obj ) {
					continue;
				}

				// Lead time check.
				$lead_hours = absint( $settings['lead_time_hours'] );
				if ( $lead_hours > 0 ) {
					$min_ts = $now + ( $lead_hours * HOUR_IN_SECONDS );
					if ( $date_obj->getTimestamp() < $min_ts ) {
						$result->invalidate(
							$tag,
							sprintf(
								/* translators: %d: lead time hours */
								__( 'Please choose a date at least %d hours from now.', 'scheduling-submission-limits-for-contact-form-7' ),
								$lead_hours
							)
						);
						continue;
					}
				}

				// Holiday check.
				if ( ! empty( $settings['date_disable_holidays'] ) && in_array( $raw_val, $holidays, true ) ) {
					$result->invalidate(
						$tag,
						__( 'The selected date is a holiday/excluded date. Please choose another date.', 'scheduling-submission-limits-for-contact-form-7' )
					);
					continue;
				}

				// Disabled weekday check.
				if ( ! empty( $settings['date_disabled_weekdays'] ) ) {
					$selected_wd = (int) $date_obj->format( 'w' );
					if ( in_array( $selected_wd, array_map( 'intval', $settings['date_disabled_weekdays'] ), true ) ) {
						$result->invalidate(
							$tag,
							__( 'Submissions are not accepted on the selected day of the week.', 'scheduling-submission-limits-for-contact-form-7' )
						);
						continue;
					}
				}

				// Min/max offset check.
				$today_midnight = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', wp_date( 'Y-m-d', $now ) . ' 00:00:00', $tz );
				if ( $today_midnight ) {
					if ( '' !== $settings['date_min_offset'] ) {
						$min_day = $today_midnight->modify( intval( $settings['date_min_offset'] ) . ' days' );
						if ( $date_obj < $min_day ) {
							$result->invalidate( $tag, __( 'The selected date is earlier than the allowed range.', 'scheduling-submission-limits-for-contact-form-7' ) );
							continue;
						}
					}
					if ( '' !== $settings['date_max_offset'] ) {
						$max_day = $today_midnight->modify( intval( $settings['date_max_offset'] ) . ' days' )->setTime( 23, 59, 59 );
						if ( $date_obj > $max_day ) {
							$result->invalidate( $tag, __( 'The selected date is beyond the allowed range.', 'scheduling-submission-limits-for-contact-form-7' ) );
							continue;
						}
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Enforces form availability and rolling rate limits before mail is sent.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 * @param bool              $abort        Reference to abort flag.
	 * @param WPCF7_Submission  $submission   Submission instance.
	 */
	public static function enforce_before_send_mail( $contact_form, &$abort, $submission ) {
		$form_id  = $contact_form->id();
		$settings = SLCF7_Settings::get( $form_id );

		// 1. Re-check availability (schedule, hours, holidays, total cap, login/role).
		$availability = self::check_form_availability( $form_id );
		if ( is_wp_error( $availability ) ) {
			$abort = true;
			$submission->set_status( 'aborted' );
			$submission->set_response( $availability->get_error_message() );
			return;
		}

		// 2. Rolling rate limits (IP, Email, User ID).
		$window_val  = max( 1, absint( $settings['rate_limit_window_val'] ) );
		$window_secs = ( 'days' === $settings['rate_limit_window_unit'] )
			? $window_val * DAY_IN_SECONDS
			: $window_val * HOUR_IN_SECONDS;
		$since_ts    = time() - $window_secs;
		$since_mysql = wp_date( 'Y-m-d H:i:s', $since_ts );

		$posted_data = $submission->get_posted_data();

		if ( absint( $settings['rate_limit_ip'] ) > 0 ) {
			$ip_hash = SLCF7_DB::hash_ip( SLCF7_DB::get_client_ip() );
			if ( '' !== $ip_hash && SLCF7_DB::count_recent_by_ip( $form_id, $ip_hash, $since_mysql ) >= absint( $settings['rate_limit_ip'] ) ) {
				$abort = true;
				$submission->set_status( 'aborted' );
				$submission->set_response( $settings['rate_limit_message'] );
				return;
			}
		}

		if ( absint( $settings['rate_limit_email'] ) > 0 ) {
			$email = self::extract_first_email( $contact_form, $posted_data );
			if ( '' !== $email && SLCF7_DB::count_recent_by_email( $form_id, $email, $since_mysql ) >= absint( $settings['rate_limit_email'] ) ) {
				$abort = true;
				$submission->set_status( 'aborted' );
				$submission->set_response( $settings['rate_limit_message'] );
				return;
			}
		}

		if ( absint( $settings['rate_limit_user'] ) > 0 && is_user_logged_in() ) {
			$user_id = get_current_user_id();
			if ( SLCF7_DB::count_recent_by_user( $form_id, $user_id, $since_mysql ) >= absint( $settings['rate_limit_user'] ) ) {
				$abort = true;
				$submission->set_status( 'aborted' );
				$submission->set_response( $settings['rate_limit_message'] );
				return;
			}
		}
	}

	/**
	 * Increments counter and writes submission log after mail is sent.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 */
	public static function record_submission( $contact_form ) {
		$form_id    = $contact_form->id();
		$submission = WPCF7_Submission::get_instance();
		$posted     = $submission ? $submission->get_posted_data() : array();

		$ip_hash = SLCF7_DB::hash_ip( SLCF7_DB::get_client_ip() );
		$user_id = get_current_user_id();
		$email   = self::extract_first_email( $contact_form, $posted );
		$slot    = self::extract_first_slot( $contact_form, $posted );

		SLCF7_Settings::increment_submission_count( $form_id );
		SLCF7_DB::insert_log( $form_id, $user_id, $ip_hash, $email, $slot );
	}

	/**
	 * Extracts the first submitted email value from a CF7 form submission.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 * @param array             $posted_data  Posted data array.
	 * @return string
	 */
	private static function extract_first_email( $contact_form, $posted_data ) {
		$tags = $contact_form->scan_form_tags( array( 'basetype' => 'email' ) );
		foreach ( $tags as $tag ) {
			if ( ! empty( $tag->name ) && ! empty( $posted_data[ $tag->name ] ) ) {
				$val = is_array( $posted_data[ $tag->name ] ) ? reset( $posted_data[ $tag->name ] ) : $posted_data[ $tag->name ];
				return sanitize_email( (string) $val );
			}
		}
		return '';
	}

	/**
	 * Extracts the first submitted [slcf7_slot] value from a CF7 form submission.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 * @param array             $posted_data  Posted data array.
	 * @return string
	 */
	private static function extract_first_slot( $contact_form, $posted_data ) {
		$tags = $contact_form->scan_form_tags( array( 'basetype' => 'slcf7_slot' ) );
		foreach ( $tags as $tag ) {
			if ( ! empty( $tag->name ) && ! empty( $posted_data[ $tag->name ] ) ) {
				$val = is_array( $posted_data[ $tag->name ] ) ? reset( $posted_data[ $tag->name ] ) : $posted_data[ $tag->name ];
				return sanitize_text_field( (string) $val );
			}
		}
		return '';
	}
}

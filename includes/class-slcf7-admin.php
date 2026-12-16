<?php
/**
 * Admin UI: CF7 Editor Panel, AJAX Counter Reset, and Submission Log Viewer + CSV Export.
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI and settings handler.
 */
class SLCF7_Admin {

	/**
	 * Initializes admin hooks.
	 */
	public static function init() {
		add_filter( 'wpcf7_editor_panels', array( __CLASS__, 'add_editor_panel' ) );
		add_action( 'wpcf7_save_contact_form', array( __CLASS__, 'save_editor_panel' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'wp_ajax_slcf7_reset_counter', array( __CLASS__, 'ajax_reset_counter' ) );
		add_action( 'admin_menu', array( __CLASS__, 'register_logs_submenu' ), 20 );
		add_action( 'admin_post_slcf7_export_csv', array( __CLASS__, 'handle_csv_export' ) );
	}

	/**
	 * Enqueues admin CSS/JS only on CF7 editor and SLCF7 log screens.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'wpcf7' ) && false === strpos( $hook, 'slcf7' ) ) {
			return;
		}

		wp_enqueue_style(
			'slcf7-flatpickr',
			SLCF7_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.css',
			array(),
			'4.6.13'
		);

		wp_enqueue_script(
			'slcf7-flatpickr',
			SLCF7_PLUGIN_URL . 'assets/vendor/flatpickr/flatpickr.min.js',
			array(),
			'4.6.13',
			true
		);

		wp_enqueue_style(
			'slcf7-admin',
			SLCF7_PLUGIN_URL . 'assets/css/slcf7-admin.css',
			array( 'slcf7-flatpickr' ),
			SLCF7_VERSION
		);

		wp_enqueue_script(
			'slcf7-admin',
			SLCF7_PLUGIN_URL . 'assets/js/slcf7-admin.js',
			array( 'jquery', 'slcf7-flatpickr' ),
			SLCF7_VERSION,
			true
		);

		wp_localize_script(
			'slcf7-admin',
			'slcf7Admin',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( 'slcf7_admin_nonce' ),
				'resetConfirm'  => __( 'Reset the submission counter for this form to 0?', 'scheduling-submission-limits-for-contact-form-7' ),
				'resettingText' => __( 'Resetting...', 'scheduling-submission-limits-for-contact-form-7' ),
				'resetDoneText' => __( 'Counter reset to 0.', 'scheduling-submission-limits-for-contact-form-7' ),
				'errorText'     => __( 'Could not reset counter. Please try again.', 'scheduling-submission-limits-for-contact-form-7' ),
			)
		);
	}

	/**
	 * Adds the "Scheduling & Limits" panel to the CF7 form editor.
	 *
	 * @param array $panels Existing CF7 editor panels.
	 * @return array
	 */
	public static function add_editor_panel( $panels ) {
		$panels['slcf7-scheduling-limits'] = array(
			'title'    => __( 'Scheduling & Limits', 'scheduling-submission-limits-for-contact-form-7' ),
			'callback' => array( __CLASS__, 'render_editor_panel' ),
		);
		return $panels;
	}

	/**
	 * Saves per-form settings when a CF7 form is saved.
	 *
	 * @param WPCF7_ContactForm $contact_form Contact form object.
	 */
	public static function save_editor_panel( $contact_form ) {
		$form_id = $contact_form->id();
		if ( ! $form_id ) {
			return;
		}

		if ( empty( $_POST['slcf7_settings_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['slcf7_settings_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'slcf7_save_settings_' . $form_id ) ) {
			return;
		}

		if ( ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			return;
		}

		$raw_settings = isset( $_POST['slcf7'] ) && is_array( $_POST['slcf7'] )
			? map_deep( wp_unslash( $_POST['slcf7'] ), 'wp_kses_post' )
			: array();
		SLCF7_Settings::save( $form_id, $raw_settings );
	}

	/**
	 * Renders the "Scheduling & Limits" CF7 editor panel.
	 *
	 * @param WPCF7_ContactForm $post Contact form object.
	 */
	public static function render_editor_panel( $post ) {
		$form_id   = $post->id();
		$settings  = SLCF7_Settings::get( $form_id );
		$sub_count = $form_id ? SLCF7_Settings::get_submission_count( $form_id ) : 0;

		$weekdays = array(
			1 => __( 'Monday', 'scheduling-submission-limits-for-contact-form-7' ),
			2 => __( 'Tuesday', 'scheduling-submission-limits-for-contact-form-7' ),
			3 => __( 'Wednesday', 'scheduling-submission-limits-for-contact-form-7' ),
			4 => __( 'Thursday', 'scheduling-submission-limits-for-contact-form-7' ),
			5 => __( 'Friday', 'scheduling-submission-limits-for-contact-form-7' ),
			6 => __( 'Saturday', 'scheduling-submission-limits-for-contact-form-7' ),
			0 => __( 'Sunday', 'scheduling-submission-limits-for-contact-form-7' ),
		);

		$wp_roles = wp_roles();
		$roles    = $wp_roles ? $wp_roles->get_names() : array();

		$all_forms   = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
			)
		);
		$other_forms = array_filter(
			$all_forms,
			static function ( $post ) use ( $form_id ) {
				return (int) $post->ID !== (int) $form_id;
			}
		);

		wp_nonce_field( 'slcf7_save_settings_' . $form_id, 'slcf7_settings_nonce' );
		?>
		<div class="slcf7-editor-layout">
			<div class="slcf7-editor-main">
				<h2><?php esc_html_e( 'Scheduling & Submission Limits', 'scheduling-submission-limits-for-contact-form-7' ); ?></h2>
				<p class="description">
					<?php
					printf(
						/* translators: %s: current WordPress local time */
						esc_html__( 'All schedules use your WordPress site timezone (%s).', 'scheduling-submission-limits-for-contact-form-7' ),
						esc_html( wp_timezone_string() )
					);
					?>
				</p>

				<!-- Section Tabs -->
				<nav class="nav-tab-wrapper slcf7-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Scheduling & Limits Sections', 'scheduling-submission-limits-for-contact-form-7' ); ?>">
					<button type="button" class="nav-tab nav-tab-active" role="tab" aria-selected="true" data-tab="schedule"><?php esc_html_e( 'Schedule & Hours', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
					<button type="button" class="nav-tab" role="tab" aria-selected="false" data-tab="limits"><?php esc_html_e( 'Limits & Quotas', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
					<button type="button" class="nav-tab" role="tab" aria-selected="false" data-tab="datepicker"><?php esc_html_e( 'Date Picker', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
					<button type="button" class="nav-tab" role="tab" aria-selected="false" data-tab="access"><?php esc_html_e( 'Access & Email', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
					<button type="button" class="nav-tab" role="tab" aria-selected="false" data-tab="overflow"><?php esc_html_e( 'Overflow & Messages', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
				</nav>

				<!-- 1. Schedule & Business Hours -->
				<div class="slcf7-card slcf7-tab-panel is-active" data-tab="schedule" role="tabpanel">
					<h3><?php esc_html_e( '1. Schedule & Business Hours', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
					<table class="form-table slcf7-table">
						<tr>
							<th scope="row"><label for="slcf7-open-dt"><?php esc_html_e( 'Open Date & Time', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="datetime-local" id="slcf7-open-dt" name="slcf7[open_datetime]" value="<?php echo esc_attr( $settings['open_datetime'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave blank to open immediately.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-close-dt"><?php esc_html_e( 'Close Date & Time', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="datetime-local" id="slcf7-close-dt" name="slcf7[close_datetime]" value="<?php echo esc_attr( $settings['close_datetime'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Leave blank for no closing date.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Weekly Business Hours', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label class="slcf7-toggle-label">
									<input type="checkbox" id="slcf7-enable-hours" name="slcf7[enable_business_hours]" value="1" <?php checked( ! empty( $settings['enable_business_hours'] ) ); ?> />
									<?php esc_html_e( 'Only accept submissions during configured weekly hours', 'scheduling-submission-limits-for-contact-form-7' ); ?>
								</label>
								<div class="slcf7-hours-grid">
									<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
										<?php
										$day_cfg = isset( $settings['business_hours'][ $day_num ] ) ? $settings['business_hours'][ $day_num ] : array(
											'enabled' => false,
											'start'   => '09:00',
											'end'     => '17:00',
										);
										?>
										<div class="slcf7-hours-row">
											<label class="slcf7-day-check">
												<input type="checkbox" name="slcf7[business_hours][<?php echo esc_attr( $day_num ); ?>][enabled]" value="1" <?php checked( ! empty( $day_cfg['enabled'] ) ); ?> />
												<?php echo esc_html( $day_label ); ?>
											</label>
											<input type="time" name="slcf7[business_hours][<?php echo esc_attr( $day_num ); ?>][start]" value="<?php echo esc_attr( $day_cfg['start'] ); ?>" />
											<span>&ndash;</span>
											<input type="time" name="slcf7[business_hours][<?php echo esc_attr( $day_num ); ?>][end]" value="<?php echo esc_attr( $day_cfg['end'] ); ?>" />
										</div>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-holidays"><?php esc_html_e( 'Holiday / Exclusion Dates', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="text" id="slcf7-holidays" class="large-text slcf7-multi-date-picker" name="slcf7[holidays]" value="<?php echo esc_attr( $settings['holidays'] ); ?>" placeholder="2026-12-25, 2027-01-01" />
								<p class="description"><?php esc_html_e( 'Pick multiple dates or enter comma-separated YYYY-MM-DD dates.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-lead-time"><?php esc_html_e( 'Minimum Booking Lead Time', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="number" min="0" step="1" id="slcf7-lead-time" class="small-text" name="slcf7[lead_time_hours]" value="<?php echo esc_attr( $settings['lead_time_hours'] ); ?>" />
								<span><?php esc_html_e( 'hours from current time', 'scheduling-submission-limits-for-contact-form-7' ); ?></span>
								<p class="description"><?php esc_html_e( 'Blocks date field selections within X hours of the current time.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- 2. Limits & Quotas -->
				<div class="slcf7-card slcf7-tab-panel" data-tab="limits" role="tabpanel">
					<h3><?php esc_html_e( '2. Limits & Quotas', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
					<table class="form-table slcf7-table">
						<tr>
							<th scope="row"><label for="slcf7-sub-cap"><?php esc_html_e( 'Total Submission Cap', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="number" min="0" step="1" id="slcf7-sub-cap" class="small-text" name="slcf7[submission_cap]" value="<?php echo esc_attr( $settings['submission_cap'] ); ?>" />
								<span class="slcf7-counter-badge">
									<?php esc_html_e( 'Current count:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<strong id="slcf7-current-count"><?php echo esc_html( $sub_count ); ?></strong>
								</span>
								<?php if ( $form_id ) : ?>
									<button type="button" class="button button-secondary" id="slcf7-reset-counter-btn" data-form-id="<?php echo esc_attr( $form_id ); ?>">
										<?php esc_html_e( 'Reset Counter', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									</button>
									<span id="slcf7-reset-status" class="slcf7-inline-status"></span>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Set to 0 for unlimited total submissions.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-reset-freq"><?php esc_html_e( 'Automated Counter Reset', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<select id="slcf7-reset-freq" name="slcf7[reset_frequency]">
									<option value="none" <?php selected( $settings['reset_frequency'], 'none' ); ?>><?php esc_html_e( 'Never (Manual reset only)', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="daily" <?php selected( $settings['reset_frequency'], 'daily' ); ?>><?php esc_html_e( 'Daily (WP-Cron)', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="weekly" <?php selected( $settings['reset_frequency'], 'weekly' ); ?>><?php esc_html_e( 'Weekly (WP-Cron)', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="monthly" <?php selected( $settings['reset_frequency'], 'monthly' ); ?>><?php esc_html_e( 'Monthly (WP-Cron)', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Rolling Rate Limit Window', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<input type="number" min="1" step="1" class="small-text" name="slcf7[rate_limit_window_val]" value="<?php echo esc_attr( $settings['rate_limit_window_val'] ); ?>" />
								<select name="slcf7[rate_limit_window_unit]">
									<option value="hours" <?php selected( $settings['rate_limit_window_unit'], 'hours' ); ?>><?php esc_html_e( 'Hours', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="days" <?php selected( $settings['rate_limit_window_unit'], 'days' ); ?>><?php esc_html_e( 'Days', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Max Submissions per Window', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td class="slcf7-rate-inputs">
								<label>
									<?php esc_html_e( 'Per IP:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<input type="number" min="0" step="1" class="small-text" name="slcf7[rate_limit_ip]" value="<?php echo esc_attr( $settings['rate_limit_ip'] ); ?>" />
								</label>
								<label>
									<?php esc_html_e( 'Per Email:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<input type="number" min="0" step="1" class="small-text" name="slcf7[rate_limit_email]" value="<?php echo esc_attr( $settings['rate_limit_email'] ); ?>" />
								</label>
								<label>
									<?php esc_html_e( 'Per User ID:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<input type="number" min="0" step="1" class="small-text" name="slcf7[rate_limit_user]" value="<?php echo esc_attr( $settings['rate_limit_user'] ); ?>" />
								</label>
								<p class="description"><?php esc_html_e( 'Set any limit to 0 to disable that check.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- 3. Date Picker Restrictions -->
				<div class="slcf7-card slcf7-tab-panel" data-tab="datepicker" role="tabpanel">
					<h3><?php esc_html_e( '3. Date Picker Restrictions (.wpcf7-date via Flatpickr)', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
					<table class="form-table slcf7-table">
						<tr>
							<th scope="row"><?php esc_html_e( 'Date Offset Range (Days)', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label>
									<?php esc_html_e( 'Min offset:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<input type="number" step="1" class="small-text" name="slcf7[date_min_offset]" value="<?php echo esc_attr( $settings['date_min_offset'] ); ?>" placeholder="0" />
								</label>
								&nbsp;&nbsp;
								<label>
									<?php esc_html_e( 'Max offset:', 'scheduling-submission-limits-for-contact-form-7' ); ?>
									<input type="number" step="1" class="small-text" name="slcf7[date_max_offset]" value="<?php echo esc_attr( $settings['date_max_offset'] ); ?>" placeholder="30" />
								</label>
								<p class="description"><?php esc_html_e( 'Days from today (e.g. 0 = today, 1 = tomorrow, 30 = 30 days ahead). Leave blank for no limit.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Disable Weekdays', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td class="slcf7-inline-checks">
								<?php foreach ( $weekdays as $day_num => $day_label ) : ?>
									<label>
										<input type="checkbox" name="slcf7[date_disabled_weekdays][]" value="<?php echo esc_attr( $day_num ); ?>" <?php checked( in_array( (int) $day_num, array_map( 'intval', (array) $settings['date_disabled_weekdays'] ), true ) ); ?> />
										<?php echo esc_html( $day_label ); ?>
									</label>
								<?php endforeach; ?>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Disable Holiday Dates', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="slcf7[date_disable_holidays]" value="1" <?php checked( ! empty( $settings['date_disable_holidays'] ) ); ?> />
									<?php esc_html_e( 'Automatically disable configured Holiday / Exclusion dates in date pickers', 'scheduling-submission-limits-for-contact-form-7' ); ?>
								</label>
							</td>
						</tr>
					</table>
				</div>

				<!-- 4. Access Control & Email Filtering -->
				<div class="slcf7-card slcf7-tab-panel" data-tab="access" role="tabpanel">
					<h3><?php esc_html_e( '4. Access Control & Email Domain Filtering', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
					<table class="form-table slcf7-table">
						<tr>
							<th scope="row"><?php esc_html_e( 'Logged-in Users Only', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="slcf7[logged_in_only]" value="1" <?php checked( ! empty( $settings['logged_in_only'] ) ); ?> />
									<?php esc_html_e( 'Require users to be logged in to view and submit this form', 'scheduling-submission-limits-for-contact-form-7' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Allowed User Roles & Role Caps', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
							<td>
								<p class="description"><?php esc_html_e( 'Check roles to restrict access (leave all unchecked to allow any role). Optionally set a total submission cap per user for each role.', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
								<div class="slcf7-roles-grid">
									<?php foreach ( $roles as $role_slug => $role_name ) : ?>
										<?php $role_cap = isset( $settings['role_caps'][ $role_slug ] ) ? $settings['role_caps'][ $role_slug ] : ''; ?>
										<div class="slcf7-role-row">
											<label>
												<input type="checkbox" name="slcf7[allowed_roles][]" value="<?php echo esc_attr( $role_slug ); ?>" <?php checked( in_array( $role_slug, (array) $settings['allowed_roles'], true ) ); ?> />
												<?php echo esc_html( translate_user_role( $role_name ) ); ?>
											</label>
											<input type="number" min="0" step="1" class="small-text" name="slcf7[role_caps][<?php echo esc_attr( $role_slug ); ?>]" value="<?php echo esc_attr( $role_cap ); ?>" placeholder="<?php esc_attr_e( 'Cap', 'scheduling-submission-limits-for-contact-form-7' ); ?>" />
										</div>
									<?php endforeach; ?>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-email-whitelist"><?php esc_html_e( 'Email Domain Whitelist', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="text" id="slcf7-email-whitelist" class="large-text" name="slcf7[email_whitelist]" value="<?php echo esc_attr( $settings['email_whitelist'] ); ?>" placeholder="company.com, partner.org" />
								<p class="description"><?php esc_html_e( 'If set, ONLY these email domains are allowed (comma-separated).', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-email-blacklist"><?php esc_html_e( 'Email Domain Blacklist', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="text" id="slcf7-email-blacklist" class="large-text" name="slcf7[email_blacklist]" value="<?php echo esc_attr( $settings['email_blacklist'] ); ?>" placeholder="gmail.com, mailinator.com" />
								<p class="description"><?php esc_html_e( 'Block submissions from these email domains (comma-separated).', 'scheduling-submission-limits-for-contact-form-7' ); ?></p>
							</td>
						</tr>
					</table>
				</div>

				<!-- 5. Overflow Behavior & Messages -->
				<div class="slcf7-card slcf7-tab-panel" data-tab="overflow" role="tabpanel">
					<h3><?php esc_html_e( '5. Overflow Behavior (When Closed or Full)', 'scheduling-submission-limits-for-contact-form-7' ); ?></h3>
					<table class="form-table slcf7-table">
						<tr>
							<th scope="row"><label for="slcf7-overflow-action"><?php esc_html_e( 'Action When Closed / Full', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<select id="slcf7-overflow-action" name="slcf7[overflow_action]">
									<option value="notice" <?php selected( $settings['overflow_action'], 'notice' ); ?>><?php esc_html_e( 'Show Custom Closed Notice', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="redirect" <?php selected( $settings['overflow_action'], 'redirect' ); ?>><?php esc_html_e( 'Redirect to Custom URL', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<option value="waitlist" <?php selected( $settings['overflow_action'], 'waitlist' ); ?>><?php esc_html_e( 'Swap to Fallback Waitlist CF7 Form', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-closed-msg"><?php esc_html_e( 'Closed Notice (HTML/Text)', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<textarea id="slcf7-closed-msg" class="large-text" rows="3" name="slcf7[closed_message]"><?php echo esc_textarea( $settings['closed_message'] ); ?></textarea>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-redirect-url"><?php esc_html_e( 'Redirect URL', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="url" id="slcf7-redirect-url" class="large-text" name="slcf7[redirect_url]" value="<?php echo esc_attr( $settings['redirect_url'] ); ?>" placeholder="https://example.com/waitlist" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-waitlist-form"><?php esc_html_e( 'Waitlist Form Swap', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<select id="slcf7-waitlist-form" name="slcf7[waitlist_form_id]">
									<option value="0"><?php esc_html_e( '— Select a fallback CF7 form —', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
									<?php foreach ( $other_forms as $other_form ) : ?>
										<option value="<?php echo esc_attr( $other_form->ID ); ?>" <?php selected( absint( $settings['waitlist_form_id'] ), $other_form->ID ); ?>>
											<?php echo esc_html( sprintf( '%s (ID: %d)', $other_form->post_title, $other_form->ID ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="description">
									<?php esc_html_e( 'Optionally display a fallback Contact Form 7 form when this form is closed or reaches its submission cap.', 'scheduling-submission-limits-for-contact-form-7' ); ?>
								</p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="slcf7-rate-msg"><?php esc_html_e( 'Rate-Limit / Role-Cap Error Message', 'scheduling-submission-limits-for-contact-form-7' ); ?></label></th>
							<td>
								<input type="text" id="slcf7-rate-msg" class="large-text" name="slcf7[rate_limit_message]" value="<?php echo esc_attr( $settings['rate_limit_message'] ); ?>" />
							</td>
						</tr>
					</table>
				</div>
			</div>

		</div>
		<?php
	}

	/**
	 * AJAX handler to reset a form's submission counter to 0.
	 */
	public static function ajax_reset_counter() {
		check_ajax_referer( 'slcf7_admin_nonce', 'nonce' );

		$form_id = isset( $_POST['form_id'] ) ? absint( $_POST['form_id'] ) : 0;
		if ( ! $form_id || ! current_user_can( 'wpcf7_edit_contact_form', $form_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'scheduling-submission-limits-for-contact-form-7' ) ), 403 );
		}

		SLCF7_Settings::reset_submission_count( $form_id );

		wp_send_json_success(
			array(
				'count' => 0,
			)
		);
	}

	/**
	 * Registers the "Scheduling Logs" submenu under Contact Form 7.
	 */
	public static function register_logs_submenu() {
		add_submenu_page(
			'wpcf7',
			__( 'Scheduling Logs', 'scheduling-submission-limits-for-contact-form-7' ),
			__( 'Scheduling Logs', 'scheduling-submission-limits-for-contact-form-7' ),
			'wpcf7_read_contact_forms',
			'slcf7-logs',
			array( __CLASS__, 'render_logs_page' )
		);
	}

	/**
	 * Renders the lightweight submission log viewer + CSV export page.
	 */
	public static function render_logs_page() {
		if ( ! current_user_can( 'wpcf7_read_contact_forms' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'scheduling-submission-limits-for-contact-form-7' ) );
		}

		$form_id = 0;
		$search  = '';
		$paged   = 1;

		if ( isset( $_GET['_slcf7_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_slcf7_nonce'] ) ), 'slcf7_filter_logs' ) ) {
			$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
			$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
			$paged   = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		}

		$per_page = 25;
		$offset   = ( $paged - 1 ) * $per_page;

		$logs        = SLCF7_DB::get_logs(
			array(
				'form_id' => $form_id,
				'search'  => $search,
				'limit'   => $per_page,
				'offset'  => $offset,
			)
		);
		$total_logs  = SLCF7_DB::count_logs(
			array(
				'form_id' => $form_id,
				'search'  => $search,
			)
		);
		$total_pages = max( 1, (int) ceil( $total_logs / $per_page ) );

		$forms = get_posts(
			array(
				'post_type'      => 'wpcf7_contact_form',
				'post_status'    => 'any',
				'posts_per_page' => 100,
			)
		);

		$export_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'  => 'slcf7_export_csv',
					'form_id' => $form_id,
				),
				admin_url( 'admin-post.php' )
			),
			'slcf7_export_csv'
		);
		?>
		<div class="wrap slcf7-logs-wrap">
			<h1><?php esc_html_e( 'Scheduling & Submission Logs', 'scheduling-submission-limits-for-contact-form-7' ); ?></h1>

			<div class="slcf7-logs-toolbar">
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="slcf7-logs-filter">
					<input type="hidden" name="page" value="slcf7-logs" />
					<?php wp_nonce_field( 'slcf7_filter_logs', '_slcf7_nonce', false ); ?>
					<select name="form_id">
						<option value="0"><?php esc_html_e( 'All Forms', 'scheduling-submission-limits-for-contact-form-7' ); ?></option>
						<?php foreach ( $forms as $f ) : ?>
							<option value="<?php echo esc_attr( $f->ID ); ?>" <?php selected( $form_id, $f->ID ); ?>>
								<?php echo esc_html( sprintf( '%s (#%d)', $f->post_title, $f->ID ) ); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email or slot...', 'scheduling-submission-limits-for-contact-form-7' ); ?>" />
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'scheduling-submission-limits-for-contact-form-7' ); ?></button>
				</form>

				<div class="slcf7-export-box">
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-primary">
						<?php esc_html_e( 'Export CSV', 'scheduling-submission-limits-for-contact-form-7' ); ?>
					</a>
				</div>
			</div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
						<th><?php esc_html_e( 'Form ID', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
						<th><?php esc_html_e( 'Slot', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
						<th><?php esc_html_e( 'IP Hash', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
						<th><?php esc_html_e( 'Email', 'scheduling-submission-limits-for-contact-form-7' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr>
							<td colspan="5"><?php esc_html_e( 'No submission logs found.', 'scheduling-submission-limits-for-contact-form-7' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $logs as $row ) : ?>
							<tr>
								<td><?php echo esc_html( $row['created_at'] ); ?></td>
								<td>
									<?php
									$title = get_the_title( $row['form_id'] );
									echo esc_html( $title ? sprintf( '#%d — %s', $row['form_id'], $title ) : '#' . $row['form_id'] );
									?>
								</td>
								<td><?php echo '' !== $row['slot'] ? esc_html( $row['slot'] ) : '&mdash;'; ?></td>
								<td><code title="<?php echo esc_attr( $row['ip_hash'] ); ?>"><?php echo esc_html( substr( $row['ip_hash'], 0, 12 ) . ( strlen( $row['ip_hash'] ) > 12 ? '...' : '' ) ); ?></code></td>
								<td><?php echo '' !== $row['email'] ? esc_html( $row['email'] ) : '&mdash;'; ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										array(
											'paged'        => '%#%',
											'_slcf7_nonce' => wp_create_nonce( 'slcf7_filter_logs' ),
										)
									),
									'format'    => '',
									'current'   => $paged,
									'total'     => $total_pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Streams submission logs as a downloadable CSV file.
	 */
	public static function handle_csv_export() {
		if ( ! current_user_can( 'wpcf7_read_contact_forms' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'scheduling-submission-limits-for-contact-form-7' ) );
		}

		check_admin_referer( 'slcf7_export_csv' );

		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$rows    = SLCF7_DB::get_logs_for_export( $form_id );

		$filename = 'slcf7-submission-logs-' . wp_date( 'Y-m-d' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			exit;
		}

		fputcsv( $output, array( 'ID', 'Date', 'Form ID', 'User ID', 'Slot', 'IP Hash', 'Email' ) );

		foreach ( $rows as $row ) {
			fputcsv(
				$output,
				array(
					absint( $row['id'] ),
					self::escape_csv_cell( $row['created_at'] ),
					absint( $row['form_id'] ),
					absint( $row['user_id'] ),
					self::escape_csv_cell( $row['slot'] ),
					self::escape_csv_cell( $row['ip_hash'] ),
					self::escape_csv_cell( $row['email'] ),
				)
			);
		}

		exit;
	}

	/**
	 * Prevents CSV formula injection by prefixing cells starting with =, +, -, @, tab, or CR.
	 *
	 * @param string $value Raw cell value.
	 * @return string
	 */
	private static function escape_csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}
}

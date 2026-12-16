<?php
/**
 * Plugin Name:       Scheduling & Submission Limits for Contact Form 7
 * Plugin URI:        https://monirulalom.com
 * Description:       Schedule form open/close dates, set business hours, limit total or per-user submissions, and manage capacity time slots for Contact Form 7.
 * Version:           1.0.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Md Monirul Alom
 * Author URI:        https://monirulalom.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       scheduling-submission-limits-for-contact-form-7
 * Requires Plugins:  contact-form-7
 *
 * @package SLCF7
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SLCF7_VERSION', '1.0.0' );
define( 'SLCF7_PLUGIN_FILE', __FILE__ );
define( 'SLCF7_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SLCF7_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-db.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-settings.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-cron.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-slot-tag.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-validator.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-frontend.php';
require_once SLCF7_PLUGIN_DIR . 'includes/class-slcf7-admin.php';

/**
 * Plugin activation callback.
 */
function slcf7_activate() {
	SLCF7_DB::create_table();
	SLCF7_Cron::schedule();
}
register_activation_hook( __FILE__, 'slcf7_activate' );

/**
 * Plugin deactivation callback.
 */
function slcf7_deactivate() {
	SLCF7_Cron::unschedule();
}
register_deactivation_hook( __FILE__, 'slcf7_deactivate' );

/**
 * Initialize plugin after all plugins are loaded.
 */
function slcf7_init() {
	if ( ! class_exists( 'WPCF7' ) ) {
		return;
	}

	SLCF7_Cron::init();
	SLCF7_Slot_Tag::init();
	SLCF7_Validator::init();
	SLCF7_Frontend::init();

	if ( is_admin() ) {
		SLCF7_Admin::init();
	}
}
add_action( 'plugins_loaded', 'slcf7_init', 20 );

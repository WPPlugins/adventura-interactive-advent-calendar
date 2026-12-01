<?php
/**
 * Plugin Name:       Adventura – Interactive Advent Calendar
 * Plugin URI:        https://www.dimendia.de/apps.html
 * Description:        Interactive advent calendar with 24 doors: sponsor, prize, quiz, optional social step and entry form. Entries are stored and evaluated in the admin area.
 * Version:           1.4.3
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            DIMENDIA - webdesign & internetdienstleistungen
 * Author URI:        https://www.dimendia.de
 * Text Domain:       adventura-interactive-advent-calendar
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ADVK_VERSION', '1.4.3' );
define( 'ADVK_FILE', __FILE__ );
define( 'ADVK_DIR', plugin_dir_path( __FILE__ ) );
define( 'ADVK_URL', plugin_dir_url( __FILE__ ) );
define( 'ADVK_BASENAME', plugin_basename( __FILE__ ) );

require_once ADVK_DIR . 'includes/class-advk-data.php';
require_once ADVK_DIR . 'includes/class-advk-entries.php';
require_once ADVK_DIR . 'includes/class-advk-dashboard.php';
require_once ADVK_DIR . 'includes/class-advk-doors-cpt.php';
require_once ADVK_DIR . 'includes/class-advk-settings.php';
require_once ADVK_DIR . 'includes/class-advk-shortcode.php';
require_once ADVK_DIR . 'includes/class-advk-ajax.php';
require_once ADVK_DIR . 'includes/class-advk-admin-entries.php';
require_once ADVK_DIR . 'includes/class-advk-winners.php';
require_once ADVK_DIR . 'includes/class-advk-emails.php';
require_once ADVK_DIR . 'includes/class-advk-block.php';
require_once ADVK_DIR . 'includes/class-advk-privacy.php';
require_once ADVK_DIR . 'includes/class-advk-newsletter.php';
require_once ADVK_DIR . 'includes/class-advk-reminders.php';
require_once ADVK_DIR . 'includes/class-advk-upsell.php';
require_once ADVK_DIR . 'includes/class-advk-admin-ui.php';
require_once ADVK_DIR . 'includes/class-advk-doors-admin.php';
require_once ADVK_DIR . 'includes/class-advk-door-editor.php';
require_once ADVK_DIR . 'includes/class-advk-plugin.php';

/**
 * Activation: register CPT, create the entries table, seed default doors.
 */
function advk_activate() {
	ADVK_Doors_CPT::register_post_type();
	ADVK_Entries::create_table();
	ADVK_Data::seed_doors();
	update_option( 'advk_db_version', ADVK_VERSION );
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'advk_activate' );

/**
 * Deactivation: drop CPT rewrite rules.
 */
function advk_deactivate() {
	ADVK_Reminders::clear_schedule();
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'advk_deactivate' );

ADVK_Plugin::instance();

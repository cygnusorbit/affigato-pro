<?php
/**
 * Plugin Name:       Affigato Pro
 * Description:       Pro add-on for Affigato: tiered rates, lifetime and multi-level commissions, more point types and WooCommerce.
 * Version:           0.1.2
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Affigato
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       affigato-pro
 * Domain Path:       /languages
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AFFIGATO_PRO_VERSION', '0.1.2' );
define( 'AFFIGATO_PRO_FILE', __FILE__ );
define( 'AFFIGATO_PRO_DIR', plugin_dir_path( __FILE__ ) );

// Set these when the store product exists. Both can also be changed with filters.
if ( ! defined( 'AFFIGATO_PRO_STORE_URL' ) ) {
	define( 'AFFIGATO_PRO_STORE_URL', '' );
}
if ( ! defined( 'AFFIGATO_PRO_ITEM_ID' ) ) {
	define( 'AFFIGATO_PRO_ITEM_ID', 0 );
}

require_once AFFIGATO_PRO_DIR . 'includes/class-pro-license.php';
require_once AFFIGATO_PRO_DIR . 'includes/class-pro-updater.php';
require_once AFFIGATO_PRO_DIR . 'includes/class-pro-admin.php';

register_activation_hook( __FILE__, array( 'Affigato_Pro_License', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'Affigato_Pro_License', 'unschedule' ) );

/**
 * Start once core has loaded. Without core there is nothing to extend, so show a notice and stop.
 */
function affigato_pro_boot() {
	if ( ! class_exists( 'Affigato' ) ) {
		add_action(
			'admin_notices',
			function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Affigato Pro needs the free Affigato plugin to be installed and active.', 'affigato-pro' ) . '</p></div>';
				}
			}
		);
		return;
	}
	Affigato_Pro_License::init();
	Affigato_Pro_Updater::init();
	Affigato_Pro_Admin::init();

	/**
	 * Modules load here while the licence is active (valid or expired; expiry only stops
	 * updates). Each module registers its own hooks and adds its slug with the
	 * `affigato_features` filter.
	 */
	if ( Affigato_Pro_License::is_active() ) {
		do_action( 'affigato_pro_modules' );
	}
}
add_action( 'plugins_loaded', 'affigato_pro_boot', 20 );

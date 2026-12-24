<?php
/**
 * Plugin Name:       Affigato Pro
 * Description:       Pro add-on for Affigato: WooCommerce integration.
 * Version:           0.1.3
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

define( 'AFFIGATO_PRO_VERSION', '0.1.3' );
define( 'AFFIGATO_PRO_FILE', __FILE__ );
define( 'AFFIGATO_PRO_DIR', plugin_dir_path( __FILE__ ) );

// KeyLion licensing: store address, the Affigato Pro product ID in that store, and the store's public key.
define( 'AFFIGATO_PRO_KEYLION_URL', 'https://1hotdesigns.com' );
define( 'AFFIGATO_PRO_KEYLION_PRODUCT_ID', 1017 );
define( 'AFFIGATO_PRO_KEYLION_PUBLIC_KEY', 'GD8wchrIriI7eMdfHUATWQuSbT9k6a8VAkaZLxBr1Io=' );

require_once AFFIGATO_PRO_DIR . 'includes/class-pro-license.php';
require_once AFFIGATO_PRO_DIR . 'includes/class-pro-admin.php';

// Module: WooCommerce integration. Registered this early because core builds its integration list on plugins_loaded.
require_once AFFIGATO_PRO_DIR . 'includes/modules/woocommerce/class-pro-woocommerce.php';
Affigato_Pro_WooCommerce::register();

// 0.1.x scheduled a weekly licence check; KeyLion does not use it.
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( 'affigato_pro_license_check' );
	}
);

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

<?php
/**
 * Pro module: WooCommerce integration.
 *
 * Registers the WooCommerce store integration with core while the Pro licence is active.
 * The integration class itself lives in class-integration-woocommerce.php and is only loaded
 * once core's Affigato_Integration base class exists.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Pro_WooCommerce {

	const FEATURE = 'woocommerce';

	/**
	 * Called when the Pro main file loads. Core builds its integration list on plugins_loaded,
	 * before Pro boots, so the filter has to be in place this early; the licence is checked
	 * when the filter runs.
	 */
	public static function register() {
		add_filter( 'affigato_integrations', array( __CLASS__, 'add_integration' ) );
		add_filter( 'affigato_features', array( __CLASS__, 'add_feature' ) );
		add_filter( 'affigato_product_post_types', array( __CLASS__, 'add_post_type' ) );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos_support' ) );
	}

	private static function enabled() {
		return class_exists( 'Affigato_Integration' ) && class_exists( 'Affigato_Pro_License' ) && Affigato_Pro_License::is_active();
	}

	public static function add_integration( $list ) {
		if ( ! self::enabled() ) {
			return $list;
		}
		if ( ! class_exists( 'Affigato_Integration_WooCommerce' ) ) {
			require_once AFFIGATO_PRO_DIR . 'includes/modules/woocommerce/class-integration-woocommerce.php';
		}
		$list   = (array) $list;
		$list[] = new Affigato_Integration_WooCommerce();
		return $list;
	}

	public static function add_feature( $features ) {
		if ( self::enabled() ) {
			$features   = (array) $features;
			$features[] = self::FEATURE;
		}
		return $features;
	}

	/** Load the Affigato admin styles on the WooCommerce product editor. */
	public static function add_post_type( $types ) {
		if ( self::enabled() ) {
			$types[] = 'product';
		}
		return $types;
	}

	/** Orders are read and written through WooCommerce's order API, so custom order tables are safe. */
	public static function declare_hpos_support() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AFFIGATO_PRO_FILE, true );
		}
	}
}

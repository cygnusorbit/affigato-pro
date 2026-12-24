<?php
/**
 * Licence status for the rest of the plugin. KeyLion (keylion-sdk.php) does activation,
 * the periodic check and updates.
 *
 * Policy: an active or an expired licence keeps every Pro feature working; expiry only
 * stops updates and support. An unreachable store never locks a site.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Pro_License {

	public static function init() {
		add_filter( 'affigato_is_pro', array( __CLASS__, 'filter_is_pro' ) );
		if ( ! self::configured() ) {
			return;
		}
		require_once AFFIGATO_PRO_DIR . 'includes/keylion-sdk.php';
		keylion_sdk_register(
			array(
				'store_url'  => esc_url_raw( AFFIGATO_PRO_KEYLION_URL ),
				'product_id' => (int) AFFIGATO_PRO_KEYLION_PRODUCT_ID,
				'public_key' => AFFIGATO_PRO_KEYLION_PUBLIC_KEY,
				'file'       => AFFIGATO_PRO_FILE,
				'version'    => AFFIGATO_PRO_VERSION,
				'name'       => 'Affigato Pro',
				'menu'       => '', // The form lives on Affigato > Licence.
			)
		);
	}

	public static function configured() {
		return '' !== AFFIGATO_PRO_KEYLION_URL && (int) AFFIGATO_PRO_KEYLION_PRODUCT_ID > 0 && '' !== AFFIGATO_PRO_KEYLION_PUBLIC_KEY;
	}

	public static function client() {
		return function_exists( 'keylion_sdk' ) ? keylion_sdk( plugin_basename( AFFIGATO_PRO_FILE ) ) : null;
	}

	/**
	 * The state the SDK saves. Network-activated installs share the main site's licence.
	 *
	 * @return array key, status, expires (date string, 'lifetime' or empty).
	 */
	public static function data() {
		$basename = plugin_basename( AFFIGATO_PRO_FILE );
		$name     = 'keylion_sdk_' . md5( $basename );
		$network  = is_multisite() && array_key_exists( $basename, (array) get_site_option( 'active_sitewide_plugins', array() ) );
		$state    = $network ? get_blog_option( get_main_site_id(), $name, array() ) : get_option( $name, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'key'     => '',
				'status'  => 'none',
				'expires' => '',
			)
		);
	}

	public static function is_valid() {
		$d = self::data();
		return '' !== $d['key'] && 'active' === $d['status'];
	}

	public static function is_active() {
		$d = self::data();
		return '' !== $d['key'] && in_array( $d['status'], array( 'active', 'expired' ), true );
	}

	public static function filter_is_pro( $is_pro ) {
		return $is_pro || self::is_active();
	}
}

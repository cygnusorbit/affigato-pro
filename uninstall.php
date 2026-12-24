<?php
/**
 * Uninstall: only the licence record is removed. Pro data (tiers, links, extra point types)
 * belongs to the store owner and stays unless they delete it themselves.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$affigato_pro_sdk = 'keylion_sdk_' . md5( plugin_basename( __DIR__ . '/affigato-pro.php' ) );
delete_option( $affigato_pro_sdk );
delete_site_transient( $affigato_pro_sdk . '_latest' );
delete_site_transient( $affigato_pro_sdk . '_staged' );
// Left over from 0.1.x.
delete_option( 'affigato_pro_license' );
delete_transient( 'affigato_pro_version_info' );
wp_clear_scheduled_hook( 'affigato_pro_license_check' );

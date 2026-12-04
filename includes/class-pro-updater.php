<?php
/**
 * Plugin updates from our own store (EDD Software Licensing get_version).
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Pro_Updater {

	const TRANSIENT = 'affigato_pro_version_info';

	public static function init() {
		if ( ! Affigato_Pro_License::configured() ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'info' ), 10, 3 );
	}

	private static function slug() {
		return dirname( plugin_basename( AFFIGATO_PRO_FILE ) );
	}

	/**
	 * Latest release details from the store, cached for six hours.
	 *
	 * @return object|false
	 */
	private static function remote_info() {
		$cached = get_transient( self::TRANSIENT );
		if ( false !== $cached ) {
			return $cached ? $cached : false;
		}
		$data     = Affigato_Pro_License::data();
		$response = wp_remote_post(
			Affigato_Pro_License::store_url(),
			array(
				'timeout' => 15,
				'body'    => array(
					'edd_action' => 'get_version',
					'license'    => $data['key'],
					'item_id'    => Affigato_Pro_License::item_id(),
					'slug'       => self::slug(),
					'url'        => home_url(),
					'beta'       => false,
				),
			)
		);
		$body = is_wp_error( $response ) ? null : json_decode( wp_remote_retrieve_body( $response ) );
		if ( ! is_object( $body ) || empty( $body->new_version ) ) {
			set_transient( self::TRANSIENT, 0, HOUR_IN_SECONDS );
			return false;
		}
		set_transient( self::TRANSIENT, $body, 6 * HOUR_IN_SECONDS );
		return $body;
	}

	public static function inject( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$info = self::remote_info();
		if ( $info && version_compare( AFFIGATO_PRO_VERSION, (string) $info->new_version, '<' ) ) {
			$transient->response[ plugin_basename( AFFIGATO_PRO_FILE ) ] = (object) array(
				'slug'        => self::slug(),
				'plugin'      => plugin_basename( AFFIGATO_PRO_FILE ),
				'new_version' => (string) $info->new_version,
				'url'         => isset( $info->homepage ) ? esc_url_raw( (string) $info->homepage ) : '',
				'package'     => isset( $info->package ) ? esc_url_raw( (string) $info->package ) : '',
			);
		}
		return $transient;
	}

	public static function info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::slug() !== $args->slug ) {
			return $result;
		}
		$info = self::remote_info();
		if ( ! $info ) {
			return $result;
		}
		return (object) array(
			'name'          => 'Affigato Pro',
			'slug'          => self::slug(),
			'version'       => (string) $info->new_version,
			'download_link' => isset( $info->package ) ? esc_url_raw( (string) $info->package ) : '',
			'sections'      => array( 'description' => esc_html__( 'Pro add-on for Affigato.', 'affigato-pro' ) ),
		);
	}
}

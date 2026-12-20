<?php
/**
 * Licence handling against our EDD Software Licensing store.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Pro_License {

	const OPTION = 'affigato_pro_license';
	const CRON   = 'affigato_pro_license_check';

	public static function init() {
		add_filter( 'affigato_is_pro', array( __CLASS__, 'filter_is_pro' ) );
		add_action( self::CRON, array( __CLASS__, 'check' ) );
		self::schedule();
	}

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', self::CRON );
		}
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::CRON );
	}

	public static function store_url() {
		return untrailingslashit( (string) apply_filters( 'affigato_pro_store_url', AFFIGATO_PRO_STORE_URL ) );
	}

	public static function item_id() {
		return (int) apply_filters( 'affigato_pro_item_id', AFFIGATO_PRO_ITEM_ID );
	}

	public static function configured() {
		return '' !== self::store_url() && self::item_id() > 0;
	}

	/**
	 * @return array key, status, expires (timestamp, 0 = lifetime), checked.
	 */
	public static function data() {
		return wp_parse_args(
			(array) get_option( self::OPTION, array() ),
			array(
				'key'     => '',
				'status'  => 'inactive',
				'expires' => 0,
				'checked' => 0,
			)
		);
	}

	private static function save( $data ) {
		update_option( self::OPTION, $data, false );
	}

	public static function is_valid() {
		$d = self::data();
		if ( 'valid' !== $d['status'] ) {
			return false;
		}
		return 0 === (int) $d['expires'] || (int) $d['expires'] > time();
	}

	/**
	 * Pro features run while the licence was activated and not revoked. An expired
	 * licence only stops updates and support (the store refuses the update), never the features.
	 */
	public static function is_active() {
		$d = self::data();
		return in_array( $d['status'], array( 'valid', 'expired' ), true );
	}

	public static function filter_is_pro( $is_pro ) {
		return $is_pro || self::is_active();
	}

	public static function masked_key() {
		$key = (string) self::data()['key'];
		return strlen( $key ) > 8 ? substr( $key, 0, 4 ) . str_repeat( '•', 8 ) . substr( $key, -4 ) : ( '' === $key ? '' : str_repeat( '•', strlen( $key ) ) );
	}

	/**
	 * Ask the store. Returns the decoded response or a WP_Error.
	 */
	private static function remote( $action, $key ) {
		if ( ! self::configured() ) {
			return new WP_Error( 'not_configured', __( 'The licence store is not configured yet.', 'affigato-pro' ) );
		}
		$response = wp_remote_post(
			self::store_url(),
			array(
				'timeout' => 15,
				'body'    => array(
					'edd_action'  => $action,
					'license'     => $key,
					'item_id'     => self::item_id(),
					'url'         => home_url(),
					'environment' => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ) );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) || ! is_object( $body ) ) {
			return new WP_Error( 'bad_response', __( 'The licence server gave an unexpected answer. Try again later.', 'affigato-pro' ) );
		}
		return $body;
	}

	private static function expires_from( $body ) {
		if ( isset( $body->expires ) && 'lifetime' === $body->expires ) {
			return 0;
		}
		return isset( $body->expires ) ? (int) strtotime( (string) $body->expires ) : 0;
	}

	/**
	 * @return true|WP_Error
	 */
	public static function activate( $key ) {
		$key = sanitize_text_field( $key );
		if ( '' === $key ) {
			return new WP_Error( 'empty', __( 'Enter your licence key.', 'affigato-pro' ) );
		}
		$body = self::remote( 'activate_license', $key );
		if ( is_wp_error( $body ) ) {
			return $body;
		}
		$status = ( ! empty( $body->success ) && isset( $body->license ) && 'valid' === $body->license ) ? 'valid' : ( isset( $body->error ) ? sanitize_key( $body->error ) : 'invalid' );
		self::save(
			array(
				'key'     => $key,
				'status'  => $status,
				'expires' => self::expires_from( $body ),
				'checked' => time(),
			)
		);
		return 'valid' === $status ? true : new WP_Error( $status, self::message( $status ) );
	}

	/**
	 * @return true|WP_Error
	 */
	public static function deactivate() {
		$d = self::data();
		if ( '' !== $d['key'] ) {
			// Best effort: the site is released on the store, and cleared here either way.
			self::remote( 'deactivate_license', $d['key'] );
		}
		self::save( array_merge( $d, array( 'status' => 'inactive', 'expires' => 0, 'checked' => time() ) ) );
		return true;
	}

	/**
	 * Re-check against the store. A network failure keeps the last known state.
	 */
	public static function check() {
		$d = self::data();
		if ( '' === $d['key'] || 'inactive' === $d['status'] ) {
			return;
		}
		$body = self::remote( 'check_license', $d['key'] );
		if ( is_wp_error( $body ) || ! isset( $body->license ) ) {
			return;
		}
		$d['status']  = 'valid' === $body->license ? 'valid' : sanitize_key( $body->license );
		$d['expires'] = self::expires_from( $body );
		$d['checked'] = time();
		self::save( $d );
	}

	public static function message( $status ) {
		$map = array(
			'expired'             => __( 'This licence has expired. Pro keeps working; renew to get updates and support.', 'affigato-pro' ),
			'disabled'            => __( 'This licence has been disabled.', 'affigato-pro' ),
			'missing'             => __( 'That licence key was not found.', 'affigato-pro' ),
			'invalid'             => __( 'That licence key is not valid.', 'affigato-pro' ),
			'no_activations_left' => __( 'This licence has no site activations left.', 'affigato-pro' ),
			'item_name_mismatch'  => __( 'This key belongs to a different product.', 'affigato-pro' ),
			'inactive'            => __( 'The licence is not active.', 'affigato-pro' ),
		);
		return isset( $map[ $status ] ) ? $map[ $status ] : __( 'The licence could not be activated.', 'affigato-pro' );
	}
}

<?php
/**
 * Licence screen inside the Affigato admin.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Pro_Admin {

	const PAGE = 'affigato-pro-license';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 );
		add_filter( 'affigato_admin_nav', array( __CLASS__, 'nav' ) );
		add_action( 'admin_notices', array( __CLASS__, 'expired_notice' ) );
	}

	public static function menu() {
		add_submenu_page( 'affigato', __( 'Licence', 'affigato-pro' ), __( 'Licence', 'affigato-pro' ), 'manage_options', self::PAGE, array( __CLASS__, 'screen' ) );
	}

	public static function nav( $items ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: highlights the current screen.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$items[] = array(
			'slug'   => self::PAGE,
			'label'  => __( 'Licence', 'affigato-pro' ),
			'group'  => 'more',
			'icon'   => '',
			'url'    => admin_url( 'admin.php?page=' . self::PAGE ),
			'active' => self::PAGE === $page,
		);
		return $items;
	}

	public static function expired_notice() {
		$d = Affigato_Pro_License::data();
		if ( 'none' === $d['status'] || '' === $d['key'] || Affigato_Pro_License::is_valid() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			Affigato_Pro_License::is_active()
				? esc_html__( 'Your Affigato Pro licence has expired. Everything keeps working; renew to get updates and support.', 'affigato-pro' )
				: esc_html__( 'Affigato Pro is switched off because the licence is not valid. Your data is kept.', 'affigato-pro' ),
			esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ),
			esc_html__( 'Manage licence', 'affigato-pro' )
		);
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'affigato-pro' ), 403 );
		}
		$client = Affigato_Pro_License::client();
		?>
		<div class="wrap afg-admin">
			<h1><?php esc_html_e( 'Licence', 'affigato-pro' ); ?></h1>
			<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: the message comes from the SDK's own redirect. ?>
			<?php if ( ! empty( $_GET['kl_msg'] ) ) : ?>
				<div class="notice notice-<?php echo ! empty( $_GET['kl_ok'] ) ? 'success' : 'error'; ?>"><p><?php echo esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['kl_msg'] ) ) ) ); ?></p></div>
			<?php endif; ?>
			<?php // phpcs:enable ?>
			<div class="afg-card">
				<div class="afg-header"><h2><?php esc_html_e( 'Affigato Pro licence', 'affigato-pro' ); ?></h2></div>
				<?php
				if ( $client ) {
					ob_start();
					$client->form( admin_url( 'admin.php?page=' . self::PAGE ) );
					// Give the SDK form the Affigato theme classes. Its output is already escaped.
					echo str_replace( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						array( 'kl-btn--primary', 'class="kl-btn ', 'kl-input' ),
						array( 'afg-btn--primary', 'class="afg-btn ', 'afg-input' ),
						ob_get_clean()
					);
				} else {
					echo '<p class="afg-muted">' . esc_html__( 'The licence store is not configured in this build yet.', 'affigato-pro' ) . '</p>';
				}
				?>
			</div>
		</div>
		<?php
	}
}

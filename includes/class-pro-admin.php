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
		add_action( 'admin_post_affigato_pro_license', array( __CLASS__, 'handle' ) );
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
		if ( 'inactive' === $d['status'] || '' === $d['key'] || Affigato_Pro_License::is_valid() || ! current_user_can( 'manage_options' ) ) {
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

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'affigato-pro' ), 403 );
		}
		check_admin_referer( 'affigato_pro_license', 'affigato_nonce' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above.
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		// phpcs:enable
		$msg = 'saved';
		if ( 'activate' === $do ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; sanitized in activate().
			$result = Affigato_Pro_License::activate( isset( $_POST['license_key'] ) ? wp_unslash( $_POST['license_key'] ) : '' );
			$msg    = is_wp_error( $result ) ? 'error' : 'activated';
			set_transient( 'affigato_pro_license_msg_' . get_current_user_id(), is_wp_error( $result ) ? $result->get_error_message() : '', 60 );
		} elseif ( 'deactivate' === $do ) {
			Affigato_Pro_License::deactivate();
			$msg = 'deactivated';
		} elseif ( 'check' === $do ) {
			Affigato_Pro_License::check();
			$msg = 'checked';
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'afg_pro' => $msg ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function screen() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'affigato-pro' ), 403 );
		}
		$d       = Affigato_Pro_License::data();
		$valid   = Affigato_Pro_License::is_valid();
		$err_key = 'affigato_pro_license_msg_' . get_current_user_id();
		$err     = (string) get_transient( $err_key );
		delete_transient( $err_key );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice.
		$flag = isset( $_GET['afg_pro'] ) ? sanitize_key( wp_unslash( $_GET['afg_pro'] ) ) : '';
		?>
		<div class="wrap afg-admin">
			<h1><?php esc_html_e( 'Licence', 'affigato-pro' ); ?></h1>
			<?php if ( 'activated' === $flag ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Licence activated.', 'affigato-pro' ); ?></p></div>
			<?php elseif ( 'error' === $flag && '' !== $err ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $err ); ?></p></div>
			<?php endif; ?>

			<div class="afg-card">
				<div class="afg-header"><h2><?php esc_html_e( 'Affigato Pro licence', 'affigato-pro' ); ?></h2></div>
				<?php if ( ! Affigato_Pro_License::configured() ) : ?>
					<p class="afg-muted"><?php esc_html_e( 'The licence store is not configured in this build yet.', 'affigato-pro' ); ?></p>
				<?php else : ?>
					<p>
						<strong><?php esc_html_e( 'Status:', 'affigato-pro' ); ?></strong>
						<?php
						if ( $valid ) {
							echo esc_html__( 'Active', 'affigato-pro' );
							if ( (int) $d['expires'] > 0 ) {
								/* translators: %s: expiry date. */
								echo ' &middot; ' . esc_html( sprintf( __( 'renews or expires %s', 'affigato-pro' ), wp_date( get_option( 'date_format' ), (int) $d['expires'] ) ) );
							}
						} else {
							echo esc_html( Affigato_Pro_License::message( $d['status'] ) );
						}
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="affigato_pro_license" />
						<?php wp_nonce_field( 'affigato_pro_license', 'affigato_nonce' ); ?>
						<?php if ( ! $valid ) : ?>
							<div class="afg-field">
								<label class="afg-label" for="affigato_pro_key"><?php esc_html_e( 'Licence key', 'affigato-pro' ); ?></label>
								<input type="text" id="affigato_pro_key" name="license_key" class="afg-input" autocomplete="off" value="" placeholder="<?php echo esc_attr( Affigato_Pro_License::masked_key() ); ?>" />
							</div>
							<button type="submit" name="do" value="activate" class="afg-btn afg-btn--primary"><?php esc_html_e( 'Activate', 'affigato-pro' ); ?></button>
						<?php else : ?>
							<p class="afg-muted"><?php echo esc_html( Affigato_Pro_License::masked_key() ); ?></p>
							<button type="submit" name="do" value="check" class="afg-btn afg-btn--ghost"><?php esc_html_e( 'Check now', 'affigato-pro' ); ?></button>
							<button type="submit" name="do" value="deactivate" class="afg-btn afg-btn--ghost"><?php esc_html_e( 'Deactivate on this site', 'affigato-pro' ); ?></button>
						<?php endif; ?>
					</form>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}

<?php
/**
 * WooCommerce store integration: attribution, commissions, refunds, coupons and cart auto-apply.
 * Mirrors the Easy Digital Downloads integration in core.
 *
 * @package Affigato_Pro
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Affigato_Integration_WooCommerce extends Affigato_Integration {

	const META_AFFILIATE = '_affigato_affiliate_id';

	public function get_slug() {
		return 'woocommerce';
	}

	public function get_name() {
		return 'WooCommerce';
	}

	public function is_active() {
		return class_exists( 'WooCommerce' );
	}

	public function init() {
		// Remember the affiliate while the order is created (the cookie is only available then).
		add_action( 'woocommerce_checkout_create_order', array( $this, 'store_affiliate' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( $this, 'store_affiliate' ), 10, 1 );

		// Create the referral once the order is paid.
		add_action( 'woocommerce_order_status_processing', array( $this, 'on_paid' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( $this, 'on_paid' ), 10, 1 );

		// Reverse or reject it when the order is refunded, cancelled or fails.
		add_action( 'woocommerce_order_status_refunded', array( $this, 'on_refunded' ), 10, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_voided' ), 10, 1 );
		add_action( 'woocommerce_order_status_failed', array( $this, 'on_voided' ), 10, 1 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_partial_refund' ), 20, 2 );

		// Per-product commission settings.
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_product', array( $this, 'save_meta_box' ), 10, 1 );
	}

	/* ---------------------------------------------------------------- */
	/* Order tracking                                                   */
	/* ---------------------------------------------------------------- */

	public function store_affiliate( $order ) {
		$aff_id = Affigato_Tracking::current_affiliate_id();
		if ( ! $aff_id || ! $order instanceof WC_Order ) {
			return;
		}
		if ( $order->get_meta( self::META_AFFILIATE ) ) {
			return;
		}
		$order->update_meta_data( self::META_AFFILIATE, $aff_id );
		if ( $order->get_id() ) {
			$order->save();
		}
	}

	public function on_paid( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			return;
		}

		// 1) An affiliate coupon used at checkout wins.
		$aff_id = 0;
		foreach ( $order->get_coupon_codes() as $code ) {
			$aff = Affigato_Affiliates::get_by_coupon( $code, $this->get_slug() );
			if ( $aff ) {
				$aff_id = (int) $aff->id;
				break;
			}
		}
		// 2) Otherwise the referral cookie captured when the order was created.
		if ( ! $aff_id ) {
			$aff_id = absint( $order->get_meta( self::META_AFFILIATE ) );
		}
		if ( ! $aff_id ) {
			return;
		}

		$items = array();
		foreach ( $order->get_items() as $line ) {
			$items[] = array(
				'product_id' => (int) $line->get_product_id(),
				'amount'     => max( 0, (float) $line->get_total() ),
				'quantity'   => max( 1, (int) $line->get_quantity() ),
			);
		}

		Affigato_Referral_Service::record(
			array(
				'affiliate_id' => $aff_id,
				'context'      => $this->get_slug(),
				'order_id'     => (int) $order->get_id(),
				'items'        => $items,
				'email'        => (string) $order->get_billing_email(),
				'user_id'      => (int) $order->get_customer_id(),
				'currency'     => (string) $order->get_currency(),
				/* translators: %s: order number. */
				'description'  => sprintf( __( 'WooCommerce order #%s', 'affigato-pro' ), $order->get_order_number() ),
			)
		);
	}

	public function on_refunded( $order_id ) {
		Affigato_Referral_Service::reverse( $this->get_slug(), (int) $order_id );
	}

	public function on_voided( $order_id ) {
		Affigato_Referral_Service::void_order( $this->get_slug(), (int) $order_id );
	}

	/**
	 * A refund was created. Scale the commission down for a partial refund.
	 */
	public function on_partial_refund( $order_id, $refund_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		// Only commissionable lines count, so refunding an excluded product changes nothing.
		$original = $this->commissionable_total( $order );
		$refunded = 0.0;
		foreach ( $order->get_refunds() as $refund ) {
			if ( $refund->get_items() ) {
				$refunded += $this->commissionable_total( $refund );
			} elseif ( ! $refund->get_items( array( 'shipping', 'fee' ) ) ) {
				// Amount-only refund (no lines picked): take it off the sale as entered.
				$refunded += abs( (float) $refund->get_total() );
			}
		}
		Affigato_Referral_Service::adjust_for_refund( $this->get_slug(), (int) $order_id, $original, $refunded );
	}

	/** Net line total (no tax or shipping) of the products that earn commission. */
	private function commissionable_total( $order ) {
		$total = 0.0;
		foreach ( $order->get_items() as $line ) {
			if ( '1' === (string) get_post_meta( (int) $line->get_product_id(), Affigato_Commissions::META_EXCLUDE, true ) ) {
				continue;
			}
			$total += abs( (float) $line->get_total() );
		}
		return $total;
	}

	/* ---------------------------------------------------------------- */
	/* Coupons and cart                                                 */
	/* ---------------------------------------------------------------- */

	public function list_coupons() {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $p ) {
			$code = (string) $p->post_title;
			if ( '' !== $code ) {
				$out[ $code ] = $code;
			}
		}
		return $out;
	}

	public function cart_has_items() {
		return function_exists( 'WC' ) && WC()->cart && ! WC()->cart->is_empty();
	}

	public function cart_has_coupon() {
		return function_exists( 'WC' ) && WC()->cart && (bool) WC()->cart->get_applied_coupons();
	}

	public function apply_coupon( $code ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		return (bool) WC()->cart->apply_coupon( wc_format_coupon_code( $code ) );
	}

	/* ---------------------------------------------------------------- */
	/* Product meta box                                                 */
	/* ---------------------------------------------------------------- */

	public function add_meta_box() {
		add_meta_box( 'affigato_product', __( 'Affigato commission', 'affigato-pro' ), array( $this, 'render_meta_box' ), 'product', 'side', 'default' );
	}

	public function render_meta_box( $post ) {
		wp_nonce_field( 'affigato_product', 'affigato_product_nonce' );
		$exclude = '1' === (string) get_post_meta( $post->ID, Affigato_Commissions::META_EXCLUDE, true );
		$type    = get_post_meta( $post->ID, Affigato_Commissions::META_TYPE, true );
		$rate    = get_post_meta( $post->ID, Affigato_Commissions::META_RATE, true );
		?>
		<div class="afg-admin">
			<?php Affigato_UI::toggle( 'affigato_exclude', $exclude, __( 'Exclude from commissions', 'affigato-pro' ), __( 'No commission on this product.', 'affigato-pro' ) ); ?>
			<div class="afg-field">
				<label class="afg-label" for="affigato_rate_type"><?php esc_html_e( 'Rate type', 'affigato-pro' ); ?></label>
				<select id="affigato_rate_type" name="affigato_rate_type">
					<option value="percentage" <?php selected( $type, 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'affigato-pro' ); ?></option>
					<option value="flat" <?php selected( $type, 'flat' ); ?>><?php esc_html_e( 'Flat amount', 'affigato-pro' ); ?></option>
				</select>
			</div>
			<div class="afg-field">
				<label class="afg-label" for="affigato_rate"><?php esc_html_e( 'Rate', 'affigato-pro' ); ?></label>
				<input type="number" step="0.01" min="0" id="affigato_rate" name="affigato_rate" value="<?php echo esc_attr( $rate ); ?>" />
				<span class="afg-hint"><?php esc_html_e( 'Leave empty to use the default rate.', 'affigato-pro' ); ?></span>
			</div>
		</div>
		<?php
	}

	public function save_meta_box( $post_id ) {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['affigato_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['affigato_product_nonce'] ) ), 'affigato_product' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		update_post_meta( $post_id, Affigato_Commissions::META_EXCLUDE, empty( $_POST['affigato_exclude'] ) ? '0' : '1' );

		$type = isset( $_POST['affigato_rate_type'] ) ? sanitize_key( wp_unslash( $_POST['affigato_rate_type'] ) ) : 'percentage';
		update_post_meta( $post_id, Affigato_Commissions::META_TYPE, 'flat' === $type ? 'flat' : 'percentage' );

		$rate = isset( $_POST['affigato_rate'] ) ? sanitize_text_field( wp_unslash( $_POST['affigato_rate'] ) ) : '';
		if ( '' === $rate ) {
			delete_post_meta( $post_id, Affigato_Commissions::META_RATE );
		} else {
			update_post_meta( $post_id, Affigato_Commissions::META_RATE, (string) max( 0, (float) $rate ) );
		}
	}
}

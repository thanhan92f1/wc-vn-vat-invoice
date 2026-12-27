<?php
/**
 * "VAT invoice" box on the admin order screen.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Admin;

use WC_Order;
use WP_Post;
use WcVnVatInvoice\Fields;
use WcVnVatInvoice\InvoiceDetails;
use WcVnVatInvoice\OrderStore;

/**
 * Shows the details in an editable meta box on both order screens (HPOS and
 * posts) and saves them with the order.
 *
 * The shop manager is trusted: invalid values are saved anyway (the customer
 * may have sent a correction by phone), but the box warns about them.
 */
final class OrderEditor {

	/** Name of the posted fields array. */
	public const INPUT = 'vn_vat_invoice';

	/** Nonce action and field name. */
	private const NONCE = 'wc_vn_vat_invoice_save';

	/**
	 * Hooks into the order edit screen.
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( self::class, 'save' ), 20 );
	}

	/**
	 * Screen ID of the order edit screen (HPOS or posts).
	 */
	public static function screen_id(): string {
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			return (string) wc_get_page_screen_id( 'shop-order' );
		}

		return 'shop_order';
	}

	/**
	 * Registers the meta box.
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'wc-vn-vat-invoice',
			Fields::heading(),
			array( self::class, 'render' ),
			self::screen_id(),
			'normal',
			'default'
		);
	}

	/**
	 * Prints the box.
	 *
	 * @param WC_Order|WP_Post|mixed $post_or_order Order (HPOS) or post (posts storage).
	 */
	public static function render( $post_or_order ): void {
		$order = $post_or_order instanceof WP_Post ? wc_get_order( $post_or_order->ID ) : $post_or_order;
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$details = OrderStore::get( $order );
		$values  = $details->to_array();
		$labels  = Fields::labels();
		$errors  = $details->validate();

		wp_nonce_field( self::NONCE, self::NONCE );
		echo '<p><label><input type="checkbox" name="' . esc_attr( self::INPUT ) . '[requested]" value="1"' . checked( $details->requested, true, false ) . '> ';
		echo esc_html__( 'The customer requested a VAT invoice', 'wc-vn-vat-invoice' ) . '</label></p>';

		echo '<table class="form-table vn-vat-invoice-admin"><tbody>';
		foreach ( InvoiceDetails::FIELDS as $field ) {
			$id = 'vn-vat-invoice-' . $field;
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $labels[ $field ] ) . '</label></th><td>';
			if ( 'buyer_type' === $field ) {
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( self::INPUT ) . '[buyer_type]">';
				echo '<option value="">' . esc_html__( '(not set)', 'wc-vn-vat-invoice' ) . '</option>';
				foreach ( Fields::buyer_types() as $value => $label ) {
					echo '<option value="' . esc_attr( $value ) . '"' . selected( $values['buyer_type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select>';
			} else {
				$type = 'email' === $field ? 'email' : 'text';
				echo '<input type="' . esc_attr( $type ) . '" class="large-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::INPUT . '[' . $field . ']' ) . '" value="' . esc_attr( (string) $values[ $field ] ) . '">';
			}
			if ( isset( $errors[ $field ] ) ) {
				echo '<p class="description" style="color: #b32d2e;">' . esc_html( Fields::error_message( $errors[ $field ] ) ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Saves the box (WooCommerce has checked its own nonce and the capability).
	 *
	 * @param mixed $order_id Order ID.
	 */
	public static function save( $order_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$order = wc_get_order( is_numeric( $order_id ) ? (int) $order_id : 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$posted = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] ) ? wp_unslash( $_POST[ self::INPUT ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by map_deep() below.
		$posted = map_deep( $posted, 'sanitize_text_field' );
		$posted = is_array( $posted ) ? $posted : array();

		self::apply( $order, $posted );
		$order->save();
	}

	/**
	 * Applies posted box values to an order (not saved) and adds an order
	 * note when they changed.
	 *
	 * @param WC_Order             $order  Order.
	 * @param array<string, mixed> $posted Sanitised values keyed like InvoiceDetails::from_array().
	 */
	public static function apply( WC_Order $order, array $posted ): void {
		$before = OrderStore::get( $order );
		$after  = InvoiceDetails::from_array( $posted );
		if ( ( ! $before->requested && ! $after->requested ) || $before->to_array() === $after->to_array() ) {
			return;
		}
		OrderStore::set( $order, $after );
		$order->add_order_note(
			$after->requested
				? __( 'VAT invoice details updated.', 'wc-vn-vat-invoice' )
				: __( 'VAT invoice request removed.', 'wc-vn-vat-invoice' ),
			0,
			true
		);
	}
}

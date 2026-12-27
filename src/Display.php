<?php
/**
 * Shows the invoice details to customers: order pages and e-mails.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

use WC_Order;

/**
 * Renders the details on the order received page, in My Account > Orders and
 * in order e-mails, so the customer can check what will be printed.
 */
final class Display {

	/**
	 * IDs of the orders already rendered on this page (the classic and the
	 * block order confirmation fire different hooks).
	 *
	 * @var array<int, true>
	 */
	private static array $rendered = array();

	/**
	 * Hooks into the order templates and e-mails.
	 */
	public static function register(): void {
		add_action( 'woocommerce_order_details_after_order_table', array( self::class, 'order_details' ), 15 );
		add_action( 'woocommerce_thankyou', array( self::class, 'thankyou' ), 20 );
		add_action( 'woocommerce_email_after_order_table', array( self::class, 'email' ), 15, 4 );
	}

	/**
	 * Label => value pairs to show, without empty values.
	 *
	 * @param InvoiceDetails $details Details.
	 * @return array<string, string>
	 */
	public static function rows( InvoiceDetails $details ): array {
		$values               = $details->to_array();
		$values['buyer_type'] = '' === $details->buyer_type ? '' : Fields::buyer_type_name( $details->buyer_type );
		$rows                 = array();
		foreach ( InvoiceDetails::FIELDS as $field ) {
			if ( '' !== $values[ $field ] ) {
				$rows[ Fields::label( $field ) ] = $values[ $field ];
			}
		}

		return $rows;
	}

	/**
	 * The details as an HTML section for order pages.
	 *
	 * @param InvoiceDetails $details Details.
	 */
	public static function html( InvoiceDetails $details ): string {
		$out  = '<section class="woocommerce-vn-vat-invoice">';
		$out .= '<h2 class="woocommerce-column__title">' . esc_html( Fields::heading() ) . '</h2>';
		$out .= '<table class="woocommerce-table shop_table vn-vat-invoice-details"><tbody>';
		foreach ( self::rows( $details ) as $label => $value ) {
			$out .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
		}
		$out .= '</tbody></table></section>';

		return $out;
	}

	/**
	 * The details as an HTML block for e-mails (WooCommerce styles ".td" cells).
	 *
	 * @param InvoiceDetails $details Details.
	 */
	public static function email_html( InvoiceDetails $details ): string {
		$out  = '<h2>' . esc_html( Fields::heading() ) . '</h2>';
		$out .= '<table class="td" cellspacing="0" cellpadding="6" border="1" style="width: 100%; margin-bottom: 40px;"><tbody>';
		foreach ( self::rows( $details ) as $label => $value ) {
			$out .= '<tr><th class="td" scope="row" style="text-align: left;">' . esc_html( $label ) . '</th>';
			$out .= '<td class="td" style="text-align: left;">' . esc_html( $value ) . '</td></tr>';
		}
		$out .= '</tbody></table>';

		return $out;
	}

	/**
	 * The details as plain text for plain e-mails.
	 *
	 * @param InvoiceDetails $details Details.
	 */
	public static function plain( InvoiceDetails $details ): string {
		$heading = Fields::heading();
		$out     = "\n" . mb_strtoupper( $heading ) . "\n\n";
		foreach ( self::rows( $details ) as $label => $value ) {
			$out .= $label . ': ' . $value . "\n";
		}

		return $out . "\n";
	}

	/**
	 * Order details table (order received page and My Account > View order).
	 *
	 * @param mixed $order Order.
	 */
	public static function order_details( $order ): void {
		if ( $order instanceof WC_Order ) {
			self::render_once( $order );
		}
	}

	/**
	 * Order received page; covers the block order confirmation template,
	 * which does not print the classic order details table.
	 *
	 * @param mixed $order_id Order ID.
	 */
	public static function thankyou( $order_id ): void {
		$order = wc_get_order( is_numeric( $order_id ) ? (int) $order_id : 0 );
		if ( $order instanceof WC_Order ) {
			self::render_once( $order );
		}
	}

	/**
	 * Order e-mails, to the customer and to the shop.
	 *
	 * @param mixed $order         Order.
	 * @param mixed $sent_to_admin Whether the e-mail goes to the shop.
	 * @param mixed $plain_text    Whether the e-mail is plain text.
	 * @param mixed $email         E-mail object.
	 */
	public static function email( $order, $sent_to_admin = false, $plain_text = false, $email = null ): void {
		unset( $sent_to_admin, $email );
		if ( ! $order instanceof WC_Order || ! OrderStore::is_requested( $order ) ) {
			return;
		}
		$details = OrderStore::get( $order );
		if ( $plain_text ) {
			echo esc_html( wp_strip_all_tags( self::plain( $details ) ) );
			return;
		}
		echo wp_kses_post( self::email_html( $details ) );
	}

	/**
	 * Prints the section once per order and page.
	 *
	 * @param WC_Order $order Order.
	 */
	private static function render_once( WC_Order $order ): void {
		$id = $order->get_id();
		if ( isset( self::$rendered[ $id ] ) || ! OrderStore::is_requested( $order ) ) {
			return;
		}
		self::$rendered[ $id ] = true;
		echo wp_kses_post( self::html( OrderStore::get( $order ) ) );
	}

	/**
	 * Forgets which orders were rendered (for tests).
	 */
	public static function reset(): void {
		self::$rendered = array();
	}
}

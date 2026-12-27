<?php
/**
 * Shared fixtures for the integration tests.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WC_Order;
use WC_Product_Simple;
use WcVnVatInvoice\InvoiceDetails;

/**
 * Base class with order and invoice fixtures.
 */
abstract class TestCase extends \WP_UnitTestCase {

	/**
	 * Values of a valid company request.
	 *
	 * @var array<string, mixed>
	 */
	protected const VALID = array(
		'requested'  => true,
		'buyer_type' => InvoiceDetails::BUYER_COMPANY,
		'company'    => 'Công ty TNHH Ví Dụ',
		'tax_code'   => '0100112437',
		'address'    => '1 Đường Thử, Quận 1, TP. Hồ Chí Minh',
		'email'      => 'ketoan@example.com',
		'unit_code'  => '',
	);

	/**
	 * Valid details with overrides.
	 *
	 * @param array<string, mixed> $overrides Values to change.
	 */
	protected function details( array $overrides = array() ): InvoiceDetails {
		return InvoiceDetails::from_array( $overrides + self::VALID );
	}

	/**
	 * A saved order: 2 x 150,000 VND.
	 *
	 * @param string $status Order status.
	 */
	protected function create_order( string $status = 'processing' ): WC_Order {
		$product = new WC_Product_Simple();
		$product->set_name( 'Áo dài' );
		$product->set_regular_price( '150000' );
		$product->save();

		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );
		$order->add_product( $product, 2 );
		$order->set_currency( 'VND' );
		$order->set_billing_first_name( 'Lan' );
		$order->set_billing_last_name( 'Nguyễn' );
		$order->set_billing_email( 'customer@example.com' );
		$order->set_billing_phone( '0900000000' );
		$order->set_payment_method_title( 'Cash on delivery' );
		$order->calculate_totals( false );
		$order->set_status( $status );
		$order->save();

		return $order;
	}

	/**
	 * Reloads an order from the database.
	 *
	 * @param WC_Order $order Order.
	 */
	protected function reload( WC_Order $order ): WC_Order {
		$fresh = wc_get_order( $order->get_id() );
		$this->assertInstanceOf( WC_Order::class, $fresh );

		return $fresh;
	}
}

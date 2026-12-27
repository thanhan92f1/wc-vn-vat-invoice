<?php
/**
 * Tests for Display.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WC_Email;
use WC_Order;
use WcVnVatInvoice\Display;
use WcVnVatInvoice\OrderStore;

/**
 * Order pages and e-mails.
 */
final class DisplayTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		Display::reset();
	}

	/**
	 * An order with an invoice request.
	 */
	private function requested_order(): WC_Order {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details( array( 'company' => 'Công ty <b>A</b> & Co' ) ) );
		$order->save();

		return $order;
	}

	public function test_rows_use_labels_and_skip_empty_values(): void {
		$rows = Display::rows( $this->details() );
		$this->assertSame( 'Company or organisation', $rows['Buyer type'] );
		$this->assertSame( '0100112437', $rows['Tax code'] );
		$this->assertArrayNotHasKey( 'Budget-related unit code', $rows );
	}

	public function test_order_details_are_printed_once_and_escaped(): void {
		$order = $this->requested_order();

		ob_start();
		do_action( 'woocommerce_order_details_after_order_table', $order );
		do_action( 'woocommerce_thankyou', $order->get_id() );
		$html = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $html, 'woocommerce-vn-vat-invoice' ) );
		$this->assertStringContainsString( 'VAT invoice details', $html );
		$this->assertStringContainsString( 'Công ty &lt;b&gt;A&lt;/b&gt; &amp; Co', $html );
		$this->assertStringContainsString( 'ketoan@example.com', $html );
	}

	public function test_thankyou_hook_alone_prints_the_details(): void {
		$order = $this->requested_order();

		ob_start();
		Display::thankyou( $order->get_id() );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '0100112437', $html );
	}

	public function test_nothing_is_printed_without_a_request(): void {
		$order = $this->create_order();

		ob_start();
		Display::order_details( $order );
		Display::thankyou( $order->get_id() );
		Display::email( $order, false, false );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_html_and_plain_e_mail_parts(): void {
		$order = $this->requested_order();

		ob_start();
		Display::email( $order, false, false );
		$html = (string) ob_get_clean();
		$this->assertStringContainsString( '<h2>VAT invoice details</h2>', $html );
		$this->assertStringContainsString( 'class="td"', $html );
		$this->assertStringContainsString( '0100112437', $html );

		ob_start();
		Display::email( $order, true, true );
		$plain = (string) ob_get_clean();
		$this->assertStringContainsString( 'VAT INVOICE DETAILS', $plain );
		$this->assertStringContainsString( 'Tax code: 0100112437', $plain );
		$this->assertStringNotContainsString( '<', $plain );
	}

	public function test_customer_and_admin_order_e_mails_include_the_details(): void {
		$order  = $this->requested_order();
		$emails = WC()->mailer()->get_emails();

		foreach ( array( 'WC_Email_Customer_Processing_Order', 'WC_Email_New_Order' ) as $class ) {
			$email = $emails[ $class ];
			$this->assertInstanceOf( WC_Email::class, $email );
			$email->object = $order;

			$html = $email->get_content_html();
			$this->assertStringContainsString( 'VAT invoice details', $html, $class );
			$this->assertStringContainsString( '0100112437', $html, $class );

			$plain = $email->get_content_plain();
			$this->assertStringContainsString( 'Tax code: 0100112437', $plain, $class );
		}
	}
}

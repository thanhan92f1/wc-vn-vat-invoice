<?php
/**
 * Tests for the admin order screen and order list.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WcVnVatInvoice\Admin\OrderEditor;
use WcVnVatInvoice\Admin\OrderList;
use WcVnVatInvoice\OrderQuery;
use WcVnVatInvoice\OrderStore;

/**
 * Editing on the order screen, list column and filter.
 */
final class AdminTest extends TestCase {

	public function tear_down(): void {
		unset( $_POST['wc_vn_vat_invoice_save'], $_POST['vn_vat_invoice'], $_GET['vn_vat_invoice'] );
		parent::tear_down();
	}

	/**
	 * Notes of an order, newest first.
	 *
	 * @param int $order_id Order ID.
	 * @return list<string>
	 */
	private function notes( int $order_id ): array {
		return array_values( array_map( static fn( $note ) => (string) $note->content, wc_get_order_notes( array( 'order_id' => $order_id ) ) ) );
	}

	public function test_apply_updates_the_details_and_adds_a_note(): void {
		$order = $this->create_order();
		OrderEditor::apply( $order, self::VALID );
		$order->save();

		$fresh = $this->reload( $order );
		$this->assertSame( '0100112437', OrderStore::get( $fresh )->tax_code );
		$this->assertContains( 'VAT invoice details updated.', $this->notes( $order->get_id() ) );
	}

	public function test_apply_without_changes_adds_no_note(): void {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details() );
		$order->save();

		OrderEditor::apply( $order, self::VALID );
		$this->assertNotContains( 'VAT invoice details updated.', $this->notes( $order->get_id() ) );

		// Fields typed without ticking the request box do nothing either.
		$plain = $this->create_order();
		OrderEditor::apply( $plain, array( 'requested' => '' ) + self::VALID );
		$this->assertFalse( OrderStore::is_requested( $plain ) );
		$this->assertNotContains( 'VAT invoice details updated.', $this->notes( $plain->get_id() ) );
		$this->assertNotContains( 'VAT invoice request removed.', $this->notes( $plain->get_id() ) );
	}

	public function test_unticking_removes_the_request(): void {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details() );
		$order->save();

		OrderEditor::apply( $order, array( 'requested' => '' ) + self::VALID );
		$order->save();

		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );
		$this->assertContains( 'VAT invoice request removed.', $this->notes( $order->get_id() ) );
	}

	public function test_save_reads_the_posted_box(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$order = $this->create_order();

		$_POST['wc_vn_vat_invoice_save'] = wp_create_nonce( 'wc_vn_vat_invoice_save' );
		$_POST['vn_vat_invoice']         = array(
			'requested'  => '1',
			'buyer_type' => 'individual',
			'company'    => 'Trần Thị B',
			'tax_code'   => '',
			'address'    => '3 Đường Thử, Đà Nẵng',
			'email'      => 'b@example.com',
		);
		OrderEditor::save( $order->get_id() );

		$details = OrderStore::get( $this->reload( $order ) );
		$this->assertTrue( $details->requested );
		$this->assertSame( 'individual', $details->buyer_type );
		$this->assertSame( 'Trần Thị B', $details->company );
	}

	public function test_save_requires_the_nonce_and_capability(): void {
		$order                   = $this->create_order();
		$_POST['vn_vat_invoice'] = self::VALID;

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_POST['wc_vn_vat_invoice_save'] = 'invalid';
		OrderEditor::save( $order->get_id() );
		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$_POST['wc_vn_vat_invoice_save'] = wp_create_nonce( 'wc_vn_vat_invoice_save' );
		OrderEditor::save( $order->get_id() );
		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );
	}

	public function test_meta_box_shows_values_and_warnings(): void {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details( array( 'tax_code' => '0100112438' ) ) );
		$order->save();

		ob_start();
		OrderEditor::render( $order );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'name="vn_vat_invoice[requested]" value="1" checked', $html );
		$this->assertStringContainsString( 'value="0100112438"', $html );
		$this->assertStringContainsString( 'The tax code is not valid: please check the digits.', $html );
		$this->assertStringContainsString( '<option value="company" selected', $html );
	}

	public function test_column_is_added_before_the_total(): void {
		$columns = OrderList::add_column(
			array(
				'cb'           => '',
				'order_number' => 'Order',
				'order_total'  => 'Total',
			)
		);
		$this->assertSame( array( 'cb', 'order_number', 'vn_vat_invoice', 'order_total' ), array_keys( $columns ) );
		$this->assertSame( array( 'a', 'vn_vat_invoice' ), array_keys( OrderList::add_column( array( 'a' => 'A' ) ) ) );
	}

	public function test_column_cell(): void {
		$order = $this->create_order();
		$this->assertStringContainsString( 'No invoice requested', OrderList::cell( $order ) );

		OrderStore::set( $order, $this->details() );
		$cell = OrderList::cell( $order );
		$this->assertStringContainsString( '<strong>Công ty TNHH Ví Dụ</strong>', $cell );
		$this->assertStringContainsString( 'Tax code: 0100112437', $cell );

		ob_start();
		OrderList::render_column( 'vn_vat_invoice', $order );
		OrderList::render_column( 'order_total', $order );
		$this->assertSame( $cell, ob_get_clean() );
	}

	public function test_filter_selects_orders_with_or_without_a_request(): void {
		$with = $this->create_order();
		OrderStore::set( $with, $this->details() );
		$with->save();
		$without = $this->create_order();

		$base = array(
			'limit'  => -1,
			'return' => 'ids',
		);

		$yes = wc_get_orders( OrderQuery::for_wc_get_orders( $base, 'yes' ) );
		$no  = wc_get_orders( OrderQuery::for_wc_get_orders( $base, 'no' ) );
		$all = wc_get_orders( OrderQuery::for_wc_get_orders( $base, '' ) );

		$this->assertSame( array( $with->get_id() ), $yes );
		$this->assertContains( $without->get_id(), $no );
		$this->assertNotContains( $with->get_id(), $no );
		$this->assertCount( 2, $all );
	}

	public function test_current_filter_reads_the_query_string(): void {
		$this->assertSame( '', OrderList::current_filter() );
		$_GET['vn_vat_invoice'] = 'yes';
		$this->assertSame( 'yes', OrderList::current_filter() );
		$_GET['vn_vat_invoice'] = 'maybe';
		$this->assertSame( '', OrderList::current_filter() );
		$_GET['vn_vat_invoice'] = 'no';
		$this->assertSame( array( 'meta_query' => OrderQuery::meta_query( 'no' ) ), OrderList::filter_hpos_query( array() ) );
	}
}

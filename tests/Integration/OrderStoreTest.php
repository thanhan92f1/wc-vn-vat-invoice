<?php
/**
 * Tests for OrderStore.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use Automattic\WooCommerce\Utilities\OrderUtil;
use WcVnVatInvoice\InvoiceDetails;
use WcVnVatInvoice\OrderStore;

/**
 * Order meta and customer profile storage.
 */
final class OrderStoreTest extends TestCase {

	public function test_order_storage_matches_the_requested_back_end(): void {
		$hpos = getenv( 'WC_VN_VAT_INVOICE_HPOS' );
		if ( false === $hpos || '' === $hpos ) {
			$this->markTestSkipped( 'WC_VN_VAT_INVOICE_HPOS is not set.' );
		}
		$this->assertSame( '1' === $hpos, OrderUtil::custom_orders_table_usage_is_enabled() );
	}

	public function test_details_round_trip_through_the_database(): void {
		$order   = $this->create_order();
		$details = $this->details( array( 'unit_code' => '1234567' ) );

		OrderStore::set( $order, $details );
		$order->save();

		$fresh = $this->reload( $order );
		$this->assertTrue( OrderStore::is_requested( $fresh ) );
		$this->assertEquals( $details, OrderStore::get( $fresh ) );
		$this->assertSame( 'yes', $fresh->get_meta( '_vn_vat_invoice_requested' ) );
		$this->assertSame( '0100112437', $fresh->get_meta( '_vn_vat_invoice_tax_code' ) );
		$this->assertSame( 'ketoan@example.com', $fresh->get_meta( '_vn_vat_invoice_email' ) );
	}

	public function test_empty_values_are_not_stored(): void {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details( array( 'unit_code' => '' ) ) );
		$order->save();

		$fresh = $this->reload( $order );
		$this->assertFalse( $fresh->meta_exists( '_vn_vat_invoice_unit_code' ) );
		$this->assertSame( '', OrderStore::get( $fresh )->unit_code );
	}

	public function test_removing_the_request_deletes_every_key(): void {
		$order = $this->create_order();
		OrderStore::set( $order, $this->details() );
		$order->save();

		$fresh = $this->reload( $order );
		OrderStore::set( $fresh, new InvoiceDetails() );
		$fresh->save();

		$fresh = $this->reload( $order );
		$this->assertFalse( OrderStore::is_requested( $fresh ) );
		foreach ( $fresh->get_meta_data() as $meta ) {
			$this->assertStringStartsNotWith( '_vn_vat_invoice_', $meta->key );
		}
		$this->assertEquals( new InvoiceDetails(), OrderStore::get( $fresh ) );
	}

	public function test_orders_without_a_request(): void {
		$order = $this->create_order();
		$this->assertFalse( OrderStore::is_requested( $order ) );
		$this->assertFalse( OrderStore::get( $order )->requested );
	}

	public function test_profile_is_remembered_and_forgotten(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$this->assertNull( OrderStore::get_profile( $user_id ) );

		OrderStore::set_profile( $user_id, $this->details() );
		$profile = OrderStore::get_profile( $user_id );
		$this->assertNotNull( $profile );
		$this->assertEquals( $this->details(), $profile );
		$this->assertArrayNotHasKey( 'requested', get_user_meta( $user_id, OrderStore::PROFILE_META, true ) );

		OrderStore::set_profile( $user_id, null );
		$this->assertNull( OrderStore::get_profile( $user_id ) );
	}

	public function test_profile_ignores_guests(): void {
		OrderStore::set_profile( 0, $this->details() );
		$this->assertNull( OrderStore::get_profile( 0 ) );
	}
}

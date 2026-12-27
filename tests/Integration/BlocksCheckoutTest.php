<?php
/**
 * Tests for the Checkout block fields.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Package;
use WC_Customer;
use WP_Error;
use WP_REST_Request;
use WcVnVatInvoice\Checkout\BlocksCheckout;
use WcVnVatInvoice\OrderStore;

/**
 * Registration with the Additional Checkout Fields API, validation and saving.
 */
final class BlocksCheckoutTest extends TestCase {

	/**
	 * Additional field values of a valid request, keyed by field ID.
	 *
	 * @param array<string, mixed> $overrides Values to change, keyed by InvoiceDetails key.
	 * @return array<string, mixed>
	 */
	private function fields( array $overrides = array() ): array {
		$values = $overrides + array(
			'requested'  => true,
			'buyer_type' => 'business',
			'company'    => 'Hộ kinh doanh Ví Dụ',
			'tax_code'   => '001095012345',
			'address'    => '2 Đường Thử, Huế',
			'email'      => 'hkd@example.com',
			'unit_code'  => '',
		);
		$fields = array();
		foreach ( $values as $key => $value ) {
			$fields[ BlocksCheckout::IDS[ $key ] ] = $value;
		}

		return $fields;
	}

	/**
	 * A Store API checkout request carrying additional fields.
	 *
	 * @param array<string, mixed> $fields Additional fields.
	 * @param string               $method HTTP method.
	 * @return WP_REST_Request<array<string, mixed>>
	 */
	private function request( array $fields, string $method = 'POST' ): WP_REST_Request {
		$request = new WP_REST_Request( $method, '/wc/store/v1/checkout' );
		$request->set_param( 'additional_fields', $fields );

		return $request;
	}

	public function test_fields_are_registered_with_woocommerce(): void {
		if ( ! BlocksCheckout::is_supported() ) {
			$this->markTestSkipped( 'This WooCommerce version has no Additional Checkout Fields API.' );
		}
		$controller = Package::container()->get( CheckoutFields::class );
		foreach ( BlocksCheckout::IDS as $id ) {
			$this->assertTrue( $controller->is_field( $id ), $id );
		}
		$this->assertContains( BlocksCheckout::IDS['tax_code'], $controller->get_order_fields_keys() );
	}

	public function test_conditional_rules_are_only_added_when_supported(): void {
		$plain = BlocksCheckout::field_definitions( false );
		foreach ( $plain as $definition ) {
			$this->assertArrayNotHasKey( 'hidden', $definition );
			$this->assertArrayNotHasKey( 'required', $definition );
			$this->assertSame( 'order', $definition['location'] );
		}

		$conditional = array_column( BlocksCheckout::field_definitions( true ), null, 'id' );
		$this->assertArrayNotHasKey( 'hidden', $conditional[ BlocksCheckout::IDS['requested'] ] );
		$this->assertArrayHasKey( 'hidden', $conditional[ BlocksCheckout::IDS['company'] ] );
		$this->assertArrayHasKey( 'required', $conditional[ BlocksCheckout::IDS['email'] ] );
		$this->assertArrayNotHasKey( 'required', $conditional[ BlocksCheckout::IDS['unit_code'] ] );
		$this->assertSame(
			array( 'company', 'business' ),
			$conditional[ BlocksCheckout::IDS['tax_code'] ]['required']['properties']['checkout']['properties']['additional_fields']['properties'][ BlocksCheckout::IDS['buyer_type'] ]['enum']
		);
		$this->assertArrayHasKey( 'anyOf', $conditional[ BlocksCheckout::IDS['remember'] ]['hidden'] );
	}

	public function test_registered_rules_follow_the_woocommerce_version(): void {
		if ( ! BlocksCheckout::is_supported() ) {
			$this->markTestSkipped( 'This WooCommerce version has no Additional Checkout Fields API.' );
		}
		$controller = Package::container()->get( CheckoutFields::class );
		$fields     = $controller->get_additional_fields();
		$company    = $fields[ BlocksCheckout::IDS['company'] ];
		if ( BlocksCheckout::supports_conditions() ) {
			$this->assertTrue( $controller->is_conditional_field( BlocksCheckout::IDS['company'] ) );
		} else {
			$this->assertFalse( $company['required'] );
		}
	}

	public function test_valid_request_passes_validation(): void {
		$errors = new WP_Error();
		BlocksCheckout::validate( $errors, $this->fields(), 'other' );
		$this->assertFalse( $errors->has_errors(), implode( ' ', $errors->get_error_messages() ) );
	}

	public function test_invalid_request_is_rejected(): void {
		$errors = new WP_Error();
		BlocksCheckout::validate(
			$errors,
			$this->fields(
				array(
					'buyer_type' => 'company',
					'email'      => '',
				)
			),
			'other'
		);
		$this->assertSame(
			array( 'wc_vn_vat_invoice_tax_code_citizen_id_not_allowed', 'wc_vn_vat_invoice_email_required' ),
			$errors->get_error_codes()
		);
	}

	public function test_unticked_request_is_not_validated(): void {
		$errors = new WP_Error();
		BlocksCheckout::validate( $errors, $this->fields( array( 'requested' => false ) ), 'other' );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_validation_runs_through_the_woocommerce_hook(): void {
		$errors = new WP_Error();
		do_action( 'woocommerce_blocks_validate_location_order_fields', $errors, $this->fields( array( 'tax_code' => '123' ) ), 'other' );
		$this->assertSame( array( 'wc_vn_vat_invoice_tax_code_or_id_format' ), $errors->get_error_codes() );
	}

	public function test_placing_the_order_copies_the_values_and_drops_woocommerce_copies(): void {
		$order = $this->create_order();
		$order->update_meta_data( '_wc_other/' . BlocksCheckout::IDS['tax_code'], '001095012345' );
		$order->update_meta_data( '_wc_other/' . BlocksCheckout::IDS['requested'], '1' );
		$order->update_meta_data( '_wc_other/other-plugin/field', 'kept' );

		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $order, $this->request( $this->fields() ) );
		$order->save();

		$fresh   = $this->reload( $order );
		$details = OrderStore::get( $fresh );
		$this->assertTrue( $details->requested );
		$this->assertSame( 'business', $details->buyer_type );
		$this->assertSame( '001095012345', $details->tax_code );
		$this->assertSame( 'hkd@example.com', $details->email );
		$this->assertFalse( $fresh->meta_exists( '_wc_other/' . BlocksCheckout::IDS['tax_code'] ) );
		$this->assertFalse( $fresh->meta_exists( '_wc_other/' . BlocksCheckout::IDS['requested'] ) );
		$this->assertSame( 'kept', $fresh->get_meta( '_wc_other/other-plugin/field' ) );
	}

	public function test_draft_updates_are_ignored(): void {
		$order = $this->create_order();
		BlocksCheckout::save( $order, $this->request( $this->fields(), 'PUT' ) );
		$order->save();

		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );
	}

	public function test_unticked_request_stores_nothing(): void {
		$order = $this->create_order();
		BlocksCheckout::save( $order, $this->request( $this->fields( array( 'requested' => false ) ) ) );
		$order->save();

		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );
	}

	public function test_remember_box_saves_the_profile_of_the_customer(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$order   = $this->create_order();
		$order->set_customer_id( $user_id );

		BlocksCheckout::save( $order, $this->request( $this->fields() + array( BlocksCheckout::IDS['remember'] => true ) ) );
		$profile = OrderStore::get_profile( $user_id );
		$this->assertNotNull( $profile );
		$this->assertSame( '001095012345', $profile->tax_code );

		BlocksCheckout::save( $order, $this->request( $this->fields() + array( BlocksCheckout::IDS['remember'] => false ) ) );
		$this->assertNull( OrderStore::get_profile( $user_id ) );
	}

	public function test_remembered_profile_is_the_default_value_for_customers(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		$id      = BlocksCheckout::IDS['tax_code'];

		$this->assertNull( apply_filters( "woocommerce_get_default_value_for_{$id}", null, 'other', new WC_Customer( $user_id ) ) );

		OrderStore::set_profile( $user_id, $this->details() );
		$customer = new WC_Customer( $user_id );
		$this->assertSame( '0100112437', apply_filters( "woocommerce_get_default_value_for_{$id}", null, 'other', $customer ) );
		$this->assertTrue( apply_filters( 'woocommerce_get_default_value_for_' . BlocksCheckout::IDS['requested'], null, 'other', $customer ) );

		// Orders never get defaults from the profile.
		$this->assertNull( apply_filters( "woocommerce_get_default_value_for_{$id}", null, 'other', $this->create_order() ) );
	}
}

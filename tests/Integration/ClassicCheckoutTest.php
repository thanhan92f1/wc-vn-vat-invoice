<?php
/**
 * Tests for the classic checkout fields.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WC_Customer;
use WP_Error;
use WcVnVatInvoice\Checkout\ClassicCheckout;
use WcVnVatInvoice\OrderStore;

/**
 * Field registration, validation, saving and prefill in the shortcode checkout.
 */
final class ClassicCheckoutTest extends TestCase {

	/**
	 * Customer object before the test (WooCommerce only creates one for front-end requests).
	 *
	 * @var WC_Customer|null
	 */
	private $previous_customer;

	public function set_up(): void {
		parent::set_up();
		$this->previous_customer = WC()->customer;
		WC()->customer           = new WC_Customer( 0 );
	}

	public function tear_down(): void {
		WC()->customer = $this->previous_customer;
		parent::tear_down();
	}

	/**
	 * Posted checkout data for a valid company request.
	 *
	 * @param array<string, mixed> $overrides Posted values to change (without prefix).
	 * @return array<string, mixed>
	 */
	private function posted( array $overrides = array() ): array {
		$values = $overrides + array(
			'request'    => 1,
			'buyer_type' => 'company',
			'company'    => 'Công ty TNHH Ví Dụ',
			'tax_code'   => '0100 112 437',
			'address'    => '1 Đường Thử, Quận 1',
			'email'      => 'KeToan@example.com',
			'unit_code'  => '',
		);
		$data   = array( 'billing_email' => 'customer@example.com' );
		foreach ( $values as $key => $value ) {
			$data[ ClassicCheckout::PREFIX . $key ] = $value;
		}

		return $data;
	}

	public function test_fieldset_is_added_to_the_checkout_fields(): void {
		$fields = ClassicCheckout::add_fields( array( 'billing' => array() ) );

		$this->assertArrayHasKey( 'billing', $fields );
		$this->assertArrayHasKey( ClassicCheckout::FIELDSET, $fields );
		$this->assertSame(
			array( 'request', 'buyer_type', 'company', 'tax_code', 'address', 'email', 'unit_code' ),
			array_map(
				static fn( string $key ): string => substr( $key, strlen( ClassicCheckout::PREFIX ) ),
				array_keys( $fields[ ClassicCheckout::FIELDSET ] )
			)
		);
		foreach ( $fields[ ClassicCheckout::FIELDSET ] as $field ) {
			$this->assertEmpty( $field['required'] ?? false, 'WooCommerce must not enforce the fields itself' );
		}
	}

	public function test_remember_box_is_only_offered_to_customers_with_an_account(): void {
		$this->assertArrayNotHasKey( ClassicCheckout::PREFIX . 'remember', ClassicCheckout::field_definitions() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$this->assertArrayHasKey( ClassicCheckout::PREFIX . 'remember', ClassicCheckout::field_definitions() );
	}

	public function test_checkout_fields_include_the_fieldset(): void {
		$fields = WC()->checkout()->get_checkout_fields();
		$this->assertArrayHasKey( ClassicCheckout::FIELDSET, $fields );
	}

	public function test_valid_request_passes_validation(): void {
		$errors = new WP_Error();
		ClassicCheckout::validate( $this->posted(), $errors );
		$this->assertFalse( $errors->has_errors(), implode( ' ', $errors->get_error_messages() ) );
	}

	public function test_nothing_is_validated_without_a_request(): void {
		$errors = new WP_Error();
		ClassicCheckout::validate(
			$this->posted(
				array(
					'request'  => '',
					'tax_code' => '123',
					'email'    => '',
				)
			),
			$errors
		);
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_invalid_fields_are_reported_with_their_input_id(): void {
		$errors = new WP_Error();
		ClassicCheckout::validate(
			$this->posted(
				array(
					'tax_code' => '0100112438',
					'email'    => 'not an email',
				)
			),
			$errors
		);

		$this->assertSame(
			array( 'vn_vat_invoice_tax_code_validation', 'vn_vat_invoice_email_validation' ),
			$errors->get_error_codes()
		);
		$this->assertSame( array( 'id' => 'vn_vat_invoice_tax_code' ), $errors->get_error_data( 'vn_vat_invoice_tax_code_validation' ) );
		$this->assertSame( 'The tax code is not valid: please check the digits.', $errors->get_error_message( 'vn_vat_invoice_tax_code_validation' ) );
	}

	public function test_individual_may_leave_the_tax_code_empty(): void {
		$errors = new WP_Error();
		ClassicCheckout::validate(
			$this->posted(
				array(
					'buyer_type' => 'individual',
					'company'    => 'Nguyễn Văn A',
					'tax_code'   => '',
				)
			),
			$errors
		);
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_save_stores_normalised_details_on_the_order(): void {
		$order = $this->create_order();
		ClassicCheckout::save( $order, $this->posted() );
		$order->save();

		$details = OrderStore::get( $this->reload( $order ) );
		$this->assertTrue( $details->requested );
		$this->assertSame( '0100112437', $details->tax_code );
		$this->assertSame( 'ketoan@example.com', $details->email );
		$this->assertSame( 'Công ty TNHH Ví Dụ', $details->company );
	}

	public function test_save_without_request_stores_nothing(): void {
		$order = $this->create_order();
		ClassicCheckout::save( $order, $this->posted( array( 'request' => '' ) ) );
		$order->save();

		$this->assertFalse( OrderStore::is_requested( $this->reload( $order ) ) );
	}

	public function test_remember_saves_and_forgets_the_profile(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $user_id );

		ClassicCheckout::save( $this->create_order(), $this->posted( array( 'remember' => 1 ) ) );
		$profile = OrderStore::get_profile( $user_id );
		$this->assertNotNull( $profile );
		$this->assertSame( '0100112437', $profile->tax_code );

		// Ordering without an invoice keeps the profile.
		ClassicCheckout::save(
			$this->create_order(),
			$this->posted(
				array(
					'request'  => '',
					'remember' => '',
				)
			)
		);
		$this->assertNotNull( OrderStore::get_profile( $user_id ) );

		// Requesting an invoice with the box unticked forgets it.
		ClassicCheckout::save( $this->create_order(), $this->posted( array( 'remember' => '' ) ) );
		$this->assertNull( OrderStore::get_profile( $user_id ) );
	}

	public function test_remembered_profile_prefills_the_fields(): void {
		$user_id = self::factory()->user->create( array( 'role' => 'customer' ) );
		wp_set_current_user( $user_id );

		$this->assertNull( ClassicCheckout::default_value( null, ClassicCheckout::PREFIX . 'tax_code' ) );

		OrderStore::set_profile( $user_id, $this->details() );
		$this->assertSame( '0100112437', ClassicCheckout::default_value( null, ClassicCheckout::PREFIX . 'tax_code' ) );
		$this->assertSame( 1, ClassicCheckout::default_value( null, ClassicCheckout::PREFIX . 'request' ) );
		$this->assertSame( 1, ClassicCheckout::default_value( null, ClassicCheckout::PREFIX . 'remember' ) );
		$this->assertSame( 'company', apply_filters( 'woocommerce_checkout_get_value', null, ClassicCheckout::PREFIX . 'buyer_type' ) );

		// Other fields and values from earlier filters are left alone.
		$this->assertNull( ClassicCheckout::default_value( null, 'billing_company' ) );
		$this->assertSame( 'x', ClassicCheckout::default_value( 'x', ClassicCheckout::PREFIX . 'tax_code' ) );
	}

	public function test_render_prints_the_fieldset(): void {
		ob_start();
		ClassicCheckout::render( WC()->checkout() );
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'id="vn-vat-invoice-fields"', $html );
		$this->assertStringContainsString( 'VAT invoice details', $html );
		foreach ( array( 'request', 'buyer_type', 'company', 'tax_code', 'address', 'email', 'unit_code' ) as $field ) {
			$this->assertStringContainsString( 'name="vn_vat_invoice_' . $field . '"', $html );
		}
		$this->assertStringContainsString( 'value="business"', $html );
	}
}

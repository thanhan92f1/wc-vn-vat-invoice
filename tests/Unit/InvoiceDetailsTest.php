<?php
/**
 * Tests for InvoiceDetails.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WcVnVatInvoice\InvoiceDetails;

/**
 * Normalisation and validation of invoice requests.
 */
final class InvoiceDetailsTest extends TestCase {

	/**
	 * A valid company request with overrides.
	 *
	 * @param array<string, mixed> $overrides Values to change.
	 */
	private static function details( array $overrides = array() ): InvoiceDetails {
		return InvoiceDetails::from_array(
			$overrides + array(
				'requested'  => true,
				'buyer_type' => InvoiceDetails::BUYER_COMPANY,
				'company'    => 'Công ty TNHH Ví Dụ',
				'tax_code'   => '0100112437',
				'address'    => '1 Đường Thử, Phường Bến Nghé, TP. Hồ Chí Minh',
				'email'      => 'ketoan@example.com',
				'unit_code'  => '',
			)
		);
	}

	public function test_valid_company_request(): void {
		$this->assertSame( array(), self::details()->validate() );
	}

	public function test_nothing_is_validated_without_a_request(): void {
		$details = InvoiceDetails::from_array(
			array(
				'requested' => '',
				'tax_code'  => 'nonsense',
				'email'     => 'not-an-email',
			)
		);
		$this->assertFalse( $details->requested );
		$this->assertSame( array(), $details->validate() );
	}

	public function test_from_array_normalises_values(): void {
		$details = InvoiceDetails::from_array(
			array(
				'requested'  => '1',
				'buyer_type' => ' Company ',
				'company'    => "  Công ty\n  Ví Dụ  ",
				'tax_code'   => ' 0100 112 437 001 ',
				'address'    => "1 Đường Thử,\r\nQuận 1",
				'email'      => ' KeToan@Example.COM ',
				'unit_code'  => '1 234 567',
			)
		);

		$this->assertSame(
			array(
				'requested'  => true,
				'buyer_type' => 'company',
				'company'    => 'Công ty Ví Dụ',
				'tax_code'   => '0100112437-001',
				'address'    => '1 Đường Thử, Quận 1',
				'email'      => 'ketoan@example.com',
				'unit_code'  => '1234567',
			),
			$details->to_array()
		);
	}

	public function test_from_array_ignores_non_scalar_values(): void {
		$details = InvoiceDetails::from_array(
			array(
				'requested' => true,
				'company'   => array( 'x' ),
				'email'     => null,
			)
		);
		$this->assertSame( '', $details->company );
		$this->assertSame( '', $details->email );
	}

	public function test_round_trip_through_to_array(): void {
		$details = self::details( array( 'unit_code' => '1234567' ) );
		$this->assertEquals( $details, InvoiceDetails::from_array( $details->to_array() ) );
	}

	/**
	 * Checkbox-like values.
	 *
	 * @return array<string, array{mixed, bool}>
	 */
	public static function bool_values(): array {
		return array(
			'true'         => array( true, true ),
			'false'        => array( false, false ),
			'int 1'        => array( 1, true ),
			'int 0'        => array( 0, false ),
			'string 1'     => array( '1', true ),
			'string 0'     => array( '0', false ),
			'yes'          => array( 'yes', true ),
			'on'           => array( 'on', true ),
			'TRUE'         => array( 'TRUE', true ),
			'empty string' => array( '', false ),
			'no'           => array( 'no', false ),
			'null'         => array( null, false ),
			'array'        => array( array( 1 ), false ),
		);
	}

	/**
	 * Interprets checkbox values.
	 *
	 * @dataProvider bool_values
	 * @param mixed $value    Raw value.
	 * @param bool  $expected Result.
	 */
	public function test_to_bool( $value, bool $expected ): void {
		$this->assertSame( $expected, InvoiceDetails::to_bool( $value ) );
	}

	/**
	 * Invalid requests and the error expected for one field.
	 *
	 * @return array<string, array{array<string, mixed>, string, string}>
	 */
	public static function invalid_requests(): array {
		return array(
			'no buyer type'             => array( array( 'buyer_type' => '' ), 'buyer_type', 'buyer_type_invalid' ),
			'unknown buyer type'        => array( array( 'buyer_type' => 'government' ), 'buyer_type', 'buyer_type_invalid' ),
			'no company'                => array( array( 'company' => '   ' ), 'company', 'company_required' ),
			'company too long'          => array( array( 'company' => str_repeat( 'Ạ', 401 ) ), 'company', 'company_too_long' ),
			'no tax code for company'   => array( array( 'tax_code' => '' ), 'tax_code', 'tax_code_required' ),
			'no tax code for business'  => array(
				array(
					'buyer_type' => 'business',
					'tax_code'   => '',
				),
				'tax_code',
				'tax_code_required',
			),
			'bad check digit'           => array( array( 'tax_code' => '0100112438' ), 'tax_code', 'tax_code_checksum' ),
			'bad check digit branch'    => array( array( 'tax_code' => '0100112438-001' ), 'tax_code', 'tax_code_checksum' ),
			'branch 000'                => array( array( 'tax_code' => '0100112437-000' ), 'tax_code', 'tax_code_format' ),
			'company short code'        => array( array( 'tax_code' => '12345' ), 'tax_code', 'tax_code_format' ),
			'company citizen ID'        => array( array( 'tax_code' => '001095012345' ), 'tax_code', 'tax_code_citizen_id_not_allowed' ),
			'individual short code'     => array(
				array(
					'buyer_type' => 'individual',
					'tax_code'   => '12345',
				),
				'tax_code',
				'tax_code_or_id_format',
			),
			'individual bad citizen ID' => array(
				array(
					'buyer_type' => 'individual',
					'tax_code'   => '099095012345',
				),
				'tax_code',
				'citizen_id_invalid',
			),
			'no address'                => array( array( 'address' => '' ), 'address', 'address_required' ),
			'address too long'          => array( array( 'address' => str_repeat( 'a', 401 ) ), 'address', 'address_too_long' ),
			'no email'                  => array( array( 'email' => '' ), 'email', 'email_required' ),
			'bad email'                 => array( array( 'email' => 'ketoan@' ), 'email', 'email_invalid' ),
			'email too long'            => array( array( 'email' => str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 190 ) . '.example' ), 'email', 'email_invalid' ),
			'unit code letters'         => array( array( 'unit_code' => 'ABC1234' ), 'unit_code', 'unit_code_invalid' ),
			'unit code 6 digits'        => array( array( 'unit_code' => '123456' ), 'unit_code', 'unit_code_invalid' ),
		);
	}

	/**
	 * Each invalid field yields its own error code.
	 *
	 * @dataProvider invalid_requests
	 * @param array<string, mixed> $overrides Values to change.
	 * @param string               $field     Field expected to fail.
	 * @param string               $code      Expected error code.
	 */
	public function test_invalid_requests( array $overrides, string $field, string $code ): void {
		$this->assertSame( array( $field => $code ), self::details( $overrides )->validate() );
	}

	/**
	 * Valid variations.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function valid_requests(): array {
		return array(
			'branch tax code'            => array( array( 'tax_code' => '0100112437-001' ) ),
			'13 digits typed together'   => array( array( 'tax_code' => '0100112437001' ) ),
			'business with tax code'     => array( array( 'buyer_type' => 'business' ) ),
			'business with citizen ID'   => array(
				array(
					'buyer_type' => 'business',
					'tax_code'   => '001095012345',
				),
			),
			'individual without code'    => array(
				array(
					'buyer_type' => 'individual',
					'tax_code'   => '',
				),
			),
			'individual with citizen ID' => array(
				array(
					'buyer_type' => 'individual',
					'tax_code'   => '079203000123',
				),
			),
			'individual with tax code'   => array(
				array(
					'buyer_type' => 'individual',
					'tax_code'   => '0101248141',
				),
			),
			'unit code'                  => array( array( 'unit_code' => '1234567' ) ),
			'name of 400 characters'     => array( array( 'company' => str_repeat( 'Ạ', 400 ) ) ),
		);
	}

	/**
	 * Valid variations pass.
	 *
	 * @dataProvider valid_requests
	 * @param array<string, mixed> $overrides Values to change.
	 */
	public function test_valid_requests( array $overrides ): void {
		$this->assertSame( array(), self::details( $overrides )->validate() );
	}

	public function test_all_errors_are_reported_together(): void {
		$details = InvoiceDetails::from_array( array( 'requested' => true ) );
		$this->assertSame(
			array(
				'buyer_type' => 'buyer_type_invalid',
				'company'    => 'company_required',
				'tax_code'   => 'tax_code_required',
				'address'    => 'address_required',
				'email'      => 'email_required',
			),
			$details->validate()
		);
	}

	public function test_buyer_type_rules(): void {
		$this->assertTrue( self::details()->tax_code_required() );
		$this->assertFalse( self::details()->citizen_id_allowed() );
		$this->assertTrue( self::details( array( 'buyer_type' => 'business' ) )->tax_code_required() );
		$this->assertTrue( self::details( array( 'buyer_type' => 'business' ) )->citizen_id_allowed() );
		$this->assertFalse( self::details( array( 'buyer_type' => 'individual' ) )->tax_code_required() );
		$this->assertTrue( self::details( array( 'buyer_type' => 'individual' ) )->citizen_id_allowed() );
	}
}

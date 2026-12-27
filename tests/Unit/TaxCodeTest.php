<?php
/**
 * Tests for TaxCode.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WcVnVatInvoice\TaxCode;

/**
 * Tax code normalisation and the modulus 11 check digit.
 */
final class TaxCodeTest extends TestCase {

	/**
	 * Reference implementation written independently of TaxCode, straight
	 * from the published formula, to generate test vectors.
	 *
	 * @param string $nine Nine digits.
	 * @return int|null Check digit, or null when the formula gives 10.
	 */
	private static function reference_check_digit( string $nine ): ?int {
		$weights = array( 31, 29, 23, 19, 17, 13, 7, 5, 3 );
		$sum     = array_sum( array_map( static fn( string $d, int $w ): int => (int) $d * $w, str_split( $nine ), $weights ) );
		$n10     = 10 - $sum % 11;

		return $n10 > 9 ? null : $n10;
	}

	/**
	 * Deterministic nine-digit prefixes covering every remainder.
	 *
	 * @return list<string>
	 */
	private static function prefixes(): array {
		mt_srand( 20261227 );
		$prefixes = array( '000000000', '999999999', '010011243', '010010910', '010124814' );
		for ( $i = 0; $i < 600; $i++ ) {
			$prefixes[] = sprintf( '%09d', mt_rand( 0, 999999999 ) );
		}

		return $prefixes;
	}

	/**
	 * Tax codes published by well-known Vietnamese companies.
	 *
	 * @return array<string, array{string}>
	 */
	public static function known_codes(): array {
		return array(
			'Vietcombank' => array( '0100112437' ),
			'Viettel'     => array( '0100109106' ),
			'FPT'         => array( '0101248141' ),
			'branch'      => array( '0100112437-001' ),
			'branch 999'  => array( '0101248141-999' ),
		);
	}

	/**
	 * Known tax codes validate.
	 *
	 * @dataProvider known_codes
	 * @param string $code Tax code.
	 */
	public function test_known_codes_are_valid( string $code ): void {
		$this->assertTrue( TaxCode::is_valid_tax_code( $code ) );
	}

	public function test_check_digit_of_known_prefixes(): void {
		$this->assertSame( 7, TaxCode::check_digit( '010011243' ) );
		$this->assertSame( 6, TaxCode::check_digit( '010010910' ) );
		$this->assertSame( 1, TaxCode::check_digit( '010124814' ) );
	}

	public function test_generated_vectors_match_the_reference_formula(): void {
		$with_digit    = 0;
		$without_digit = 0;
		foreach ( self::prefixes() as $prefix ) {
			$expected = self::reference_check_digit( $prefix );
			$this->assertSame( $expected, TaxCode::check_digit( $prefix ), "check digit of {$prefix}" );

			for ( $digit = 0; $digit <= 9; $digit++ ) {
				$code = $prefix . $digit;
				$this->assertSame( $expected === $digit, TaxCode::is_valid_tax_code( $code ), $code );
				$this->assertSame( $expected === $digit, TaxCode::is_valid_tax_code( $code . '-001' ), $code . '-001' );
			}

			null === $expected ? ++$without_digit : ++$with_digit;
		}

		// The vectors must exercise both outcomes of the formula.
		$this->assertGreaterThan( 400, $with_digit );
		$this->assertGreaterThan( 10, $without_digit );
	}

	public function test_every_single_digit_change_is_detected(): void {
		// Weights are distinct and non-zero modulo 11, so changing one digit
		// always changes the check digit.
		foreach ( array_slice( self::prefixes(), 0, 80 ) as $prefix ) {
			$digit = self::reference_check_digit( $prefix );
			if ( null === $digit ) {
				continue;
			}
			$code = $prefix . $digit;
			for ( $pos = 0; $pos < 10; $pos++ ) {
				for ( $replacement = 0; $replacement <= 9; $replacement++ ) {
					if ( (int) $code[ $pos ] === $replacement ) {
						continue;
					}
					$typo         = $code;
					$typo[ $pos ] = (string) $replacement;
					$this->assertFalse( TaxCode::is_valid_tax_code( $typo ), "{$typo} (typo of {$code})" );
				}
			}
		}
	}

	public function test_check_digit_rejects_malformed_input(): void {
		$this->assertNull( TaxCode::check_digit( '12345678' ) );
		$this->assertNull( TaxCode::check_digit( '1234567890' ) );
		$this->assertNull( TaxCode::check_digit( '12345678a' ) );
		$this->assertNull( TaxCode::check_digit( '' ) );
	}

	/**
	 * Malformed tax codes.
	 *
	 * @return array<string, array{string}>
	 */
	public static function invalid_codes(): array {
		return array(
			'empty'             => array( '' ),
			'9 digits'          => array( '010011243' ),
			'11 digits'         => array( '01001124370' ),
			'letters'           => array( '010011243A' ),
			'branch suffix 000' => array( '0100112437-000' ),
			'branch 2-digit'    => array( '0100112437-01' ),
			'branch 4-digit'    => array( '0100112437-0001' ),
			'wrong check digit' => array( '0100112438' ),
			'all zeros'         => array( '0000000000' ),
			'citizen ID'        => array( '001095012345' ),
			'not normalised'    => array( '0100 112 437' ),
			'trailing dash'     => array( '0100112437-' ),
		);
	}

	/**
	 * Malformed tax codes are rejected.
	 *
	 * @dataProvider invalid_codes
	 * @param string $code Tax code.
	 */
	public function test_invalid_codes( string $code ): void {
		$this->assertFalse( TaxCode::is_valid_tax_code( $code ) );
	}

	/**
	 * Normalisation cases.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function normalize_cases(): array {
		return array(
			'already normal'     => array( '0100112437', '0100112437' ),
			'spaces'             => array( ' 0100 112 437 ', '0100112437' ),
			'dots'               => array( '0100.112.437', '0100112437' ),
			'13 contiguous'      => array( '0100112437001', '0100112437-001' ),
			'branch with spaces' => array( '0100112437 - 001', '0100112437-001' ),
			'en dash'            => array( "0100112437\u{2013}001", '0100112437-001' ),
			'non-breaking space' => array( "0100112437\u{00A0}", '0100112437' ),
			'tab and newline'    => array( "\t0100112437\n", '0100112437' ),
			'citizen ID'         => array( '001 095 012 345', '001095012345' ),
			'garbage kept'       => array( 'MST-ABC', 'MST-ABC' ),
		);
	}

	/**
	 * Normalisation removes separators and writes branches with a dash.
	 *
	 * @dataProvider normalize_cases
	 * @param string $raw      Input.
	 * @param string $expected Output.
	 */
	public function test_normalize( string $raw, string $expected ): void {
		$this->assertSame( $expected, TaxCode::normalize( $raw ) );
	}

	/**
	 * Citizen ID numbers.
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function citizen_ids(): array {
		return array(
			'Ha Noi 001'      => array( '001095012345', true ),
			'Ho Chi Minh 079' => array( '079203000123', true ),
			'Can Tho 092'     => array( '092300999999', true ),
			'highest 096'     => array( '096185000001', true ),
			'province 000'    => array( '000095012345', false ),
			'province 097'    => array( '097095012345', false ),
			'11 digits'       => array( '00109501234', false ),
			'13 digits'       => array( '0010950123456', false ),
			'letters'         => array( '00109501234A', false ),
			'empty'           => array( '', false ),
		);
	}

	/**
	 * Only the shape of citizen IDs is checked.
	 *
	 * @dataProvider citizen_ids
	 * @param string $code     Code.
	 * @param bool   $expected Validity.
	 */
	public function test_citizen_id( string $code, bool $expected ): void {
		$this->assertSame( $expected, TaxCode::is_valid_citizen_id( $code ) );
	}

	public function test_kind(): void {
		$this->assertSame( TaxCode::KIND_ENTERPRISE, TaxCode::kind( '0100112437' ) );
		$this->assertSame( TaxCode::KIND_BRANCH, TaxCode::kind( '0100112437-001' ) );
		$this->assertSame( TaxCode::KIND_CITIZEN_ID, TaxCode::kind( '001095012345' ) );
		$this->assertSame( '', TaxCode::kind( '0100112437001' ) );
		$this->assertSame( '', TaxCode::kind( '12345' ) );
		$this->assertSame( '', TaxCode::kind( '' ) );
	}
}

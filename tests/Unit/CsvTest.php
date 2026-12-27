<?php
/**
 * Tests for Csv.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Unit;

use PHPUnit\Framework\TestCase;
use WcVnVatInvoice\Export\Csv;

/**
 * CSV quoting and formula neutralisation.
 */
final class CsvTest extends TestCase {

	public function test_plain_cells_are_not_quoted(): void {
		$this->assertSame( "a,b,123\r\n", Csv::line( array( 'a', 'b', 123 ) ) );
	}

	public function test_special_characters_are_quoted(): void {
		$this->assertSame(
			"\"a,b\",\"say \"\"hi\"\"\",\"line\nbreak\",\"cr\rx\"\r\n",
			Csv::line( array( 'a,b', 'say "hi"', "line\nbreak", "cr\rx" ) )
		);
	}

	public function test_scalars_and_null(): void {
		$this->assertSame( "1,0,1.5,-2,\r\n", Csv::line( array( true, false, 1.5, -2, null ) ) );
		$this->assertSame( '', Csv::cell( array( 'nested' ) ) );
	}

	/**
	 * Values a spreadsheet would run as formulas.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function formulas(): array {
		return array(
			'equals'   => array( '=HYPERLINK("http://example.com")', "'=HYPERLINK(\"http://example.com\")" ),
			'plus'     => array( '+1+1', "'+1+1" ),
			'minus'    => array( '-1+cmd', "'-1+cmd" ),
			'at'       => array( '@SUM(A1)', "'@SUM(A1)" ),
			'tab'      => array( "\tx", "'\tx" ),
			'cr'       => array( "\rx", "'\rx" ),
			'number'   => array( '-125000', '-125000' ),
			'decimal'  => array( '+1.5', '+1.5' ),
			'tax code' => array( '0100112437-001', '0100112437-001' ),
			'text'     => array( 'Công ty A', 'Công ty A' ),
			'empty'    => array( '', '' ),
		);
	}

	/**
	 * Formula-like text gets an apostrophe; numbers do not.
	 *
	 * @dataProvider formulas
	 * @param string $value    Input.
	 * @param string $expected Output.
	 */
	public function test_neutralize( string $value, string $expected ): void {
		$this->assertSame( $expected, Csv::neutralize( $value ) );
	}

	public function test_formula_cells_are_neutralised_and_quoted(): void {
		$this->assertSame( "\"'=1,2\"\r\n", Csv::line( array( '=1,2' ) ) );
	}

	public function test_document_has_bom_header_and_rows(): void {
		$doc = Csv::document(
			array( 'Mã số thuế', 'Tên' ),
			array(
				array(
					'tax'  => '0100112437',
					'name' => 'Công ty A',
				),
				array( '0101248141', 'B, C' ),
			)
		);
		$this->assertSame( "\xEF\xBB\xBFMã số thuế,Tên\r\n0100112437,Công ty A\r\n0101248141,\"B, C\"\r\n", $doc );
	}

	public function test_document_without_bom(): void {
		$this->assertSame( "a\r\n", Csv::document( array( 'a' ), array(), false ) );
	}
}

<?php
/**
 * Tests for the bundled Vietnamese translation.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use WcVnVatInvoice\Fields;

/**
 * The compiled catalogue loads and translates the checkout strings.
 */
final class I18nTest extends TestCase {

	private const DOMAIN = 'wc-vn-vat-invoice';

	public function tear_down(): void {
		unload_textdomain( self::DOMAIN );
		parent::tear_down();
	}

	public function test_vietnamese_catalogue_translates_the_checkout(): void {
		$mo = dirname( __DIR__, 2 ) . '/languages/wc-vn-vat-invoice-vi.mo';
		if ( ! is_readable( $mo ) ) {
			if ( false !== getenv( 'CI' ) ) {
				$this->fail( 'languages/wc-vn-vat-invoice-vi.mo was not compiled.' );
			}
			$this->markTestSkipped( 'Compile the .po file with msgfmt first.' );
		}
		$this->assertTrue( load_textdomain( self::DOMAIN, $mo ) );

		$this->assertSame( 'Xuất hóa đơn công ty', Fields::request_label() );
		$this->assertSame( 'Mã số thuế', Fields::label( 'tax_code' ) );
		$this->assertSame( 'Hộ, cá nhân kinh doanh', Fields::buyer_type_name( 'business' ) );
		$this->assertSame( 'Mã số thuế không hợp lệ, vui lòng kiểm tra lại các chữ số.', Fields::error_message( 'tax_code_checksum' ) );
	}
}

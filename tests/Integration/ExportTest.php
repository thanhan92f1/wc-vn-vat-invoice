<?php
/**
 * Tests for the export.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Tests\Integration;

use InvalidArgumentException;
use WC_Order;
use WcVnVatInvoice\Admin\ExportPage;
use WcVnVatInvoice\Export\Csv;
use WcVnVatInvoice\Export\Exporter;
use WcVnVatInvoice\OrderStore;

/**
 * Date range queries, rows and CSV output.
 */
final class ExportTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		update_option( 'timezone_string', 'Asia/Ho_Chi_Minh' );
		update_option( 'woocommerce_price_num_decimals', '0' );
	}

	/**
	 * An order created at a local date and time.
	 *
	 * @param string $local_date "Y-m-d H:i:s" in the site's time zone.
	 * @param bool   $requested  Whether it carries an invoice request.
	 * @param string $status     Order status.
	 */
	private function order_at( string $local_date, bool $requested = true, string $status = 'processing' ): WC_Order {
		$order = $this->create_order( $status );
		$order->set_date_created( $local_date );
		if ( $requested ) {
			OrderStore::set( $order, $this->details() );
		}
		$order->save();

		return $order;
	}

	/**
	 * IDs of the orders a query returns.
	 *
	 * @param array{orders: list<WC_Order>, total: int} $result Query result.
	 * @return list<int>
	 */
	private static function ids( array $result ): array {
		return array_map( static fn( WC_Order $order ): int => $order->get_id(), $result['orders'] );
	}

	public function test_query_uses_inclusive_local_days(): void {
		$before = $this->order_at( '2026-02-28 23:59:00' );
		$first  = $this->order_at( '2026-03-01 00:05:00' );
		$last   = $this->order_at( '2026-03-31 23:30:00' );
		$after  = $this->order_at( '2026-04-01 00:10:00' );

		$result = Exporter::query( '2026-03-01', '2026-03-31' );
		$this->assertSame( array( $first->get_id(), $last->get_id() ), self::ids( $result ) );
		$this->assertSame( 2, $result['total'] );
		$this->assertNotContains( $before->get_id(), self::ids( $result ) );
		$this->assertNotContains( $after->get_id(), self::ids( $result ) );
	}

	public function test_query_skips_orders_without_a_request(): void {
		$with = $this->order_at( '2026-03-10 10:00:00' );
		$this->order_at( '2026-03-10 11:00:00', false );

		$this->assertSame( array( $with->get_id() ), self::ids( Exporter::query( '2026-03-10', '2026-03-10' ) ) );
	}

	public function test_query_filters_statuses(): void {
		$processing = $this->order_at( '2026-03-10 10:00:00' );
		$pending    = $this->order_at( '2026-03-10 11:00:00', true, 'pending' );

		$this->assertSame( array( $processing->get_id() ), self::ids( Exporter::query( '2026-03-10', '2026-03-10' ) ) );
		$this->assertSame( array( $pending->get_id() ), self::ids( Exporter::query( '2026-03-10', '2026-03-10', array( 'wc-pending' ) ) ) );
	}

	public function test_query_paginates(): void {
		$a = $this->order_at( '2026-03-10 10:00:00' );
		$b = $this->order_at( '2026-03-10 11:00:00' );
		$c = $this->order_at( '2026-03-10 12:00:00' );

		$page1 = Exporter::query( '2026-03-10', '2026-03-10', array(), 2, 1 );
		$page2 = Exporter::query( '2026-03-10', '2026-03-10', array(), 2, 2 );
		$this->assertSame( array( $a->get_id(), $b->get_id() ), self::ids( $page1 ) );
		$this->assertSame( array( $c->get_id() ), self::ids( $page2 ) );
		$this->assertSame( 3, $page2['total'] );
	}

	/**
	 * Invalid ranges.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function invalid_ranges(): array {
		return array(
			'reversed'      => array( '2026-03-31', '2026-03-01' ),
			'no date'       => array( '', '2026-03-01' ),
			'wrong format'  => array( '01/03/2026', '2026-03-31' ),
			'impossible'    => array( '2026-02-30', '2026-03-31' ),
			'trailing text' => array( '2026-03-01x', '2026-03-31' ),
		);
	}

	/**
	 * Invalid ranges are refused.
	 *
	 * @dataProvider invalid_ranges
	 * @param string $from From.
	 * @param string $to   To.
	 */
	public function test_invalid_ranges_throw( string $from, string $to ): void {
		$this->expectException( InvalidArgumentException::class );
		Exporter::query( $from, $to );
	}

	public function test_sanitize_statuses(): void {
		$this->assertSame( array( 'completed', 'pending' ), Exporter::sanitize_statuses( array( 'wc-completed', 'pending', 'bogus', 'completed' ) ) );
		$this->assertSame( Exporter::default_statuses(), Exporter::sanitize_statuses( array() ) );
		$this->assertSame( Exporter::default_statuses(), Exporter::sanitize_statuses( array( 'bogus' ) ) );
	}

	public function test_row_contains_buyer_and_amounts(): void {
		$order = $this->order_at( '2026-03-10 10:00:00' );
		$row   = Exporter::row( $order );

		$this->assertSame( array_keys( Exporter::columns() ), array_keys( $row ) );
		$this->assertSame( $order->get_id(), $row['order_id'] );
		$this->assertSame( '2026-03-10 10:00:00', $row['order_date'] );
		$this->assertSame( 'processing', $row['order_status'] );
		$this->assertSame( 'company', $row['buyer_type'] );
		$this->assertSame( '0100112437', $row['tax_code'] );
		$this->assertSame( 'Lan Nguyễn', $row['billing_name'] );
		$this->assertSame( 'VND', $row['currency'] );
		$this->assertEquals( 300000, $row['total'] );
		$this->assertEquals( 0, $row['total_tax'] );
		$this->assertEquals( 300000, $row['total_excl_tax'] );
		$this->assertSame( 'Áo dài x 2', $row['items'] );
	}

	public function test_csv_document(): void {
		$this->order_at( '2026-03-10 10:00:00' );
		$this->order_at( '2026-03-11 10:00:00' );
		$this->order_at( '2026-03-12 10:00:00', false );

		$csv   = Exporter::csv( '2026-03-01', '2026-03-31' );
		$lines = explode( "\r\n", rtrim( substr( $csv, strlen( Csv::BOM ) ), "\r\n" ) );

		$this->assertStringStartsWith( Csv::BOM, $csv );
		$this->assertCount( 3, $lines );
		$this->assertStringStartsWith( 'Order ID,Order number,Order date,Order status,Buyer type,Company or buyer name,Tax code,', $lines[0] );
		$this->assertStringContainsString( ',company,Công ty TNHH Ví Dụ,0100112437,"1 Đường Thử, Quận 1, TP. Hồ Chí Minh",ketoan@example.com,', $lines[1] );
	}

	public function test_export_filters_can_add_columns(): void {
		$order = $this->order_at( '2026-03-10 10:00:00' );
		$order->update_meta_data( '_shop_note', 'extra' );
		$order->save();

		$add_column = static fn( array $columns ): array => $columns + array( 'note' => 'Note' );
		$add_value  = static fn( array $row, WC_Order $o ): array => $row + array( 'note' => $o->get_meta( '_shop_note' ) );
		add_filter( 'wc_vn_vat_invoice_export_columns', $add_column );
		add_filter( 'wc_vn_vat_invoice_export_row', $add_value, 10, 2 );

		$csv = Exporter::csv( '2026-03-10', '2026-03-10' );
		$this->assertStringContainsString( ',Note' . "\r\n", $csv );
		$this->assertStringContainsString( ',extra' . "\r\n", $csv );
	}

	public function test_download_file_name(): void {
		$this->assertSame( 'vat-invoice-requests-20260301-20260331.csv', ExportPage::filename( '2026-03-01', '2026-03-31' ) );
	}
}

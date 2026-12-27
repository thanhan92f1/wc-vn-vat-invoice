<?php
/**
 * Collects invoice requests for a date range.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Export;

use DateTimeImmutable;
use InvalidArgumentException;
use WC_Order;
use WC_Order_Item_Product;
use WcVnVatInvoice\Fields;
use WcVnVatInvoice\OrderStore;

/**
 * Builds one row per order with an invoice request; shared by the CSV
 * download and the REST endpoint.
 */
final class Exporter {

	/** Largest number of orders returned by one query. */
	public const MAX_ORDERS = 5000;

	/**
	 * Default statuses: orders worth invoicing.
	 *
	 * @return list<string> Status slugs without the "wc-" prefix.
	 */
	public static function default_statuses(): array {
		return array( 'processing', 'completed', 'on-hold' );
	}

	/**
	 * Checks a "YYYY-MM-DD" date.
	 *
	 * @param string $date Date.
	 */
	public static function is_valid_date( string $date ): bool {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );

		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Normalises status slugs, keeping only registered order statuses.
	 *
	 * @param list<string> $statuses Slugs with or without the "wc-" prefix; empty means default_statuses().
	 * @return list<string>
	 */
	public static function sanitize_statuses( array $statuses ): array {
		$registered = array_keys( wc_get_order_statuses() );
		$result     = array();
		foreach ( $statuses as $status ) {
			$slug = 'wc-' === substr( $status, 0, 3 ) ? substr( $status, 3 ) : $status;
			if ( in_array( 'wc-' . $slug, $registered, true ) && ! in_array( $slug, $result, true ) ) {
				$result[] = $slug;
			}
		}

		return array() === $result ? self::default_statuses() : $result;
	}

	/**
	 * Orders with an invoice request created between two dates (inclusive,
	 * in the site's time zone), oldest first.
	 *
	 * @param string       $from     First day, "YYYY-MM-DD".
	 * @param string       $to       Last day, "YYYY-MM-DD".
	 * @param list<string> $statuses Status slugs.
	 * @param int          $limit    Orders per page (-1 for all, capped at MAX_ORDERS).
	 * @param int          $page     Page number, from 1.
	 * @return array{orders: list<WC_Order>, total: int}
	 * @throws InvalidArgumentException When a date is malformed or the range is reversed.
	 */
	public static function query( string $from, string $to, array $statuses = array(), int $limit = -1, int $page = 1 ): array {
		if ( ! self::is_valid_date( $from ) || ! self::is_valid_date( $to ) ) {
			throw new InvalidArgumentException( 'Dates must use the YYYY-MM-DD format.' );
		}
		if ( $from > $to ) {
			throw new InvalidArgumentException( 'The start date is after the end date.' );
		}

		$limit = ( $limit <= 0 || $limit > self::MAX_ORDERS ) ? self::MAX_ORDERS : $limit;
		$tz    = wp_timezone();
		$start = new DateTimeImmutable( $from . ' 00:00:00', $tz );
		$end   = new DateTimeImmutable( $to . ' 23:59:59', $tz );

		$result = wc_get_orders(
			array(
				'type'         => 'shop_order',
				'status'       => self::sanitize_statuses( $statuses ),
				'date_created' => $start->getTimestamp() . '...' . $end->getTimestamp(),
				'meta_query'   => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => OrderStore::META_REQUESTED,
						'value' => 'yes',
					),
				),
				'orderby'      => 'date',
				'order'        => 'ASC',
				'limit'        => $limit,
				'paged'        => max( 1, $page ),
				'paginate'     => true,
			)
		);

		$orders = array();
		$total  = 0;
		if ( is_object( $result ) && isset( $result->orders ) && is_array( $result->orders ) ) {
			foreach ( $result->orders as $order ) {
				if ( $order instanceof WC_Order ) {
					$orders[] = $order;
				}
			}
			$total = isset( $result->total ) ? (int) $result->total : count( $orders );
		}

		return array(
			'orders' => $orders,
			'total'  => $total,
		);
	}

	/**
	 * Column keys and translated titles, in export order.
	 *
	 * @return array<string, string>
	 */
	public static function columns(): array {
		$labels = Fields::labels();

		return array(
			'order_id'       => __( 'Order ID', 'wc-vn-vat-invoice' ),
			'order_number'   => __( 'Order number', 'wc-vn-vat-invoice' ),
			'order_date'     => __( 'Order date', 'wc-vn-vat-invoice' ),
			'order_status'   => __( 'Order status', 'wc-vn-vat-invoice' ),
			'buyer_type'     => $labels['buyer_type'],
			'company'        => $labels['company'],
			'tax_code'       => $labels['tax_code'],
			'address'        => $labels['address'],
			'email'          => $labels['email'],
			'unit_code'      => $labels['unit_code'],
			'billing_name'   => __( 'Billing name', 'wc-vn-vat-invoice' ),
			'billing_phone'  => __( 'Billing phone', 'wc-vn-vat-invoice' ),
			'currency'       => __( 'Currency', 'wc-vn-vat-invoice' ),
			'total_excl_tax' => __( 'Total excluding tax', 'wc-vn-vat-invoice' ),
			'total_tax'      => __( 'Tax', 'wc-vn-vat-invoice' ),
			'total'          => __( 'Total', 'wc-vn-vat-invoice' ),
			'payment_method' => __( 'Payment method', 'wc-vn-vat-invoice' ),
			'items'          => __( 'Items', 'wc-vn-vat-invoice' ),
		);
	}

	/**
	 * The export row of an order, keyed like columns().
	 *
	 * @param WC_Order $order Order.
	 * @return array<string, mixed>
	 */
	public static function row( WC_Order $order ): array {
		$details  = OrderStore::get( $order );
		$created  = $order->get_date_created();
		$decimals = wc_get_price_decimals();
		$items    = array();
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof WC_Order_Item_Product ) {
				$items[] = $item->get_name() . ' x ' . wc_stock_amount( $item->get_quantity() );
			}
		}
		$total     = (float) $order->get_total();
		$total_tax = (float) $order->get_total_tax();

		$row = array(
			'order_id'       => $order->get_id(),
			'order_number'   => (string) $order->get_order_number(),
			'order_date'     => null !== $created ? $created->date_i18n( 'Y-m-d H:i:s' ) : '',
			'order_status'   => $order->get_status(),
			'buyer_type'     => $details->buyer_type,
			'company'        => $details->company,
			'tax_code'       => $details->tax_code,
			'address'        => $details->address,
			'email'          => $details->email,
			'unit_code'      => $details->unit_code,
			'billing_name'   => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'billing_phone'  => $order->get_billing_phone(),
			'currency'       => $order->get_currency(),
			'total_excl_tax' => round( $total - $total_tax, $decimals ),
			'total_tax'      => round( $total_tax, $decimals ),
			'total'          => round( $total, $decimals ),
			'payment_method' => $order->get_payment_method_title(),
			'items'          => implode( '; ', $items ),
		);

		/**
		 * Filters one export row (CSV and REST).
		 *
		 * Add keys to columns() with the wc_vn_vat_invoice_export_columns filter
		 * to export more values.
		 *
		 * @param array<string, mixed> $row   Row keyed by column.
		 * @param WC_Order             $order Order.
		 */
		return (array) apply_filters( 'wc_vn_vat_invoice_export_row', $row, $order );
	}

	/**
	 * Columns after the wc_vn_vat_invoice_export_columns filter.
	 *
	 * @return array<string, string>
	 */
	public static function filtered_columns(): array {
		/**
		 * Filters the export columns (key => title).
		 *
		 * @param array<string, string> $columns Columns.
		 */
		return (array) apply_filters( 'wc_vn_vat_invoice_export_columns', self::columns() );
	}

	/**
	 * The CSV document for a date range.
	 *
	 * @param string       $from     First day, "YYYY-MM-DD".
	 * @param string       $to       Last day, "YYYY-MM-DD".
	 * @param list<string> $statuses Status slugs.
	 * @throws InvalidArgumentException When the dates are invalid.
	 */
	public static function csv( string $from, string $to, array $statuses = array() ): string {
		$columns = self::filtered_columns();
		$rows    = array();
		foreach ( self::query( $from, $to, $statuses )['orders'] as $order ) {
			$row    = self::row( $order );
			$rows[] = array_map(
				static fn( string $key ) => $row[ $key ] ?? '',
				array_keys( $columns )
			);
		}

		return Csv::document( array_values( $columns ), $rows );
	}
}

<?php
/**
 * "VAT invoice" column and filter in the admin order list.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Admin;

use WC_Order;
use WcVnVatInvoice\Fields;
use WcVnVatInvoice\OrderStore;

/**
 * Adds a column showing the buyer and tax code of invoice requests, and a
 * dropdown to list only orders with (or without) a request. Supports the
 * HPOS order list and the legacy posts list.
 */
final class OrderList {

	/** Column key. */
	public const COLUMN = 'vn_vat_invoice';

	/** Query argument of the filter ("yes" or "no"). */
	public const FILTER = 'vn_vat_invoice';

	/**
	 * Hooks into both order list screens.
	 */
	public static function register(): void {
		// HPOS order list.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( self::class, 'render_filter' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( self::class, 'filter_hpos_query' ) );

		// Legacy posts order list.
		add_filter( 'manage_edit-shop_order_columns', array( self::class, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( self::class, 'render_column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'render_posts_filter' ) );
		add_filter( 'request', array( self::class, 'filter_posts_query' ) );
	}

	/**
	 * Adds the column before the order total (or at the end).
	 *
	 * @param mixed $columns Columns.
	 * @return array<string, string>
	 */
	public static function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$result  = array();
		foreach ( $columns as $key => $label ) {
			if ( 'order_total' === $key ) {
				$result[ self::COLUMN ] = __( 'VAT invoice', 'wc-vn-vat-invoice' );
			}
			$result[ (string) $key ] = (string) $label;
		}
		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = __( 'VAT invoice', 'wc-vn-vat-invoice' );
		}

		return $result;
	}

	/**
	 * Prints the column cell.
	 *
	 * @param mixed $column        Column key.
	 * @param mixed $order_or_post Order (HPOS) or post ID (legacy).
	 */
	public static function render_column( $column, $order_or_post ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$order = $order_or_post instanceof WC_Order ? $order_or_post : wc_get_order( is_numeric( $order_or_post ) ? (int) $order_or_post : 0 );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		echo wp_kses_post( self::cell( $order ) );
	}

	/**
	 * The cell HTML: "–" without a request, else the buyer and the tax code.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function cell( WC_Order $order ): string {
		if ( ! OrderStore::is_requested( $order ) ) {
			return '<span aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__( 'No invoice requested', 'wc-vn-vat-invoice' ) . '</span>';
		}
		$details = OrderStore::get( $order );
		$out     = '<strong>' . esc_html( '' !== $details->company ? $details->company : __( 'Invoice requested', 'wc-vn-vat-invoice' ) ) . '</strong>';
		if ( '' !== $details->tax_code ) {
			$out .= '<br><small>' . esc_html( Fields::label( 'tax_code' ) . ': ' . $details->tax_code ) . '</small>';
		}

		return $out;
	}

	/**
	 * Prints the filter dropdown (HPOS list).
	 *
	 * @param mixed $order_type Order type of the list.
	 */
	public static function render_filter( $order_type = 'shop_order' ): void {
		if ( 'shop_order' !== $order_type ) {
			return;
		}
		self::print_dropdown();
	}

	/**
	 * Prints the filter dropdown (legacy posts list).
	 *
	 * @param mixed $post_type Post type of the list.
	 */
	public static function render_posts_filter( $post_type ): void {
		if ( 'shop_order' === $post_type ) {
			self::print_dropdown();
		}
	}

	/**
	 * The selected filter value: "yes", "no" or "".
	 */
	public static function current_filter(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$value = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';

		return in_array( $value, array( 'yes', 'no' ), true ) ? $value : '';
	}

	/**
	 * Meta query for a filter value, or null for "all orders".
	 *
	 * @param string $filter "yes", "no" or "".
	 * @return array<int|string, mixed>|null
	 */
	public static function meta_query( string $filter ): ?array {
		if ( 'yes' === $filter ) {
			return array(
				array(
					'key'   => OrderStore::META_REQUESTED,
					'value' => 'yes',
				),
			);
		}
		if ( 'no' === $filter ) {
			return array(
				array(
					'key'     => OrderStore::META_REQUESTED,
					'compare' => 'NOT EXISTS',
				),
			);
		}

		return null;
	}

	/**
	 * Applies the filter to the HPOS list query.
	 *
	 * @param mixed $args wc_get_orders() arguments.
	 * @return array<string, mixed>
	 */
	public static function filter_hpos_query( $args ): array {
		$args = is_array( $args ) ? $args : array();

		return self::add_meta_query( $args, self::current_filter() );
	}

	/**
	 * Applies the filter to the legacy posts list query.
	 *
	 * @param mixed $query_vars WP query variables.
	 * @return array<string, mixed>
	 */
	public static function filter_posts_query( $query_vars ): array {
		$query_vars = is_array( $query_vars ) ? $query_vars : array();
		global $typenow;
		if ( ! is_admin() || 'shop_order' !== $typenow ) {
			return $query_vars;
		}

		return self::add_meta_query( $query_vars, self::current_filter() );
	}

	/**
	 * Adds the meta query for a filter value to query arguments.
	 *
	 * @param array<string, mixed> $args   Query arguments.
	 * @param string               $filter "yes", "no" or "".
	 * @return array<string, mixed>
	 */
	public static function add_meta_query( array $args, string $filter ): array {
		$meta_query = self::meta_query( $filter );
		if ( null === $meta_query ) {
			return $args;
		}
		$existing           = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query'] = array_merge( $existing, $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		return $args;
	}

	/**
	 * Prints the dropdown.
	 */
	private static function print_dropdown(): void {
		$current = self::current_filter();
		$options = array(
			''    => __( 'All orders (VAT invoice)', 'wc-vn-vat-invoice' ),
			'yes' => __( 'VAT invoice requested', 'wc-vn-vat-invoice' ),
			'no'  => __( 'No VAT invoice requested', 'wc-vn-vat-invoice' ),
		);
		echo '<label class="screen-reader-text" for="filter-by-vn-vat-invoice">' . esc_html__( 'Filter by VAT invoice request', 'wc-vn-vat-invoice' ) . '</label>';
		echo '<select name="' . esc_attr( self::FILTER ) . '" id="filter-by-vn-vat-invoice">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}
}

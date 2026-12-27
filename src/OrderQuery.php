<?php
/**
 * Order queries filtered by invoice request.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Builds wc_get_orders() arguments that select orders with (or without) an
 * invoice request, for both order storage back ends.
 *
 * HPOS understands a "meta_query" argument. The posts data store ignores it,
 * so for that store a custom query variable is passed instead and turned into
 * a WP_Query meta query by cpt_query().
 */
final class OrderQuery {

	/** Custom wc_get_orders() argument for the posts data store ("yes" or "no"). */
	public const QUERY_VAR = 'vn_vat_invoice';

	/**
	 * Hooks the posts data store translation.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', array( self::class, 'cpt_query' ), 10, 2 );
	}

	/**
	 * Meta query clauses for a filter value, or null for "all orders".
	 *
	 * @param string $filter "yes" (requested), "no" (not requested) or "".
	 * @return list<array<string, string>>|null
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
	 * Adds the meta query to WP_Query or HPOS query arguments.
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
	 * Adds the filter to wc_get_orders() arguments, whatever the order storage.
	 *
	 * @param array<string, mixed> $args   wc_get_orders() arguments.
	 * @param string               $filter "yes", "no" or "".
	 * @return array<string, mixed>
	 */
	public static function for_wc_get_orders( array $args, string $filter ): array {
		if ( null === self::meta_query( $filter ) ) {
			return $args;
		}
		if ( OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return self::add_meta_query( $args, $filter );
		}
		$args[ self::QUERY_VAR ] = $filter;

		return $args;
	}

	/**
	 * Turns the custom argument into a meta query for the posts data store.
	 *
	 * @param mixed $query      WP_Query arguments built by WooCommerce.
	 * @param mixed $query_vars wc_get_orders() arguments.
	 * @return mixed
	 */
	public static function cpt_query( $query, $query_vars ) {
		if ( ! is_array( $query ) || ! is_array( $query_vars ) || ! isset( $query_vars[ self::QUERY_VAR ] ) ) {
			return $query;
		}

		return self::add_meta_query( $query, (string) $query_vars[ self::QUERY_VAR ] );
	}
}

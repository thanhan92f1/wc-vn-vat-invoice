<?php
/**
 * Storage of invoice details on orders and customers.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

use WC_Order;

/**
 * Reads and writes invoice details through the WooCommerce CRUD API, so it
 * works with both order storage back ends (HPOS and posts).
 *
 * Every field is its own meta key (prefix "_vn_vat_invoice_") so other tools
 * can read them. "requested" is only stored, as "yes", when an invoice was
 * requested: orders without a request carry none of the keys.
 */
final class OrderStore {

	/** Prefix of the order meta keys. */
	public const META_PREFIX = '_vn_vat_invoice_';

	/** Meta key flagging that an invoice was requested ("yes"). */
	public const META_REQUESTED = self::META_PREFIX . 'requested';

	/** User meta key of the remembered details. */
	public const PROFILE_META = 'vn_vat_invoice_profile';

	/**
	 * The details stored on an order (requested = false when there are none).
	 *
	 * @param WC_Order $order Order.
	 */
	public static function get( WC_Order $order ): InvoiceDetails {
		if ( 'yes' !== $order->get_meta( self::META_REQUESTED ) ) {
			return new InvoiceDetails();
		}

		$data = array( 'requested' => true );
		foreach ( InvoiceDetails::FIELDS as $field ) {
			$data[ $field ] = $order->get_meta( self::META_PREFIX . $field );
		}

		return InvoiceDetails::from_array( $data );
	}

	/**
	 * Whether the order carries an invoice request.
	 *
	 * @param WC_Order $order Order.
	 */
	public static function is_requested( WC_Order $order ): bool {
		return 'yes' === $order->get_meta( self::META_REQUESTED );
	}

	/**
	 * Stores the details on the order (not saved: call $order->save()).
	 *
	 * Details with requested = false remove every key.
	 *
	 * @param WC_Order       $order   Order.
	 * @param InvoiceDetails $details Details.
	 */
	public static function set( WC_Order $order, InvoiceDetails $details ): void {
		if ( ! $details->requested ) {
			$order->delete_meta_data( self::META_REQUESTED );
			foreach ( InvoiceDetails::FIELDS as $field ) {
				$order->delete_meta_data( self::META_PREFIX . $field );
			}
			return;
		}

		$order->update_meta_data( self::META_REQUESTED, 'yes' );
		$values = $details->to_array();
		foreach ( InvoiceDetails::FIELDS as $field ) {
			if ( '' === $values[ $field ] ) {
				$order->delete_meta_data( self::META_PREFIX . $field );
			} else {
				$order->update_meta_data( self::META_PREFIX . $field, $values[ $field ] );
			}
		}
	}

	/**
	 * The details remembered for a customer, if any.
	 *
	 * @param int $user_id User ID.
	 */
	public static function get_profile( int $user_id ): ?InvoiceDetails {
		if ( $user_id <= 0 ) {
			return null;
		}
		$data = get_user_meta( $user_id, self::PROFILE_META, true );
		if ( ! is_array( $data ) || array() === $data ) {
			return null;
		}

		return InvoiceDetails::from_array( array( 'requested' => true ) + $data );
	}

	/**
	 * Remembers the details for a customer, or forgets them when null.
	 *
	 * @param int                 $user_id User ID.
	 * @param InvoiceDetails|null $details Details to remember.
	 */
	public static function set_profile( int $user_id, ?InvoiceDetails $details ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		if ( null === $details || ! $details->requested ) {
			delete_user_meta( $user_id, self::PROFILE_META );
			return;
		}

		$data = $details->to_array();
		unset( $data['requested'] );
		update_user_meta( $user_id, self::PROFILE_META, $data );
	}
}

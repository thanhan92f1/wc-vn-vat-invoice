<?php
/**
 * Invoice fields in the Checkout block (Additional Checkout Fields API).
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Checkout;

use WC_Customer;
use WC_Order;
use WP_Error;
use WP_REST_Request;
use WcVnVatInvoice\Fields;
use WcVnVatInvoice\InvoiceDetails;
use WcVnVatInvoice\OrderStore;

/**
 * Registers the fields in the "Order information" step of the Checkout block.
 *
 * WooCommerce stores additional fields under its own "_wc_other/<id>" meta
 * keys and shows them itself. To keep one source of truth, the values are
 * copied into the plugin's meta keys (see OrderStore) when the order is
 * placed and WooCommerce's copies are removed from the order.
 *
 * WooCommerce 9.8 and later evaluate conditional rules, so the fields stay
 * hidden until the customer ticks the request box. Older versions show them
 * all the time; they are still only validated and saved when it is ticked.
 */
final class BlocksCheckout {

	/** Namespace of the field IDs. */
	public const NAMESPACE = 'wc-vn-vat-invoice';

	/** Field IDs by InvoiceDetails key (plus "requested" and "remember"). */
	public const IDS = array(
		'requested'  => self::NAMESPACE . '/request',
		'buyer_type' => self::NAMESPACE . '/buyer-type',
		'company'    => self::NAMESPACE . '/company',
		'tax_code'   => self::NAMESPACE . '/tax-code',
		'address'    => self::NAMESPACE . '/address',
		'email'      => self::NAMESPACE . '/email',
		'unit_code'  => self::NAMESPACE . '/unit-code',
		'remember'   => self::NAMESPACE . '/remember',
	);

	/** Meta key prefix WooCommerce uses for contact and order fields. */
	private const WC_OTHER_PREFIX = '_wc_other/';

	/**
	 * Hooks into WooCommerce.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'register_fields' ) );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( self::class, 'validate' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'save' ), 10, 2 );
		foreach ( self::IDS as $field => $id ) {
			add_filter(
				"woocommerce_get_default_value_for_{$id}",
				static function ( $value, $group, $wc_object ) use ( $field ) {
					unset( $group );
					return self::default_value( $field, $value, $wc_object );
				},
				10,
				3
			);
		}
	}

	/**
	 * Whether this WooCommerce version can register checkout fields.
	 */
	public static function is_supported(): bool {
		return function_exists( 'woocommerce_register_additional_checkout_field' );
	}

	/**
	 * Whether this WooCommerce version evaluates conditional (JSON schema) rules.
	 */
	public static function supports_conditions(): bool {
		$controller = 'Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields';

		return class_exists( $controller ) && ( new \ReflectionClass( $controller ) )->hasMethod( 'is_conditional_field' );
	}

	/**
	 * Registers the fields.
	 */
	public static function register_fields(): void {
		if ( ! self::is_supported() ) {
			return;
		}
		$register = 'woocommerce_register_additional_checkout_field';
		foreach ( self::field_definitions( self::supports_conditions() ) as $definition ) {
			$register( $definition );
		}
	}

	/**
	 * The field definitions passed to woocommerce_register_additional_checkout_field().
	 *
	 * @param bool $conditional Whether to add conditional visibility rules.
	 * @return list<array<string, mixed>>
	 */
	public static function field_definitions( bool $conditional ): array {
		$labels       = Fields::labels();
		$buyer_types  = array();
		$hidden       = $conditional ? array( 'hidden' => self::rule_not_requested() ) : array();
		$required     = $conditional ? array( 'required' => self::rule_requested() ) : array();
		$tax_required = $conditional ? array( 'required' => self::rule_requested( array( InvoiceDetails::BUYER_COMPANY, InvoiceDetails::BUYER_BUSINESS ) ) ) : array();
		foreach ( Fields::buyer_types() as $value => $label ) {
			$buyer_types[] = array(
				'value' => $value,
				'label' => $label,
			);
		}

		$definitions = array(
			array(
				'id'       => self::IDS['requested'],
				'label'    => Fields::request_label(),
				'location' => 'order',
				'type'     => 'checkbox',
			),
			array(
				'id'       => self::IDS['buyer_type'],
				'label'    => $labels['buyer_type'],
				'location' => 'order',
				'type'     => 'select',
				'options'  => $buyer_types,
			) + $hidden + $required,
			array(
				'id'         => self::IDS['company'],
				'label'      => $labels['company'],
				'location'   => 'order',
				'type'       => 'text',
				'attributes' => array(
					'autocomplete' => 'organization',
					'maxLength'    => InvoiceDetails::MAX_TEXT_LENGTH,
				),
			) + $hidden + $required,
			array(
				'id'         => self::IDS['tax_code'],
				'label'      => $labels['tax_code'],
				'location'   => 'order',
				'type'       => 'text',
				'attributes' => array(
					'autocomplete' => 'off',
					'maxLength'    => 20,
				),
			) + $hidden + $tax_required,
			array(
				'id'         => self::IDS['address'],
				'label'      => $labels['address'],
				'location'   => 'order',
				'type'       => 'text',
				'attributes' => array(
					'maxLength' => InvoiceDetails::MAX_TEXT_LENGTH,
				),
			) + $hidden + $required,
			array(
				'id'         => self::IDS['email'],
				'label'      => $labels['email'],
				'location'   => 'order',
				'type'       => 'text',
				'attributes' => array(
					'autocomplete' => 'email',
					'maxLength'    => InvoiceDetails::MAX_EMAIL_LENGTH,
				),
			) + $hidden + $required,
			array(
				'id'         => self::IDS['unit_code'],
				'label'      => $labels['unit_code'],
				'location'   => 'order',
				'type'       => 'text',
				'attributes' => array(
					'maxLength' => 7,
				),
			) + $hidden,
			array(
				'id'       => self::IDS['remember'],
				'label'    => Fields::remember_label(),
				'location' => 'order',
				'type'     => 'checkbox',
			) + ( $conditional ? array( 'hidden' => self::rule_remember_hidden() ) : array() ),
		);

		/**
		 * Filters the Checkout block field definitions.
		 *
		 * @param list<array<string, mixed>> $definitions Arguments for woocommerce_register_additional_checkout_field().
		 * @param bool                       $conditional Whether conditional rules are supported.
		 */
		return (array) apply_filters( 'wc_vn_vat_invoice_block_fields', $definitions, $conditional );
	}

	/**
	 * JSON schema matching a checkout where the request box is not ticked.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule_not_requested(): array {
		return self::additional_fields_rule(
			array(
				self::IDS['requested'] => array( 'not' => array( 'const' => true ) ),
			)
		);
	}

	/**
	 * JSON schema matching a checkout where the request box is ticked (and,
	 * optionally, one of the given buyer types is chosen).
	 *
	 * @param list<string> $buyer_types Buyer types to require, or empty for any.
	 * @return array<string, mixed>
	 */
	private static function rule_requested( array $buyer_types = array() ): array {
		$properties = array( self::IDS['requested'] => array( 'const' => true ) );
		$required   = array( self::IDS['requested'] );
		if ( array() !== $buyer_types ) {
			$properties[ self::IDS['buyer_type'] ] = array( 'enum' => $buyer_types );
			$required[]                            = self::IDS['buyer_type'];
		}

		return self::additional_fields_rule( $properties, $required );
	}

	/**
	 * JSON schema matching a checkout where "remember" makes no sense: no
	 * invoice requested, or a guest customer.
	 *
	 * @return array<string, mixed>
	 */
	private static function rule_remember_hidden(): array {
		return array(
			'anyOf' => array(
				self::rule_not_requested(),
				array(
					'type'       => 'object',
					'properties' => array(
						'customer' => array(
							'type'       => 'object',
							'properties' => array(
								'id' => array( 'const' => 0 ),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Wraps property rules for checkout.additional_fields in a document schema.
	 *
	 * @param array<string, mixed> $properties Rules per field ID.
	 * @param list<string>         $required   Field IDs that must be present.
	 * @return array<string, mixed>
	 */
	private static function additional_fields_rule( array $properties, array $required = array() ): array {
		$additional = array(
			'type'       => 'object',
			'properties' => $properties,
		);
		if ( array() !== $required ) {
			$additional['required'] = $required;
		}

		return array(
			'type'       => 'object',
			'properties' => array(
				'checkout' => array(
					'type'       => 'object',
					'properties' => array(
						'additional_fields' => $additional,
					),
				),
			),
		);
	}

	/**
	 * Builds the details from additional field values keyed by field ID.
	 *
	 * @param array<array-key, mixed> $fields Field values.
	 */
	public static function details_from_fields( array $fields ): InvoiceDetails {
		$values = array();
		foreach ( self::IDS as $field => $id ) {
			if ( 'remember' !== $field ) {
				$values[ $field ] = $fields[ $id ] ?? '';
			}
		}

		return InvoiceDetails::from_array( $values );
	}

	/**
	 * Validates the order fields together when the checkout is submitted.
	 *
	 * @param WP_Error             $errors Errors to add to.
	 * @param array<string, mixed> $fields Values of the fields in the "order" location.
	 * @param string               $group  Always "other" for this location.
	 */
	public static function validate( $errors, $fields, $group = 'other' ): void {
		unset( $group );
		if ( ! $errors instanceof WP_Error || ! is_array( $fields ) ) {
			return;
		}
		foreach ( self::details_from_fields( $fields )->validate() as $field => $code ) {
			$errors->add( 'wc_vn_vat_invoice_' . $code, Fields::error_message( $code ) );
		}
	}

	/**
	 * Copies the submitted values into the plugin's order meta when the order is placed.
	 *
	 * @param WC_Order                               $order   Order (saved by WooCommerce afterwards).
	 * @param WP_REST_Request<array<string, mixed>> $request Checkout request.
	 */
	public static function save( $order, $request ): void {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return;
		}
		$fields  = $request->get_param( 'additional_fields' );
		$fields  = is_array( $fields ) ? $fields : array();
		$details = self::details_from_fields( $fields );

		OrderStore::set( $order, $details );
		foreach ( self::IDS as $id ) {
			$order->delete_meta_data( self::WC_OTHER_PREFIX . $id );
		}

		$customer_id = $order->get_customer_id();
		if ( $customer_id > 0 && $details->requested ) {
			$remember = InvoiceDetails::to_bool( $fields[ self::IDS['remember'] ] ?? false );
			OrderStore::set_profile( $customer_id, $remember ? $details : null );
		}
	}

	/**
	 * The remembered value of a field for a customer, used as default value.
	 *
	 * @param string $field InvoiceDetails key, "requested" or "remember".
	 * @param mixed  $value Value from earlier filters.
	 * @param mixed  $wc_object Customer or order the value is read for.
	 * @return mixed
	 */
	public static function default_value( string $field, $value, $wc_object ) {
		if ( null !== $value || ! $wc_object instanceof WC_Customer ) {
			return $value;
		}
		$profile = OrderStore::get_profile( $wc_object->get_id() );
		if ( null === $profile ) {
			return $value;
		}
		if ( 'requested' === $field || 'remember' === $field ) {
			return true;
		}

		return $profile->to_array()[ $field ] ?? $value;
	}
}

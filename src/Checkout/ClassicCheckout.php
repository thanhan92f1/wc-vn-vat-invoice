<?php
/**
 * Invoice fields in the classic (shortcode) checkout.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Checkout;

use WC_Checkout;
use WC_Order;
use WP_Error;
use WcVnVatInvoice\Fields;
use WcVnVatInvoice\InvoiceDetails;
use WcVnVatInvoice\OrderStore;
use const WcVnVatInvoice\PLUGIN_FILE;
use const WcVnVatInvoice\VERSION;

/**
 * Adds the fields as their own fieldset of `woocommerce_checkout_fields`, so
 * WooCommerce reads and sanitises the posted values like any other checkout
 * field; the fieldset is printed after the billing form.
 *
 * The fields are registered as optional because they only matter when the
 * "request an invoice" box is ticked; validate() enforces the real rules.
 */
final class ClassicCheckout {

	/** Key of the fieldset in the checkout fields array. */
	public const FIELDSET = 'vn_vat_invoice';

	/** Prefix of the posted field names. */
	public const PREFIX = 'vn_vat_invoice_';

	/** Fields shown with a "required" marker (when an invoice is requested). */
	private const MARKED_REQUIRED = array( 'buyer_type', 'company', 'address', 'email' );

	/**
	 * Hooks into the classic checkout.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'add_fields' ) );
		add_action( 'woocommerce_after_checkout_billing_form', array( self::class, 'render' ) );
		add_filter( 'woocommerce_checkout_get_value', array( self::class, 'default_value' ), 10, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'save' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * The field definitions, keyed by posted name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function field_definitions(): array {
		$labels       = Fields::labels();
		$descriptions = Fields::descriptions();
		$field_class  = array( 'form-row-wide', 'vn-vat-invoice-field' );

		$fields = array(
			self::PREFIX . 'request'    => array(
				'type'     => 'checkbox',
				'label'    => Fields::request_label(),
				'class'    => array( 'form-row-wide', 'vn-vat-invoice-request' ),
				'priority' => 10,
			),
			self::PREFIX . 'buyer_type' => array(
				'type'     => 'select',
				'label'    => $labels['buyer_type'],
				'options'  => Fields::buyer_types(),
				'default'  => InvoiceDetails::BUYER_COMPANY,
				'class'    => $field_class,
				'priority' => 20,
			),
			self::PREFIX . 'company'    => array(
				'type'         => 'text',
				'label'        => $labels['company'],
				'class'        => $field_class,
				'autocomplete' => 'organization',
				'maxlength'    => InvoiceDetails::MAX_TEXT_LENGTH,
				'priority'     => 30,
			),
			self::PREFIX . 'tax_code'   => array(
				'type'        => 'text',
				'label'       => $labels['tax_code'],
				'description' => $descriptions['tax_code'],
				'class'       => $field_class,
				'maxlength'   => 20,
				'priority'    => 40,
			),
			self::PREFIX . 'address'    => array(
				'type'      => 'text',
				'label'     => $labels['address'],
				'class'     => $field_class,
				'maxlength' => InvoiceDetails::MAX_TEXT_LENGTH,
				'priority'  => 50,
			),
			self::PREFIX . 'email'      => array(
				'type'         => 'email',
				'label'        => $labels['email'],
				'class'        => $field_class,
				'autocomplete' => 'email',
				'maxlength'    => InvoiceDetails::MAX_EMAIL_LENGTH,
				'priority'     => 60,
			),
			self::PREFIX . 'unit_code'  => array(
				'type'        => 'text',
				'label'       => $labels['unit_code'],
				'description' => $descriptions['unit_code'],
				'class'       => $field_class,
				'maxlength'   => 7,
				'priority'    => 70,
			),
		);

		if ( is_user_logged_in() ) {
			$fields[ self::PREFIX . 'remember' ] = array(
				'type'     => 'checkbox',
				'label'    => Fields::remember_label(),
				'class'    => $field_class,
				'priority' => 80,
			);
		}

		/**
		 * Filters the invoice fields of the classic checkout.
		 *
		 * @param array<string, array<string, mixed>> $fields Field definitions keyed by posted name.
		 */
		return (array) apply_filters( 'wc_vn_vat_invoice_classic_fields', $fields );
	}

	/**
	 * Adds the fieldset to the checkout fields.
	 *
	 * @param array<string, mixed> $fields Checkout fields grouped by fieldset.
	 * @return array<string, mixed>
	 */
	public static function add_fields( $fields ): array {
		$fields                   = is_array( $fields ) ? $fields : array();
		$fields[ self::FIELDSET ] = self::field_definitions();

		return $fields;
	}

	/**
	 * Prints the fieldset after the billing fields.
	 *
	 * @param WC_Checkout $checkout Checkout.
	 */
	public static function render( $checkout ): void {
		if ( ! $checkout instanceof WC_Checkout ) {
			return;
		}
		$fields = $checkout->get_checkout_fields( self::FIELDSET );
		if ( ! is_array( $fields ) || array() === $fields ) {
			return;
		}

		echo '<div class="vn-vat-invoice-fields" id="vn-vat-invoice-fields">';
		printf( '<h3>%s</h3>', esc_html( Fields::heading() ) );
		foreach ( $fields as $key => $field ) {
			$name = substr( (string) $key, strlen( self::PREFIX ) );
			if ( in_array( $name, self::MARKED_REQUIRED, true ) ) {
				// Only the marker: WooCommerce must not enforce it when no invoice is requested.
				$field['required'] = true;
			}
			woocommerce_form_field( (string) $key, $field, $checkout->get_value( (string) $key ) );
		}
		echo '</div>';
	}

	/**
	 * Prefills the fields from the details the customer asked us to remember.
	 *
	 * @param mixed  $value Value from earlier filters (null when none).
	 * @param string $input Posted field name.
	 * @return mixed
	 */
	public static function default_value( $value, $input ) {
		if ( null !== $value || ! is_string( $input ) || ! str_starts_with( $input, self::PREFIX ) ) {
			return $value;
		}
		$profile = OrderStore::get_profile( get_current_user_id() );
		if ( null === $profile ) {
			return $value;
		}

		$name = substr( $input, strlen( self::PREFIX ) );
		if ( 'request' === $name || 'remember' === $name ) {
			return 1;
		}
		$values = $profile->to_array();

		return isset( $values[ $name ] ) && is_string( $values[ $name ] ) ? $values[ $name ] : $value;
	}

	/**
	 * Builds the details from WooCommerce's posted checkout data.
	 *
	 * @param array<string, mixed> $data Posted data (see WC_Checkout::get_posted_data()).
	 */
	public static function details_from_posted( array $data ): InvoiceDetails {
		$values = array();
		foreach ( array_merge( array( 'requested' ), InvoiceDetails::FIELDS ) as $field ) {
			$key              = self::PREFIX . ( 'requested' === $field ? 'request' : $field );
			$values[ $field ] = $data[ $key ] ?? '';
		}

		return InvoiceDetails::from_array( $values );
	}

	/**
	 * Adds an error per invalid field when an invoice is requested.
	 *
	 * @param array<string, mixed> $data   Posted data.
	 * @param WP_Error             $errors Checkout errors.
	 */
	public static function validate( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof WP_Error ) {
			return;
		}
		foreach ( self::details_from_posted( $data )->validate() as $field => $code ) {
			$errors->add( self::PREFIX . $field . '_validation', Fields::error_message( $code ), array( 'id' => self::PREFIX . $field ) );
		}
	}

	/**
	 * Stores the details on the new order and remembers them if asked to.
	 *
	 * @param WC_Order             $order Order being created (saved by WooCommerce afterwards).
	 * @param array<string, mixed> $data  Posted data.
	 */
	public static function save( $order, $data ): void {
		if ( ! $order instanceof WC_Order || ! is_array( $data ) ) {
			return;
		}
		$details = self::details_from_posted( $data );
		OrderStore::set( $order, $details );

		// Ticking the request box without "remember" forgets previously saved details.
		$user_id = get_current_user_id();
		if ( $user_id > 0 && $details->requested && array_key_exists( self::PREFIX . 'remember', $data ) ) {
			$remember = InvoiceDetails::to_bool( $data[ self::PREFIX . 'remember' ] );
			OrderStore::set_profile( $user_id, $remember ? $details : null );
		}
	}

	/**
	 * Loads the script that shows the fields only when an invoice is requested.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_order_received_page() ) {
			return;
		}
		wp_enqueue_script(
			'wc-vn-vat-invoice-checkout',
			plugins_url( 'assets/js/classic-checkout.js', PLUGIN_FILE ),
			array(),
			VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}
}

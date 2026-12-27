<?php
/**
 * Translated labels for the invoice fields.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

/**
 * Field labels, buyer type names and validation messages.
 */
final class Fields {

	/**
	 * Label of the checkbox that asks for an invoice.
	 */
	public static function request_label(): string {
		return __( 'Request a VAT invoice', 'wc-vn-vat-invoice' );
	}

	/**
	 * Label of the "remember my details" checkbox.
	 */
	public static function remember_label(): string {
		return __( 'Save these invoice details for my next orders', 'wc-vn-vat-invoice' );
	}

	/**
	 * Heading shown above the invoice details.
	 */
	public static function heading(): string {
		return __( 'VAT invoice details', 'wc-vn-vat-invoice' );
	}

	/**
	 * Labels of the detail fields, keyed like InvoiceDetails::FIELDS.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'buyer_type' => __( 'Buyer type', 'wc-vn-vat-invoice' ),
			'company'    => __( 'Company or buyer name', 'wc-vn-vat-invoice' ),
			'tax_code'   => __( 'Tax code', 'wc-vn-vat-invoice' ),
			'address'    => __( 'Invoice address', 'wc-vn-vat-invoice' ),
			'email'      => __( 'E-mail for the e-invoice', 'wc-vn-vat-invoice' ),
			'unit_code'  => __( 'Budget-related unit code', 'wc-vn-vat-invoice' ),
		);
	}

	/**
	 * The label of one field.
	 *
	 * @param string $field Field name.
	 */
	public static function label( string $field ): string {
		return self::labels()[ $field ] ?? $field;
	}

	/**
	 * Help text shown under some fields in the classic checkout and the admin.
	 *
	 * @return array<string, string>
	 */
	public static function descriptions(): array {
		return array(
			'tax_code'  => __( '10 digits, or 13 digits for a branch (0123456789-001). Individuals and household businesses may enter their 12-digit citizen ID number.', 'wc-vn-vat-invoice' ),
			'unit_code' => __( 'Only for state budget-funded units: the 7-digit budget relation code.', 'wc-vn-vat-invoice' ),
		);
	}

	/**
	 * Names of the buyer types.
	 *
	 * @return array<string, string>
	 */
	public static function buyer_types(): array {
		return array(
			InvoiceDetails::BUYER_COMPANY    => __( 'Company or organisation', 'wc-vn-vat-invoice' ),
			InvoiceDetails::BUYER_BUSINESS   => __( 'Household or individual business', 'wc-vn-vat-invoice' ),
			InvoiceDetails::BUYER_INDIVIDUAL => __( 'Individual', 'wc-vn-vat-invoice' ),
		);
	}

	/**
	 * The name of a buyer type, or the raw value when unknown.
	 *
	 * @param string $type Buyer type.
	 */
	public static function buyer_type_name( string $type ): string {
		return self::buyer_types()[ $type ] ?? $type;
	}

	/**
	 * The message for a validation error code from InvoiceDetails::validate().
	 *
	 * @param string $code Error code.
	 */
	public static function error_message( string $code ): string {
		switch ( $code ) {
			case 'buyer_type_invalid':
				return __( 'Please choose the buyer type for the VAT invoice.', 'wc-vn-vat-invoice' );
			case 'company_required':
				return __( 'Please enter the company or buyer name for the VAT invoice.', 'wc-vn-vat-invoice' );
			case 'company_too_long':
				return __( 'The company or buyer name for the VAT invoice is too long.', 'wc-vn-vat-invoice' );
			case 'tax_code_required':
				return __( 'Please enter the tax code for the VAT invoice.', 'wc-vn-vat-invoice' );
			case 'tax_code_format':
				return __( 'The tax code must have 10 digits, or 13 digits for a branch (0123456789-001).', 'wc-vn-vat-invoice' );
			case 'tax_code_or_id_format':
				return __( 'Enter a 10-digit or 13-digit tax code, or a 12-digit citizen ID number.', 'wc-vn-vat-invoice' );
			case 'tax_code_checksum':
				return __( 'The tax code is not valid: please check the digits.', 'wc-vn-vat-invoice' );
			case 'tax_code_citizen_id_not_allowed':
				return __( 'A company needs its 10-digit or 13-digit tax code, not a citizen ID number.', 'wc-vn-vat-invoice' );
			case 'citizen_id_invalid':
				return __( 'The citizen ID number is not valid.', 'wc-vn-vat-invoice' );
			case 'address_required':
				return __( 'Please enter the address for the VAT invoice.', 'wc-vn-vat-invoice' );
			case 'address_too_long':
				return __( 'The address for the VAT invoice is too long.', 'wc-vn-vat-invoice' );
			case 'email_required':
				return __( 'Please enter the e-mail address that will receive the e-invoice.', 'wc-vn-vat-invoice' );
			case 'email_invalid':
				return __( 'The e-mail address for the e-invoice is not valid.', 'wc-vn-vat-invoice' );
			case 'unit_code_invalid':
				return __( 'The budget-related unit code must have 7 digits.', 'wc-vn-vat-invoice' );
			default:
				return __( 'The VAT invoice details are not valid.', 'wc-vn-vat-invoice' );
		}
	}
}

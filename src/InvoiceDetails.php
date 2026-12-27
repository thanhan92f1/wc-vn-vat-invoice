<?php
/**
 * The buyer details of a VAT invoice request.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

/**
 * Immutable value object holding what the customer entered, normalised.
 *
 * This class does not depend on WordPress, so it can be unit tested alone.
 * Validation returns error codes; Messages turns them into translated text.
 */
final class InvoiceDetails {

	/** An enterprise or organisation (doanh nghiệp, tổ chức). */
	public const BUYER_COMPANY = 'company';

	/** A household or individual business (hộ, cá nhân kinh doanh). */
	public const BUYER_BUSINESS = 'business';

	/** A private individual (cá nhân). */
	public const BUYER_INDIVIDUAL = 'individual';

	/** Buyer types in the order they are offered. */
	public const BUYER_TYPES = array( self::BUYER_COMPANY, self::BUYER_BUSINESS, self::BUYER_INDIVIDUAL );

	/** Longest buyer name and address accepted (characters). */
	public const MAX_TEXT_LENGTH = 400;

	/** Longest e-mail address accepted (RFC 5321 path limit). */
	public const MAX_EMAIL_LENGTH = 254;

	/** Fields, in display and export order. */
	public const FIELDS = array( 'buyer_type', 'company', 'tax_code', 'address', 'email', 'unit_code' );

	/**
	 * Creates the details; prefer from_array(), which normalises the values.
	 *
	 * @param bool   $requested  Whether the customer asked for an invoice.
	 * @param string $buyer_type One of BUYER_TYPES (or '' when not chosen).
	 * @param string $company    Company or buyer name.
	 * @param string $tax_code   Tax code or citizen ID, normalised.
	 * @param string $address    Address printed on the invoice.
	 * @param string $email      Address the e-invoice is sent to.
	 * @param string $unit_code  Budget-related unit code (mã ĐVQHNS), optional.
	 */
	public function __construct(
		public readonly bool $requested = false,
		public readonly string $buyer_type = '',
		public readonly string $company = '',
		public readonly string $tax_code = '',
		public readonly string $address = '',
		public readonly string $email = '',
		public readonly string $unit_code = '',
	) {
	}

	/**
	 * Builds normalised details from loosely typed input (form posts, meta, JSON).
	 *
	 * Keys: requested, buyer_type, company, tax_code, address, email, unit_code.
	 *
	 * @param array<string, mixed> $data Raw values.
	 */
	public static function from_array( array $data ): self {
		$text = static function ( string $key ) use ( $data ): string {
			$value = $data[ $key ] ?? '';
			if ( ! is_scalar( $value ) ) {
				return '';
			}
			// Collapse runs of whitespace (including new lines) into single spaces.
			return trim( (string) preg_replace( '/\s+/u', ' ', (string) $value ) );
		};

		return new self(
			self::to_bool( $data['requested'] ?? false ),
			strtolower( $text( 'buyer_type' ) ),
			$text( 'company' ),
			TaxCode::normalize( $text( 'tax_code' ) ),
			$text( 'address' ),
			strtolower( $text( 'email' ) ),
			(string) preg_replace( '/[\s.]+/u', '', $text( 'unit_code' ) ),
		);
	}

	/**
	 * Interprets checkbox-like values: true, 1, "1", "yes", "on", "true".
	 *
	 * @param mixed $value Raw value.
	 */
	public static function to_bool( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_int( $value ) ) {
			return 1 === $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( trim( $value ) ), array( '1', 'yes', 'on', 'true' ), true );
		}

		return false;
	}

	/**
	 * The values keyed like from_array() expects.
	 *
	 * @return array{requested: bool, buyer_type: string, company: string, tax_code: string, address: string, email: string, unit_code: string}
	 */
	public function to_array(): array {
		return array(
			'requested'  => $this->requested,
			'buyer_type' => $this->buyer_type,
			'company'    => $this->company,
			'tax_code'   => $this->tax_code,
			'address'    => $this->address,
			'email'      => $this->email,
			'unit_code'  => $this->unit_code,
		);
	}

	/**
	 * Whether a tax code must be given for this buyer type.
	 */
	public function tax_code_required(): bool {
		return self::BUYER_INDIVIDUAL !== $this->buyer_type;
	}

	/**
	 * Whether a 12-digit personal identification number is accepted instead
	 * of an enterprise tax code for this buyer type.
	 */
	public function citizen_id_allowed(): bool {
		return self::BUYER_COMPANY !== $this->buyer_type;
	}

	/**
	 * Checks the details of a requested invoice.
	 *
	 * Nothing is checked when no invoice is requested.
	 *
	 * @return array<string, string> Error code per field name; empty when valid.
	 */
	public function validate(): array {
		if ( ! $this->requested ) {
			return array();
		}

		$errors = array();

		if ( ! in_array( $this->buyer_type, self::BUYER_TYPES, true ) ) {
			$errors['buyer_type'] = 'buyer_type_invalid';
		}

		if ( '' === $this->company ) {
			$errors['company'] = 'company_required';
		} elseif ( mb_strlen( $this->company ) > self::MAX_TEXT_LENGTH ) {
			$errors['company'] = 'company_too_long';
		}

		$tax_code_error = $this->tax_code_error();
		if ( null !== $tax_code_error ) {
			$errors['tax_code'] = $tax_code_error;
		}

		if ( '' === $this->address ) {
			$errors['address'] = 'address_required';
		} elseif ( mb_strlen( $this->address ) > self::MAX_TEXT_LENGTH ) {
			$errors['address'] = 'address_too_long';
		}

		if ( '' === $this->email ) {
			$errors['email'] = 'email_required';
		} elseif ( strlen( $this->email ) > self::MAX_EMAIL_LENGTH || false === filter_var( $this->email, FILTER_VALIDATE_EMAIL ) ) {
			$errors['email'] = 'email_invalid';
		}

		// Budget-related unit codes (mã số đơn vị có quan hệ với ngân sách) have 7 digits.
		if ( '' !== $this->unit_code && 1 !== preg_match( '/^\d{7}$/', $this->unit_code ) ) {
			$errors['unit_code'] = 'unit_code_invalid';
		}

		return $errors;
	}

	/**
	 * The error code for the tax code field, if any.
	 */
	private function tax_code_error(): ?string {
		if ( '' === $this->tax_code ) {
			return $this->tax_code_required() ? 'tax_code_required' : null;
		}

		switch ( TaxCode::kind( $this->tax_code ) ) {
			case TaxCode::KIND_BRANCH:
				if ( str_ends_with( $this->tax_code, '-000' ) ) {
					return 'tax_code_format';
				}
				return TaxCode::is_valid_tax_code( $this->tax_code ) ? null : 'tax_code_checksum';
			case TaxCode::KIND_ENTERPRISE:
				return TaxCode::is_valid_tax_code( $this->tax_code ) ? null : 'tax_code_checksum';
			case TaxCode::KIND_CITIZEN_ID:
				if ( ! $this->citizen_id_allowed() ) {
					return 'tax_code_citizen_id_not_allowed';
				}
				return TaxCode::is_valid_citizen_id( $this->tax_code ) ? null : 'citizen_id_invalid';
			default:
				return $this->citizen_id_allowed() ? 'tax_code_or_id_format' : 'tax_code_format';
		}
	}
}

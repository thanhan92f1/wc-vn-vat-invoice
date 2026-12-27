<?php
/**
 * Vietnamese tax code (mã số thuế) and citizen ID number checks.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

/**
 * Normalises and validates buyer identifiers printed on a VAT invoice.
 *
 * Enterprise tax codes have 10 digits, the last one being a check digit
 * computed from the first nine with the modulus 11 algorithm published by the
 * General Department of Taxation:
 *
 *     N10 = 10 - (31*N1 + 29*N2 + 23*N3 + 19*N4 + 17*N5 + 13*N6 + 7*N7 + 5*N8 + 3*N9) mod 11
 *
 * A result of 10 cannot be written as one digit, so no tax code is issued for
 * such a prefix. Branches and dependent units get the parent's 10 digits
 * followed by "-" and a three-digit suffix (001-999), 13 digits in total.
 *
 * Individuals and household businesses may be identified by the 12-digit
 * personal identification number of their citizen ID card (CCCD), which
 * replaces the personal tax code. It carries no check digit, so only its shape
 * is checked: 12 digits starting with a province code from 001 to 096.
 *
 * This class does not depend on WordPress.
 */
final class TaxCode {

	/** A 10-digit tax code of an enterprise, organisation or business. */
	public const KIND_ENTERPRISE = 'enterprise';

	/** A 13-digit tax code of a branch or dependent unit ("xxxxxxxxxx-yyy"). */
	public const KIND_BRANCH = 'branch';

	/** A 12-digit personal identification number. */
	public const KIND_CITIZEN_ID = 'citizen_id';

	/** Weights applied to the first nine digits. */
	public const WEIGHTS = array( 31, 29, 23, 19, 17, 13, 7, 5, 3 );

	/**
	 * Removes the separators people type in identifiers (spaces, dots) and
	 * writes 13-digit codes in the official "xxxxxxxxxx-yyy" form.
	 *
	 * @param string $raw Text typed by the customer.
	 */
	public static function normalize( string $raw ): string {
		$code = str_replace( array( "\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2212}" ), '-', $raw );
		$code = (string) preg_replace( '/[\s.\x{00A0}]+/u', '', $code );

		if ( 1 === preg_match( '/^(\d{10})-?(\d{3})$/', $code, $m ) ) {
			return $m[1] . '-' . $m[2];
		}

		return $code;
	}

	/**
	 * Computes the check digit for the first nine digits of a tax code.
	 *
	 * @param string $nine_digits Exactly nine ASCII digits.
	 * @return int|null The check digit, or null when the prefix cannot carry
	 *                  one (the formula gives 10) or the input is malformed.
	 */
	public static function check_digit( string $nine_digits ): ?int {
		if ( 1 !== preg_match( '/^\d{9}$/', $nine_digits ) ) {
			return null;
		}

		$sum = 0;
		foreach ( self::WEIGHTS as $i => $weight ) {
			$sum += $weight * (int) $nine_digits[ $i ];
		}

		$digit = 10 - ( $sum % 11 );

		return 10 === $digit ? null : $digit;
	}

	/**
	 * Whether the code is a valid 10-digit or 13-digit enterprise tax code.
	 *
	 * @param string $code Normalised code (see normalize()).
	 */
	public static function is_valid_tax_code( string $code ): bool {
		if ( 1 !== preg_match( '/^(\d{9})(\d)(?:-(\d{3}))?$/', $code, $m ) ) {
			return false;
		}
		if ( isset( $m[3] ) && '000' === $m[3] ) {
			return false;
		}

		return self::check_digit( $m[1] ) === (int) $m[2];
	}

	/**
	 * Whether the code has the shape of a 12-digit personal identification number.
	 *
	 * @param string $code Normalised code.
	 */
	public static function is_valid_citizen_id( string $code ): bool {
		if ( 1 !== preg_match( '/^\d{12}$/', $code ) ) {
			return false;
		}
		$province = (int) substr( $code, 0, 3 );

		return $province >= 1 && $province <= 96;
	}

	/**
	 * Tells what kind of identifier the code looks like, without validating it.
	 *
	 * @param string $code Normalised code.
	 * @return string One of the KIND_* constants, or '' when it matches none.
	 */
	public static function kind( string $code ): string {
		if ( 1 === preg_match( '/^\d{10}$/', $code ) ) {
			return self::KIND_ENTERPRISE;
		}
		if ( 1 === preg_match( '/^\d{10}-\d{3}$/', $code ) ) {
			return self::KIND_BRANCH;
		}
		if ( 1 === preg_match( '/^\d{12}$/', $code ) ) {
			return self::KIND_CITIZEN_ID;
		}

		return '';
	}
}

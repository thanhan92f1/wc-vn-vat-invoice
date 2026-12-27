<?php
/**
 * Minimal RFC 4180 CSV writer.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Export;

/**
 * Writes CSV documents that open correctly in spreadsheet software.
 *
 * Text cells that a spreadsheet would treat as a formula (starting with =, +,
 * -, @, tab or carriage return) are prefixed with an apostrophe, because the
 * values come from customers ("CSV injection"). Numbers are left alone, so
 * negative amounts stay numeric.
 *
 * This class does not depend on WordPress.
 */
final class Csv {

	/** UTF-8 byte order mark: makes Excel detect UTF-8 (Vietnamese text). */
	public const BOM = "\xEF\xBB\xBF";

	/**
	 * Renders a whole document: optional BOM, header row and data rows, CRLF line endings.
	 *
	 * @param list<string>                     $header Column titles.
	 * @param iterable<array<array-key, mixed>> $rows   Rows; values are taken in order, keys are ignored.
	 * @param bool                             $bom    Whether to start with a UTF-8 byte order mark.
	 */
	public static function document( array $header, iterable $rows, bool $bom = true ): string {
		$out = ( $bom ? self::BOM : '' ) . self::line( $header );
		foreach ( $rows as $row ) {
			$out .= self::line( array_values( $row ) );
		}

		return $out;
	}

	/**
	 * Renders one record followed by CRLF.
	 *
	 * @param array<array-key, mixed> $fields Cell values (scalars or null).
	 */
	public static function line( array $fields ): string {
		$cells = array();
		foreach ( $fields as $field ) {
			$cells[] = self::cell( $field );
		}

		return implode( ',', $cells ) . "\r\n";
	}

	/**
	 * Renders one cell, quoted when needed.
	 *
	 * @param mixed $value Scalar or null; anything else becomes an empty cell.
	 */
	public static function cell( mixed $value ): string {
		if ( is_bool( $value ) ) {
			$value = $value ? '1' : '0';
		} elseif ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		} elseif ( is_string( $value ) ) {
			$value = self::neutralize( $value );
		} else {
			$value = '';
		}

		if ( '' !== $value && false !== strpbrk( $value, ",\"\r\n" ) ) {
			return '"' . str_replace( '"', '""', $value ) . '"';
		}

		return $value;
	}

	/**
	 * Prefixes text that would be evaluated as a formula with an apostrophe.
	 *
	 * @param string $value Cell text.
	 */
	public static function neutralize( string $value ): string {
		if ( '' === $value || is_numeric( $value ) ) {
			return $value;
		}
		if ( str_contains( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}

		return $value;
	}
}

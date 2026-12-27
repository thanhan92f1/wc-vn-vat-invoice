<?php
/**
 * Plugin Name:          VAT Invoice Details for WooCommerce (Vietnam)
 * Plugin URI:           https://github.com/thanhan92f1/wc-vn-vat-invoice
 * Description:          Lets customers request a Vietnamese VAT e-invoice (hóa đơn GTGT) at checkout and collects the buyer details: buyer type, name, tax code (checked with the official check digit), invoice address and e-mail. Works with the classic and block checkout; exports requests as CSV or JSON for your e-invoice software.
 * Version:              0.1.0
 * Requires at least:    6.4
 * Requires PHP:         8.1
 * Requires Plugins:     woocommerce
 * Author:               Nguyen Thanh An
 * Author URI:           https://github.com/thanhan92f1
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          wc-vn-vat-invoice
 * Domain Path:          /languages
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';

const PLUGIN_FILE = __FILE__;

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require $file;
		}
	}
);

Plugin::boot();

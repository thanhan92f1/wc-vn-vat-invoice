<?php
/**
 * Plugin bootstrap.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice;

use WcVnVatInvoice\Admin\ExportPage;
use WcVnVatInvoice\Admin\OrderEditor;
use WcVnVatInvoice\Admin\OrderList;
use WcVnVatInvoice\Checkout\BlocksCheckout;
use WcVnVatInvoice\Checkout\ClassicCheckout;
use WcVnVatInvoice\Rest\RequestsController;

/**
 * Wires the components to WordPress and WooCommerce.
 */
final class Plugin {

	/** Text domain. */
	public const TEXT_DOMAIN = 'wc-vn-vat-invoice';

	/**
	 * Called once from the main plugin file.
	 */
	public static function boot(): void {
		add_action( 'before_woocommerce_init', array( self::class, 'declare_compatibility' ) );
		add_action( 'plugins_loaded', array( self::class, 'init' ) );
		// Before WooCommerce's own init (priority 0) fires woocommerce_init,
		// where the Checkout block field labels are translated.
		add_action( 'init', array( self::class, 'load_textdomain' ), -10 );
	}

	/**
	 * Declares support for HPOS and the Cart and Checkout blocks.
	 */
	public static function declare_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PLUGIN_FILE, true );
		}
	}

	/**
	 * Loads the bundled translations.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( PLUGIN_FILE ) ) . '/languages' );
	}

	/**
	 * Registers the hooks once all plugins are loaded.
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( self::class, 'missing_woocommerce_notice' ) );
			return;
		}

		OrderQuery::register();
		ClassicCheckout::register();
		BlocksCheckout::register();
		Display::register();
		RequestsController::register();

		if ( is_admin() ) {
			OrderEditor::register();
			OrderList::register();
			ExportPage::register();
		}
	}

	/**
	 * Tells the administrator that WooCommerce is needed.
	 */
	public static function missing_woocommerce_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html__( 'VAT Invoice Details for WooCommerce needs WooCommerce to be installed and active.', 'wc-vn-vat-invoice' )
		);
	}
}

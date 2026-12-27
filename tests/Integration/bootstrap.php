<?php
/**
 * Integration test bootstrap: WordPress test suite + WooCommerce + this plugin.
 *
 * @package WcVnVatInvoice
 */

$wc_vn_vat_invoice_tests_dir = getenv( 'WP_TESTS_DIR' );
$wc_vn_vat_invoice_wc_dir    = getenv( 'WC_DIR' );
if ( false === $wc_vn_vat_invoice_tests_dir || '' === $wc_vn_vat_invoice_tests_dir || false === $wc_vn_vat_invoice_wc_dir || '' === $wc_vn_vat_invoice_wc_dir ) {
	fwrite( STDERR, "Set WP_TESTS_DIR and WC_DIR (see bin/run-integration-tests.sh).\n" );
	exit( 1 );
}

require_once $wc_vn_vat_invoice_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () use ( $wc_vn_vat_invoice_wc_dir ) {
		require $wc_vn_vat_invoice_wc_dir . '/woocommerce.php';
		require dirname( __DIR__, 2 ) . '/wc-vn-vat-invoice.php';
	}
);

tests_add_filter(
	'setup_theme',
	static function () {
		// Same as WooCommerce's own test bootstrap: create its tables and roles.
		WC_Install::install();
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();

		// Order storage under test: WC_VN_VAT_INVOICE_HPOS=1 (custom tables) or 0 (posts).
		$hpos = getenv( 'WC_VN_VAT_INVOICE_HPOS' );
		if ( '1' === $hpos ) {
			$synchronizer = wc_get_container()->get( \Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer::class );
			$synchronizer->create_database_tables();
			update_option( 'woocommerce_custom_orders_table_enabled', 'yes' );
			update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		} elseif ( '0' === $hpos ) {
			update_option( 'woocommerce_custom_orders_table_enabled', 'no' );
			update_option( 'woocommerce_custom_orders_table_data_sync_enabled', 'no' );
		}
	}
);

require $wc_vn_vat_invoice_tests_dir . '/includes/bootstrap.php';

// Instantiate the mailer now so that its hooks are part of the state the
// test suite restores after every test.
WC()->mailer();

require_once __DIR__ . '/TestCase.php';

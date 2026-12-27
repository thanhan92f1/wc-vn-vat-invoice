<?php
/**
 * WooCommerce > VAT invoices: CSV export of invoice requests.
 *
 * @package WcVnVatInvoice
 */

declare(strict_types=1);

namespace WcVnVatInvoice\Admin;

use InvalidArgumentException;
use WcVnVatInvoice\Export\Exporter;
use WcVnVatInvoice\Rest\RequestsController;

/**
 * A page with a date range form; the download is served by admin-post.php.
 */
final class ExportPage {

	/** Menu slug. */
	public const SLUG = 'wc-vn-vat-invoice';

	/** admin-post action and nonce action. */
	public const ACTION = 'wc_vn_vat_invoice_export';

	/**
	 * Hooks the page and the download handler.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_page' ), 60 );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'download' ) );
	}

	/**
	 * Adds the submenu under WooCommerce.
	 */
	public static function add_page(): void {
		add_submenu_page(
			'woocommerce',
			__( 'VAT invoice requests', 'wc-vn-vat-invoice' ),
			__( 'VAT invoices', 'wc-vn-vat-invoice' ),
			'manage_woocommerce',
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Prints the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$today = current_datetime();
		$from  = $today->modify( 'first day of this month' )->format( 'Y-m-d' );
		$to    = $today->format( 'Y-m-d' );

		echo '<div class="wrap"><h1>' . esc_html__( 'VAT invoice requests', 'wc-vn-vat-invoice' ) . '</h1>';
		echo '<p>' . esc_html__( 'Download the orders whose customers requested a VAT invoice, to issue the invoices in your e-invoice software. This plugin does not issue invoices itself.', 'wc-vn-vat-invoice' ) . '</p>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects a message.
		if ( isset( $_GET['vn_vat_invoice_error'] ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Please enter a valid date range (the start date must not be after the end date).', 'wc-vn-vat-invoice' ) . '</p></div>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<table class="form-table"><tbody>';
		echo '<tr><th scope="row"><label for="vn-vat-invoice-from">' . esc_html__( 'From', 'wc-vn-vat-invoice' ) . '</label></th>';
		echo '<td><input type="date" id="vn-vat-invoice-from" name="from" required value="' . esc_attr( $from ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="vn-vat-invoice-to">' . esc_html__( 'To', 'wc-vn-vat-invoice' ) . '</label></th>';
		echo '<td><input type="date" id="vn-vat-invoice-to" name="to" required value="' . esc_attr( $to ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Order statuses', 'wc-vn-vat-invoice' ) . '</th><td><fieldset>';
		foreach ( wc_get_order_statuses() as $status => $label ) {
			$slug = substr( (string) $status, 3 );
			echo '<label style="margin-right: 1em;"><input type="checkbox" name="status[]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, Exporter::default_statuses(), true ), true, false ) . '> ' . esc_html( (string) $label ) . '</label>';
		}
		echo '</fieldset></td></tr></tbody></table>';
		submit_button( __( 'Download CSV', 'wc-vn-vat-invoice' ) );
		echo '</form>';

		printf(
			'<p class="description">%s <code>%s</code></p>',
			esc_html__( 'The same data is available as JSON for users with the manage_woocommerce capability:', 'wc-vn-vat-invoice' ),
			esc_html( rest_url( RequestsController::NAMESPACE . RequestsController::ROUTE ) . '?from=' . $from . '&to=' . $to )
		);
		echo '</div>';
	}

	/**
	 * The download file name for a range.
	 *
	 * @param string $from First day.
	 * @param string $to   Last day.
	 */
	public static function filename( string $from, string $to ): string {
		return sprintf( 'vat-invoice-requests-%s-%s.csv', str_replace( '-', '', $from ), str_replace( '-', '', $to ) );
	}

	/**
	 * Sends the CSV file.
	 */
	public static function download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to export VAT invoice requests.', 'wc-vn-vat-invoice' ), 403 );
		}
		check_admin_referer( self::ACTION );

		$from     = isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to       = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$statuses = isset( $_POST['status'] ) && is_array( $_POST['status'] ) ? array_values( array_map( 'sanitize_key', (array) wp_unslash( $_POST['status'] ) ) ) : array();

		try {
			$csv = Exporter::csv( $from, $to, $statuses );
		} catch ( InvalidArgumentException ) {
			$args = array(
				'page'                 => self::SLUG,
				'vn_vat_invoice_error' => 1,
			);
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $from, $to ) . '"' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, not HTML.
		exit;
	}
}

<?php
/**
 * Removes the invoice details customers asked the shop to remember.
 *
 * Details stored on orders are kept: they belong to the order history the
 * shop needs for accounting.
 *
 * @package WcVnVatInvoice
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_metadata( 'user', 0, 'vn_vat_invoice_profile', '', true );

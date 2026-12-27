=== VAT Invoice Details for WooCommerce (Vietnam) ===
Contributors: thanhan92f1
Tags: woocommerce, vietnam, vat, e-invoice, tax code
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Let Vietnamese customers request a VAT e-invoice (hóa đơn GTGT) at checkout. Validates tax codes and exports the requests for your accountant.

== Description ==

Customers tick "Request a VAT invoice" (Xuất hóa đơn công ty) at checkout and enter the details needed for a Vietnamese VAT e-invoice:

* buyer type: company or organisation, household or individual business, individual;
* company or buyer name;
* tax code (mã số thuế): 10 digits, or 13 digits for a branch (0123456789-001), checked with the official modulus 11 check digit. Individuals and household businesses may enter their 12-digit citizen ID number instead (format check only);
* invoice address;
* e-mail address that receives the e-invoice (required);
* optional budget-related unit code (7 digits).

Works with the classic checkout and the Checkout block (Additional Checkout Fields API), with server-side validation in both. HPOS compatible.

For the shop:

* editable "VAT invoice details" box on the order screen;
* "VAT invoice" column and filter in the order list;
* details in order e-mails, on the order received page and in My Account;
* CSV export for a date range (WooCommerce > VAT invoices), for your e-invoice software;
* REST endpoint `GET /wp-json/wc-vn-vat-invoice/v1/requests?from=YYYY-MM-DD&to=YYYY-MM-DD` (requires manage_woocommerce);
* logged-in customers can save their details for the next orders.

Vietnamese translation included.

**This plugin does not issue invoices** and does not connect to any e-invoice provider or to the tax authority. It collects, checks and exports the buyer details only.

== Installation ==

1. Upload the plugin zip in Plugins > Add New > Upload Plugin, or run `wp plugin install wc-vn-vat-invoice-0.1.0.zip --activate`.
2. Activate it. There are no settings: the fields appear in the checkout right away.

== Frequently Asked Questions ==

= Does it issue the e-invoice? =

No. Export the requests (CSV or REST) and issue the invoices in your e-invoice software.

= Does a valid tax code mean the company exists? =

No. The check digit proves that the number is well formed, not that it is registered or active.

= Why are the fields always visible in the Checkout block? =

Hiding fields until a box is ticked needs WooCommerce 9.8 or later. On older versions the fields are always shown but are only validated and saved when the box is ticked.

= Where is the data stored? =

In order meta keys starting with `_vn_vat_invoice_`, through the WooCommerce order API (HPOS and posts storage).

== Changelog ==

= 0.1.0 =
* First release.

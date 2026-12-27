# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.1.0] - 2026-12-28

### Added

- "Request a VAT invoice" checkbox and invoice fields (buyer type, company or
  buyer name, tax code, invoice address, invoice e-mail, budget-related unit
  code) in the classic checkout and the Checkout block.
- Tax code validation: 10-digit and 13-digit (branch) codes with the modulus 11
  check digit, 12-digit citizen ID numbers (format only) for individuals and
  household businesses.
- Conditional visibility of the Checkout block fields on WooCommerce 9.8+.
- HPOS and Cart/Checkout blocks compatibility declarations; storage through the
  WooCommerce order meta API.
- Editable "VAT invoice details" box on the admin order screen, with order
  notes on changes.
- "VAT invoice" column and filter in the admin order list (HPOS and legacy).
- Invoice details on the order received page, in My Account and in order
  e-mails (HTML and plain text).
- CSV export for a date range and order statuses (WooCommerce > VAT invoices).
- REST endpoint `GET /wc-vn-vat-invoice/v1/requests` for users with
  `manage_woocommerce`.
- Optional "remember my invoice details" for logged-in customers.
- Vietnamese translation.

[Unreleased]: https://github.com/thanhan92f1/wc-vn-vat-invoice/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/thanhan92f1/wc-vn-vat-invoice/releases/tag/v0.1.0

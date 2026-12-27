# VAT Invoice Details for WooCommerce (Vietnam)

[![CI](https://github.com/thanhan92f1/wc-vn-vat-invoice/actions/workflows/ci.yml/badge.svg)](https://github.com/thanhan92f1/wc-vn-vat-invoice/actions/workflows/ci.yml)

A WooCommerce plugin for Vietnamese shops: customers tick **"Request a VAT
invoice"** (*Xuất hóa đơn công ty*) at checkout and enter the details the shop
needs to issue a VAT e-invoice (*hóa đơn GTGT / hóa đơn điện tử*). The shop sees
the requests on the order screen, in the order list and in a CSV or JSON export
that the accountant loads into their e-invoice software.

> **This plugin does not issue invoices.** It does not connect to any
> e-invoice provider or to the tax authority; it only collects, checks and
> exports the buyer details.

## Why

Vietnamese buyers who want a VAT invoice have to give the seller their name,
tax code, address and an e-mail address that receives the e-invoice. Shops
usually collect this through order notes or a phone call, and a single wrong
digit in the tax code means re-issuing the invoice. This plugin asks for the
details in proper fields, checks the tax code with the official check digit
before the order is placed, and gives the accountant a clean list.

## Features

- **Checkout fields**, shown only when the request box is ticked:
  buyer type (company or organisation / household or individual business /
  individual), company or buyer name, tax code, invoice address, invoice
  e-mail (required) and an optional budget-related unit code
  (*mã số đơn vị có quan hệ với ngân sách*, 7 digits).
- **Tax code validation**:
  - 10-digit tax codes are checked with the modulus 11 check digit published
    by the General Department of Taxation
    (`N10 = 10 − (31·N1 + 29·N2 + 23·N3 + 19·N4 + 17·N5 + 13·N6 + 7·N7 + 5·N8 + 3·N9) mod 11`);
  - 13-digit codes of branches are accepted as `0123456789-001` (also typed
    without the dash), and the first 10 digits are checked the same way;
  - individuals and household businesses may enter their 12-digit personal
    identification number (citizen ID, *CCCD*); only its format is checked
    (12 digits, province code 001-096), since it has no check digit;
  - companies must give a real tax code; individuals may leave it empty.
- **Classic checkout** (`[woocommerce_checkout]`) through the
  `woocommerce_checkout_fields` filter, and **Checkout block** through the
  Additional Checkout Fields API, with server-side validation in both.
  On WooCommerce 9.8+ the block fields appear and become required only when
  the box is ticked (conditional JSON-schema rules).
- **HPOS compatible**: data is stored with the `WC_Order` meta API and the
  plugin declares compatibility with custom order tables and the Cart and
  Checkout blocks.
- **Admin order screen**: an editable "VAT invoice details" box (with
  warnings for invalid values and an order note on every change).
- **Order list**: a "VAT invoice" column and a filter "VAT invoice requested /
  not requested" (HPOS and legacy lists).
- **Customer-facing**: details shown on the order received page, in My Account
  > Orders and in the order e-mails (HTML and plain text), to the customer and
  to the shop.
- **Export**: WooCommerce > VAT invoices downloads a CSV (UTF-8 with BOM, opens
  in Excel) for a date range and set of order statuses; the same rows are
  available as JSON from a REST endpoint for users with `manage_woocommerce`.
- **Remember details**: logged-in customers can save their invoice details
  for the next orders.
- **Translations**: English source strings with a complete Vietnamese
  translation (`languages/wc-vn-vat-invoice-vi.po`; the release zip contains
  the compiled `.mo` and `.l10n.php` files).

## Requirements

- PHP 8.1 or later
- WordPress 6.4 or later
- WooCommerce 8.0 or later (the Checkout block fields need WooCommerce 8.9+;
  conditional visibility in the block needs 9.8+)

## Installation

1. Download `wc-vn-vat-invoice-<version>.zip` from the
   [latest release](https://github.com/thanhan92f1/wc-vn-vat-invoice/releases/latest)
   and check it against `SHA256SUMS`:

   ```sh
   sha256sum -c SHA256SUMS
   ```

2. In WordPress go to **Plugins > Add New > Upload Plugin**, upload the zip and
   activate it. Or with WP-CLI:

   ```sh
   wp plugin install wc-vn-vat-invoice-0.1.0.zip --activate
   ```

There are no settings: the fields appear in the checkout right away.

## Usage

### Checkout

| Classic checkout | Checkout block |
| --- | --- |
| A "VAT invoice details" section after the billing fields. A small script hides the fields until the box is ticked (without JavaScript they stay visible). | Fields in the "Additional order information" step. On WooCommerce 8.9-9.7 they are always visible; they are only validated and saved when the box is ticked. |

Errors are shown next to the checkout like any WooCommerce error, for example
*"The tax code is not valid: please check the digits."*

### Where the data is stored

Each value is its own order meta key, so other tools can read it:

| Meta key | Value |
| --- | --- |
| `_vn_vat_invoice_requested` | `yes` (absent when no invoice was requested) |
| `_vn_vat_invoice_buyer_type` | `company`, `business` or `individual` |
| `_vn_vat_invoice_company` | Company or buyer name |
| `_vn_vat_invoice_tax_code` | Normalised tax code (`0123456789`, `0123456789-001`) or citizen ID |
| `_vn_vat_invoice_address` | Invoice address |
| `_vn_vat_invoice_email` | E-mail for the e-invoice (lower case) |
| `_vn_vat_invoice_unit_code` | Budget-related unit code |

Orders placed through the Checkout block are copied into the same keys, and
WooCommerce's own `_wc_other/wc-vn-vat-invoice/*` copies are removed, so both
checkouts produce identical data. Remembered details are stored in the user
meta key `vn_vat_invoice_profile` (deleted when the plugin is uninstalled).

### CSV export

**WooCommerce > VAT invoices**: choose the first and last order date (inclusive,
in the site's time zone) and the order statuses (processing, completed and on
hold by default), then **Download CSV**. Columns: order ID and number, date,
status, buyer type, name, tax code, address, e-mail, unit code, billing name
and phone, currency, total excluding tax, tax, total, payment method and items.

Tax codes start with a zero: when you open the file in a spreadsheet, import
the tax code column as *text* so the leading zero is kept. Cells that a
spreadsheet would run as a formula are prefixed with an apostrophe.

### REST API

```http
GET /wp-json/wc-vn-vat-invoice/v1/requests?from=2026-03-01&to=2026-03-31
```

| Parameter | Description |
| --- | --- |
| `from`, `to` | Required. First and last order date, `YYYY-MM-DD`, inclusive. |
| `status` | Optional array of order statuses (default `processing`, `completed`, `on-hold`). |
| `page`, `per_page` | Paging; `per_page` defaults to 100 (max 500). `X-WP-Total` and `X-WP-TotalPages` headers are set. |

The user needs the `manage_woocommerce` capability. With an
[application password](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/):

```sh
# APP_PASSWORD holds the application password of the "accountant" user.
curl --user "accountant:${APP_PASSWORD}" \
  "https://shop.example.com/wp-json/wc-vn-vat-invoice/v1/requests?from=2026-03-01&to=2026-03-31&status[]=completed"
```

```json
[
  {
    "order_id": 1234,
    "order_number": "1234",
    "order_date": "2026-03-10 09:41:00",
    "order_status": "completed",
    "buyer_type": "company",
    "company": "Công ty TNHH Ví Dụ",
    "tax_code": "0100112437",
    "address": "1 Đường Thử, Quận 1, TP. Hồ Chí Minh",
    "email": "ketoan@example.com",
    "unit_code": "",
    "billing_name": "Lan Nguyễn",
    "billing_phone": "0900000000",
    "currency": "VND",
    "total_excl_tax": 300000,
    "total_tax": 0,
    "total": 300000,
    "payment_method": "Bank transfer",
    "items": "Áo dài x 2"
  }
]
```

### Hooks for developers

| Hook | Type | Use |
| --- | --- | --- |
| `wc_vn_vat_invoice_classic_fields` | filter | Change the classic checkout field definitions. |
| `wc_vn_vat_invoice_block_fields` | filter | Change the Checkout block field definitions. |
| `wc_vn_vat_invoice_export_columns` | filter | Add or rename export columns (key => title). |
| `wc_vn_vat_invoice_export_row` | filter | Add values to an export row (CSV and REST). |

## Limitations

- It does **not** issue, sign or send invoices and does not talk to any
  e-invoice provider or to the tax authority. Use the export with your
  e-invoice software.
- The tax code check proves that the number is well formed, not that it is
  registered or active. Look it up with the tax authority if that matters.
- Citizen ID numbers have no check digit, so only their format is checked.
- In the Checkout block on WooCommerce 8.9-9.7 the fields are always visible
  (that WooCommerce version cannot hide fields conditionally). The block's
  "remember" box is shown to guests there too, but only works for customers
  with an account.
- WooCommerce versions before 8.9 have no API for Checkout block fields: use
  the classic checkout there.
- It does not add the details to WordPress's personal data export/erase
  tools; the details live in normal order meta and user meta.
- It is independent of the address and payment plugins for Vietnam (for
  example wc-vietnam-address or wc-vietqr-gateway) and does not change the
  billing address fields.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md). CI runs PHP_CodeSniffer with the
WordPress Coding Standards, PHPStan level 8 with WordPress and WooCommerce
stubs, PHPUnit unit tests on PHP 8.1-8.4, integration tests inside the
WordPress test suite with WooCommerce (HPOS on and off, oldest and latest
supported versions), an end-to-end smoke test of the release zip (orders
placed over HTTP through both checkouts) and gitleaks.

## Tóm tắt tiếng Việt

Plugin WooCommerce cho cửa hàng Việt Nam: khách tích **"Xuất hóa đơn công ty"**
khi thanh toán và nhập thông tin để cửa hàng lập hóa đơn GTGT điện tử: loại
người mua (doanh nghiệp / hộ, cá nhân kinh doanh / cá nhân), tên công ty hoặc
người mua, mã số thuế, địa chỉ, email nhận hóa đơn (bắt buộc) và mã số đơn vị
có quan hệ với ngân sách (không bắt buộc).

- Mã số thuế 10 số được kiểm tra bằng chữ số kiểm tra (modulo 11) theo công
  thức của Tổng cục Thuế; mã 13 số của chi nhánh dạng `0123456789-001`; cá
  nhân và hộ kinh doanh có thể nhập số định danh cá nhân (CCCD) 12 số.
- Hỗ trợ trang thanh toán cổ điển và trang thanh toán dạng khối (Checkout
  block), tương thích HPOS.
- Quản trị: sửa thông tin trong trang đơn hàng, cột và bộ lọc "Hóa đơn GTGT"
  trong danh sách đơn, xuất CSV theo khoảng ngày cho kế toán, REST API trả
  JSON (cần quyền `manage_woocommerce`).
- Hiển thị cho khách ở trang cảm ơn, Tài khoản > Đơn hàng và email đơn hàng;
  khách có tài khoản có thể lưu thông tin cho lần mua sau.
- Có sẵn bản dịch tiếng Việt.

**Giới hạn:** plugin **không** tự phát hành hóa đơn và không kết nối với nhà
cung cấp hóa đơn điện tử hay cơ quan thuế; chỉ thu thập, kiểm tra và xuất dữ
liệu để kế toán lập hóa đơn trên phần mềm của mình. Việc kiểm tra mã số thuế
chỉ xác nhận đúng định dạng, không xác nhận doanh nghiệp đang hoạt động.

## License

[GPL-2.0-or-later](LICENSE), like WordPress and WooCommerce.

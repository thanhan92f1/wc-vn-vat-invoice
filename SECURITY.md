# Security Policy

## Supported versions

Only the latest released minor version receives security fixes.

## Reporting a vulnerability

Please do **not** open a public issue for security problems.

Report it privately through GitHub's
[private vulnerability reporting](https://github.com/thanhan92f1/wc-vn-vat-invoice/security/advisories/new)
("Security" tab -> "Report a vulnerability"). You should get a first answer within
7 days. Once a fix is available a security advisory will be published and you will
be credited unless you prefer otherwise.

In scope, for example: showing one customer's invoice details (tax code,
address, e-mail) to another visitor, reading the export or the REST endpoint
without the `manage_woocommerce` capability, stored XSS through invoice fields
in the admin, e-mails or order pages, CSV formula injection that the export does
not neutralise, and changing an order's invoice details without permission.

Out of scope: the plugin does not issue invoices or contact any e-invoice
provider, and a well-formed tax code is not proof that the company exists.

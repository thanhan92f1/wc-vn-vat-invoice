# Contributing

Thanks for taking the time to contribute!

## Development setup

```sh
git clone https://github.com/thanhan92f1/wc-vn-vat-invoice.git
cd wc-vn-vat-invoice
composer install
```

The plugin has no runtime Composer dependencies: Composer only installs the
development tools.

## Checks

These run in CI and must pass before a pull request is merged:

```sh
composer lint      # PHP_CodeSniffer with the WordPress Coding Standards
composer analyse   # PHPStan level 8 with WordPress and WooCommerce stubs
composer test      # PHPUnit unit tests (no WordPress needed)
```

Integration tests run inside the official WordPress test suite with
WooCommerce loaded, against MySQL. `bin/run-integration-tests.sh [wp] [wc]`
sets everything up the way CI does; it needs a disposable database. Set
`WC_VN_VAT_INVOICE_HPOS=1` or `0` to choose the order storage.

`bin/build-zip.sh` builds the release zip and `bin/smoke-test-zip.sh` installs
it in a throwaway site and places orders through both checkouts over HTTP.

## Validation rules

`src/TaxCode.php` and `src/InvoiceDetails.php` do not depend on WordPress. Any
change there needs a unit test. Test vectors for the check digit must come from
the published formula or from real, publicly listed tax codes, never from this
code's own output.

## Translations

Source strings are English. When you add or change a string, update
`languages/wc-vn-vat-invoice-vi.po` too: CI fails when a string has no
Vietnamese translation. Translations into other languages are welcome as new
`.po` files.

## Pull requests

1. Keep changes focused; one topic per pull request.
2. Add or update tests for behaviour changes.
3. Add a line to the `Unreleased` section of `CHANGELOG.md`.

The version in the plugin header, the `VERSION` constant and `Stable tag` in
`readme.txt` must match; the build refuses to run otherwise. Releases are
built by the `Release` workflow when a `v*` tag is pushed.

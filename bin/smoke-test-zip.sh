#!/usr/bin/env bash
#
# Installs WooCommerce and the built zip into a throwaway WordPress site with
# WP-CLI, then places real orders over HTTP: one through the Checkout block's
# Store API and one through the classic shortcode checkout, and checks what
# was stored, shown and exported.
#
# Usage: bin/smoke-test-zip.sh <zip> <wordpress-path>
# Needs WP-CLI (installed if missing), MySQL (DB_* variables), curl, jq and php.

set -euo pipefail

ZIP="$(realpath "${1:?Usage: smoke-test-zip.sh <zip> <wordpress-path>}")"
WP_PATH="${2:?Usage: smoke-test-zip.sh <zip> <wordpress-path>}"
PORT="${PORT:-8089}"
URL="http://127.0.0.1:${PORT}"
DB_NAME="${DB_NAME:-wordpress}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
DB_HOST="${DB_HOST:-127.0.0.1}"
WORK="$(mktemp -d)"

if ! command -v wp >/dev/null 2>&1; then
    curl -fsSL --retry 5 --retry-all-errors --retry-delay 5 -o /tmp/wp-cli.phar \
        https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
    chmod +x /tmp/wp-cli.phar
    sudo mv /tmp/wp-cli.phar /usr/local/bin/wp
fi
WP=(wp --path="$WP_PATH")

"${WP[@]}" core download --force --quiet
"${WP[@]}" config create --dbname="$DB_NAME" --dbuser="$DB_USER" --dbpass="$DB_PASS" \
    --dbhost="$DB_HOST" --skip-check --force
"${WP[@]}" core install --url="$URL" --title="Smoke test" --admin_user=admin \
    --admin_password="$(openssl rand -hex 16)" --admin_email=admin@example.com --skip-email
"${WP[@]}" plugin install woocommerce --activate
# WooCommerce schedules a redirect to its setup wizard on activation; WP-CLI
# stops any later command that triggers it (silently, exit code 0).
"${WP[@]}" transient delete _wc_activation_redirect
# New stores start in "coming soon" mode, which hides every page from visitors.
"${WP[@]}" option update woocommerce_coming_soon no
"${WP[@]}" plugin install "$ZIP" --activate
"${WP[@]}" plugin list --fields=name,status,version
"${WP[@]}" plugin is-active wc-vn-vat-invoice || { echo "the plugin is not active" >&2; exit 1; }

"${WP[@]}" option update woocommerce_currency VND
"${WP[@]}" option update woocommerce_price_num_decimals 0
"${WP[@]}" option update woocommerce_default_country VN
"${WP[@]}" option update woocommerce_bacs_settings --format=json '{"enabled":"yes","title":"Bank transfer"}'

PRODUCT_ID="$("${WP[@]}" eval '
    $p = new WC_Product_Simple();
    $p->set_name( "Smoke test product" );
    $p->set_regular_price( "125000" );
    $p->set_virtual( true );
    echo $p->save();
')"
CLASSIC_PAGE="$("${WP[@]}" post create --post_type=page --post_status=publish --post_title="Classic checkout" \
    --post_content='<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->' --porcelain)"

php -S "127.0.0.1:${PORT}" -t "$WP_PATH" >/tmp/php-server.log 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
    curl -fs -o /dev/null "${URL}/" && break
    sleep 1
done

FAILURES=0
contains() { grep -qF -- "$1" <<<"$2" && echo yes || echo no; }
check() { # name expected actual
    if [[ "$2" == "$3" ]]; then echo "ok   - $1"; else echo "FAIL - $1 (expected '$2', got '$3')"; FAILURES=$((FAILURES + 1)); fi
}
order_meta() { # order-id key
    "${WP[@]}" eval "echo wc_get_order( $1 )->get_meta( '$2' );"
}

# ---------------------------------------------------------------- Store API
JAR="${WORK}/blocks.jar"
store() { # method route [json]
    local method="$1" route="$2" body="${3:-}"
    curl -sS -b "$JAR" -c "$JAR" -X "$method" -H 'Content-Type: application/json' \
        -H "Nonce: ${NONCE:-}" -D "${WORK}/headers" ${body:+--data "$body"} "${URL}/?rest_route=${route}"
}
store GET /wc/store/v1/cart >/dev/null
NONCE="$(grep -i '^nonce:' "${WORK}/headers" | tail -n 1 | cut -d' ' -f2 | tr -d '\r')"
store POST /wc/store/v1/cart/add-item "{\"id\":${PRODUCT_ID},\"quantity\":2}" >/dev/null

checkout_body() { # tax-code
    jq -n --arg tax "$1" '{
        billing_address: {
            first_name: "Lan", last_name: "Nguyen", company: "", address_1: "1 Duong Thu",
            address_2: "", city: "Ha Noi", state: "", postcode: "", country: "VN",
            email: "customer@example.com", phone: "0900000000"
        },
        payment_method: "bacs",
        additional_fields: {
            "wc-vn-vat-invoice/request": true,
            "wc-vn-vat-invoice/buyer-type": "company",
            "wc-vn-vat-invoice/company": "Cong ty TNHH Vi Du",
            "wc-vn-vat-invoice/tax-code": $tax,
            "wc-vn-vat-invoice/address": "1 Duong Thu, Quan 1, TP HCM",
            "wc-vn-vat-invoice/email": "ketoan@example.com",
            "wc-vn-vat-invoice/unit-code": ""
        }
    }'
}

REJECTED="$(store POST /wc/store/v1/checkout "$(checkout_body 0100112438)")"
echo "$REJECTED" | jq -c '{code, message}' || echo "$REJECTED"
check "Store API rejects a bad tax code" "yes" "$(contains 'The tax code is not valid' "$REJECTED")"

PLACED="$(store POST /wc/store/v1/checkout "$(checkout_body '0100 112 437')")"
echo "$PLACED" | jq -c '{order_id, status, code, message}' || echo "$PLACED"
BLOCK_ORDER="$(jq -r '.order_id // empty' <<<"$PLACED")"
check "Store API order placed" "yes" "$([[ -n "$BLOCK_ORDER" && "$BLOCK_ORDER" != 0 ]] && echo yes || echo no)"
if [[ -n "$BLOCK_ORDER" ]]; then
    check "block order: requested flag" "yes" "$(order_meta "$BLOCK_ORDER" _vn_vat_invoice_requested)"
    check "block order: normalised tax code" "0100112437" "$(order_meta "$BLOCK_ORDER" _vn_vat_invoice_tax_code)"
    check "block order: WooCommerce copy removed" "" "$(order_meta "$BLOCK_ORDER" '_wc_other/wc-vn-vat-invoice/tax-code')"
    RECEIVED="$(curl -sSL -b "$JAR" "$(jq -r '.payment_result.redirect_url' <<<"$PLACED")")"
    check "order received page shows the invoice details" "yes" "$(contains 'VAT invoice details' "$RECEIVED")"
    check "order received page shows the tax code" "yes" "$(contains '0100112437' "$RECEIVED")"
fi

# ---------------------------------------------------------- Classic checkout
JAR="${WORK}/classic.jar"
curl -sS -b "$JAR" -c "$JAR" -o /dev/null "${URL}/?add-to-cart=${PRODUCT_ID}&quantity=1"
PAGE="$(curl -sS -b "$JAR" -c "$JAR" "${URL}/?page_id=${CLASSIC_PAGE}")"
check "classic checkout shows the fieldset" "yes" "$(contains 'id="vn-vat-invoice-fields"' "$PAGE")"
check "classic checkout loads the toggle script" "yes" "$(contains 'classic-checkout.js' "$PAGE")"
CHECKOUT_NONCE="$(grep -oE 'name="woocommerce-process-checkout-nonce" value="[^"]+"' <<<"$PAGE" | sed 's/.*value="//; s/"$//' | head -n 1)"

classic_post() { # tax-code
    curl -sS -b "$JAR" -c "$JAR" "${URL}/?wc-ajax=checkout" \
        --data-urlencode "billing_first_name=Minh" --data-urlencode "billing_last_name=Tran" \
        --data-urlencode "billing_country=VN" --data-urlencode "billing_address_1=2 Duong Thu" \
        --data-urlencode "billing_city=Da Nang" --data-urlencode "billing_phone=0911111111" \
        --data-urlencode "billing_email=buyer@example.com" --data-urlencode "payment_method=bacs" \
        --data-urlencode "woocommerce-process-checkout-nonce=${CHECKOUT_NONCE}" \
        --data-urlencode "vn_vat_invoice_request=1" --data-urlencode "vn_vat_invoice_buyer_type=business" \
        --data-urlencode "vn_vat_invoice_company=Ho kinh doanh Vi Du" --data-urlencode "vn_vat_invoice_tax_code=$1" \
        --data-urlencode "vn_vat_invoice_address=2 Duong Thu, Da Nang" \
        --data-urlencode "vn_vat_invoice_email=hkd@example.com" --data-urlencode "vn_vat_invoice_unit_code="
}

BAD="$(classic_post 12345)"
check "classic checkout rejects a malformed code" "failure" "$(jq -r .result <<<"$BAD")"
check "classic checkout explains the error" "yes" "$(contains 'citizen ID number' "$BAD")"

GOOD="$(classic_post 001095012345)"
echo "$GOOD" | jq -c '{result, redirect}' || echo "$GOOD"
check "classic checkout succeeds" "success" "$(jq -r .result <<<"$GOOD")"
CLASSIC_ORDER="$("${WP[@]}" eval 'echo wc_get_orders( array( "limit" => 1, "orderby" => "id", "order" => "DESC", "return" => "ids" ) )[0];')"
check "classic order: buyer type" "business" "$(order_meta "$CLASSIC_ORDER" _vn_vat_invoice_buyer_type)"
check "classic order: citizen ID" "001095012345" "$(order_meta "$CLASSIC_ORDER" _vn_vat_invoice_tax_code)"

# ------------------------------------------------------------ Export and REST
TODAY="$("${WP[@]}" eval 'echo current_datetime()->format( "Y-m-d" );')"
# Bank transfer orders wait on hold, which the export includes by default.
CSV="$("${WP[@]}" eval "echo \WcVnVatInvoice\Export\Exporter::csv( '${TODAY}', '${TODAY}' );")"
check "CSV has a header and two orders" "3" "$(printf '%s' "$CSV" | tr -d '\r' | grep -c .)"
REST="$("${WP[@]}" --user=admin eval "
    \$r = new WP_REST_Request( 'GET', '/wc-vn-vat-invoice/v1/requests' );
    \$r->set_query_params( array( 'from' => '${TODAY}', 'to' => '${TODAY}' ) );
    echo wp_json_encode( rest_do_request( \$r )->get_data() );
")"
check "REST lists both orders" "2" "$(jq length <<<"$REST")"
check "REST row has the tax code" "yes" "$(contains '"tax_code":"0100112437"' "$REST")"

echo "# ${FAILURES} failure(s)"
[[ "$FAILURES" -eq 0 ]] || { echo "--- PHP server log"; tail -n 50 /tmp/php-server.log; exit 1; }

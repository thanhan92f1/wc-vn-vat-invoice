#!/usr/bin/env bash
#
# Runs the integration tests inside the official WordPress test suite with
# WooCommerce loaded.
#
# Downloads wordpress-develop at the requested version (and installs its
# Composer dependencies so PHPUnit matches that WordPress version), downloads
# WooCommerce, compiles the bundled translations, points the suite at a MySQL
# database and runs tests/Integration.
#
# The database is wiped by the WordPress test installer: use a throwaway one.
#
# Usage: bin/run-integration-tests.sh [<wordpress-version>|latest] [<woocommerce-version>|latest]
# Environment: DB_NAME, DB_USER, DB_PASS, DB_HOST, WP_DEVELOP_DIR, WP_CORE_DIR, WC_DIR

set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_VERSION="${1:-latest}"
WC_VERSION="${2:-latest}"
WP_DEVELOP_DIR="${WP_DEVELOP_DIR:-/tmp/wordpress-develop}"
WC_DIR="${WC_DIR:-/tmp/woocommerce}"
WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"
DB_NAME="${DB_NAME:-wordpress_test}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
DB_HOST="${DB_HOST:-127.0.0.1}"

fetch() {
    curl -fsSL --retry 5 --retry-all-errors --retry-delay 5 "$@"
}

if [[ "$WP_VERSION" == "latest" ]]; then
    WP_VERSION="$(fetch https://api.wordpress.org/core/version-check/1.7/ | jq -r '.offers[0].version')"
fi

# wordpress-develop tags every release as x.y.z (7.2.0, not 7.2); pick the newest
# patch release of the requested branch, or the exact version if one was given.
WP_TAG="$(git ls-remote --tags --refs https://github.com/WordPress/wordpress-develop.git "refs/tags/${WP_VERSION}*" \
    | sed 's#.*refs/tags/##' \
    | grep -E "^${WP_VERSION//./\\.}(\.[0-9]+)?\$" \
    | sort -V | tail -n 1 || true)"
if [[ -z "$WP_TAG" ]]; then
    echo "No wordpress-develop tag found for ${WP_VERSION}" >&2
    exit 1
fi
echo "Testing against WordPress ${WP_TAG}"

if [[ ! -f "${WP_DEVELOP_DIR}/wp-tests-config-sample.php" ]]; then
    mkdir -p "$WP_DEVELOP_DIR"
    fetch "https://github.com/WordPress/wordpress-develop/archive/refs/tags/${WP_TAG}.tar.gz" \
        | tar -xz --strip-components=1 -C "$WP_DEVELOP_DIR"
fi
composer install --working-dir="$WP_DEVELOP_DIR" --no-interaction --no-progress

# The test suite comes from wordpress-develop, but WordPress itself is the built
# release: wordpress-develop/src lacks the generated script and block assets
# that WooCommerce loads. Release archives drop a trailing ".0" (7.2.0 -> 7.2).
if [[ ! -f "${WP_CORE_DIR}/wp-settings.php" ]]; then
    mkdir -p "$WP_CORE_DIR"
    fetch "https://wordpress.org/wordpress-${WP_TAG%.0}.tar.gz" | tar -xz --strip-components=1 -C "$WP_CORE_DIR"
fi

if [[ ! -f "${WC_DIR}/woocommerce.php" ]]; then
    if [[ "$WC_VERSION" == "latest" ]]; then
        WC_ZIP_URL="https://downloads.wordpress.org/plugin/woocommerce.latest-stable.zip"
    else
        WC_ZIP_URL="https://downloads.wordpress.org/plugin/woocommerce.${WC_VERSION}.zip"
    fi
    fetch -o /tmp/woocommerce.zip "$WC_ZIP_URL"
    rm -rf "$WC_DIR"
    mkdir -p "$(dirname "$WC_DIR")"
    unzip -q /tmp/woocommerce.zip -d /tmp/woocommerce-unzip
    mv /tmp/woocommerce-unzip/woocommerce "$WC_DIR"
fi
echo "Testing against WooCommerce $(sed -n 's/^ \* Version: *//p' "${WC_DIR}/woocommerce.php")"

# The translation test loads the compiled catalogue.
if command -v msgfmt >/dev/null 2>&1; then
    for po in "${PLUGIN_DIR}"/languages/*.po; do
        msgfmt --check -o "${po%.po}.mo" "$po"
    done
fi

sed -e "s|youremptytestdbnamehere|${DB_NAME}|" \
    -e "s|yourusernamehere|${DB_USER}|" \
    -e "s|yourpasswordhere|${DB_PASS}|" \
    -e "s|'localhost'|'${DB_HOST}'|" \
    -e "s|^\([[:space:]]*\)define( 'ABSPATH'.*|\1define( 'ABSPATH', '${WP_CORE_DIR%/}/' );|" \
    "${WP_DEVELOP_DIR}/wp-tests-config-sample.php" > "${WP_DEVELOP_DIR}/wp-tests-config.php"

grep -q "^[[:space:]]*define( 'ABSPATH', '${WP_CORE_DIR%/}/' );" "${WP_DEVELOP_DIR}/wp-tests-config.php" \
    || { echo "could not point ABSPATH at ${WP_CORE_DIR}" >&2; exit 1; }

export WP_TESTS_DIR="${WP_DEVELOP_DIR}/tests/phpunit"
export WC_DIR
"${WP_DEVELOP_DIR}/vendor/bin/phpunit" -c "${PLUGIN_DIR}/phpunit-integration.xml.dist"

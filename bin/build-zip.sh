#!/usr/bin/env bash
#
# Builds the installable plugin zip and SHA256SUMS into dist/.
#
# The sources come from `git archive`, so development files marked
# export-ignore in .gitattributes (tests, CI, tooling) are left out and only
# committed files are shipped. Translations are compiled into .mo files
# (gettext's msgfmt) and .l10n.php files (WP-CLI, downloaded if missing).
#
# Usage: bin/build-zip.sh [<version>]   (defaults to the version in the plugin header)

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="wc-vn-vat-invoice"
HEADER_VERSION="$(sed -n 's/^ \* Version: *//p' "${ROOT}/${SLUG}.php")"
VERSION="${1:-$HEADER_VERSION}"
BUILD="${ROOT}/build/${SLUG}"

fail() { echo "error: $*" >&2; exit 1; }

# Every place that carries the version must agree before anything is shipped.
[[ "$HEADER_VERSION" == "$VERSION" ]] || fail "plugin header says ${HEADER_VERSION}, expected ${VERSION}"
grep -q "^const VERSION = '${VERSION}';\$" "${ROOT}/${SLUG}.php" || fail "VERSION constant is not ${VERSION}"
grep -q "^Stable tag: ${VERSION}\$" "${ROOT}/readme.txt" || fail "readme.txt Stable tag is not ${VERSION}"

command -v msgfmt >/dev/null 2>&1 || fail "msgfmt (gettext) is required"
if command -v wp >/dev/null 2>&1; then
    WP=(wp)
else
    curl -fsSL --retry 5 --retry-all-errors --retry-delay 5 -o /tmp/wp-cli.phar \
        https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar
    WP=(php /tmp/wp-cli.phar)
fi

rm -rf "${ROOT}/build" "${ROOT}/dist"
mkdir -p "${ROOT}/build" "${ROOT}/dist"
git -C "$ROOT" archive --format=tar --prefix="${SLUG}/" HEAD | tar -x -C "${ROOT}/build"

for po in "${BUILD}"/languages/*.po; do
    msgfmt --check -o "${po%.po}.mo" "$po"
done
"${WP[@]}" i18n make-php "${BUILD}/languages" --allow-root

for file in "${SLUG}.php" readme.txt LICENSE uninstall.php assets/js/classic-checkout.js \
    src/Plugin.php src/TaxCode.php languages/${SLUG}-vi.po languages/${SLUG}-vi.mo languages/${SLUG}-vi.l10n.php; do
    [[ -f "${BUILD}/${file}" ]] || fail "missing ${file} in the build"
done
for dev in tests bin .github composer.json phpcs.xml.dist phpstan.neon.dist phpunit.xml.dist; do
    [[ ! -e "${BUILD}/${dev}" ]] || fail "${dev} must not be shipped"
done

# Every shipped PHP file must at least parse.
find "$BUILD" -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null

(cd "${ROOT}/build" && zip -qr "../dist/${SLUG}-${VERSION}.zip" "$SLUG")
(cd "${ROOT}/dist" && sha256sum "${SLUG}-${VERSION}.zip" > SHA256SUMS && cat SHA256SUMS)
unzip -l "${ROOT}/dist/${SLUG}-${VERSION}.zip"

#!/usr/bin/env bash
#
# Idempotent bootstrap of the TYPO3 instance under Build/ddev/, run as a DDEV
# post-start hook. Safe to re-run at any time.
#
#   1. npm ci (Playwright) in the project root
#   2. Build/ddev/composer.json from the heredoc below, then composer update
#   3. typo3 setup on a fresh database
#   4. site configuration, additional.php
#   5. the seed for the documentation images (on every start: the seed is
#      the only content this instance has, so resetting it costs nothing and
#      keeps every capture starting from the same state)
#   6. reading-time:recalculate for the seeded page
#
# Inside the web container:
#   /var/www/html/            -> repository root (EXT:reading_time itself)
#   /var/www/html/Build/ddev/ -> the TYPO3 installation

set -euo pipefail

PROJECT_NAME="${DDEV_SITENAME:-b13-reading-time}"
ROOT_DIR="/var/www/html"
BUILD_DIR="${ROOT_DIR}/Build/ddev"
FIXTURE_DIR="${ROOT_DIR}/Tests/playwright/fixtures"
SITE_BASE_URL="${DDEV_PRIMARY_URL:-https://${PROJECT_NAME}.ddev.site}/"
TYPO3_VERSION="${TYPO3_VERSION:-^14.3}"

# The login of this throwaway instance. Repeated in
# Tests/playwright/tests/auth.setup.ts; it protects nothing but a local
# database full of placeholder text.
ADMIN_USER="admin"
ADMIN_PASS='Password.1'
ADMIN_EMAIL="admin@example.com"

mkdir -p "${BUILD_DIR}"
cd "${BUILD_DIR}"

# 1. Playwright. In a subshell so the working directory stays in Build/ddev.
(cd "${ROOT_DIR}" && npm ci --no-audit --no-fund)

# 2. composer.json is generated, not committed: this script is the single
#    source of truth, and the TYPO3 version is a parameter.
#    EXT:reading_time comes from the repository itself (path repository), so a
#    capture always shows the code that is checked out.
cat > composer.json.new <<EOF
{
    "name": "b13/reading-time-ddev",
    "description": "TYPO3 instance for recording the EXT:reading_time documentation images.",
    "type": "project",
    "license": "GPL-2.0-or-later",
    "require": {
        "php": "^8.2",
        "b13/reading-time": "@dev",
        "typo3/cms-backend": "${TYPO3_VERSION}",
        "typo3/cms-core": "${TYPO3_VERSION}",
        "typo3/cms-extbase": "${TYPO3_VERSION}",
        "typo3/cms-fluid": "${TYPO3_VERSION}",
        "typo3/cms-fluid-styled-content": "${TYPO3_VERSION}",
        "typo3/cms-frontend": "${TYPO3_VERSION}",
        "typo3/cms-install": "${TYPO3_VERSION}",
        "typo3/cms-rte-ckeditor": "${TYPO3_VERSION}",
        "typo3/cms-setup": "${TYPO3_VERSION}"
    },
    "repositories": [
        { "type": "path", "url": "../../", "options": { "symlink": true } }
    ],
    "minimum-stability": "dev",
    "prefer-stable": true,
    "config": {
        "allow-plugins": {
            "typo3/cms-composer-installers": true,
            "typo3/class-alias-loader": true
        },
        "sort-packages": true
    },
    "extra": { "typo3/cms": { "web-dir": "public" } }
}
EOF

COMPOSER_JSON_CHANGED=0
if [ ! -f composer.json ] || ! cmp -s composer.json.new composer.json; then
    mv composer.json.new composer.json
    COMPOSER_JSON_CHANGED=1
else
    rm -f composer.json.new
fi

if [ "${COMPOSER_JSON_CHANGED}" -eq 1 ] || [ ! -x vendor/bin/typo3 ]; then
    echo "[${PROJECT_NAME}] composer update in Build/ddev ..."
    composer update --no-interaction --no-progress
fi

# 3. typo3 setup, only against an empty database.
TABLE_COUNT=$(mariadb -h db -u db -pdb db -sN -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'db';" 2>/dev/null || echo 0)
if [ ! -f config/system/settings.php ] || [ "${TABLE_COUNT}" -eq 0 ]; then
    mariadb -h db -u root -proot -e "DROP DATABASE IF EXISTS \`db\`; CREATE DATABASE \`db\`;" >/dev/null
    echo "[${PROJECT_NAME}] typo3 setup ..."
    vendor/bin/typo3 setup \
        --driver=mysqli --host=db --port=3306 --dbname=db --username=db --password=db \
        --admin-username="${ADMIN_USER}" --admin-user-password="${ADMIN_PASS}" \
        --admin-email="${ADMIN_EMAIL}" --project-name="EXT:reading_time" \
        --server-type=other --force --no-interaction
fi

# 4. Site configuration from the fixture (setup creates a "main" site with a
#    page tree of its own; the seed brings its own page 1 instead). The base
#    is absolute: the calculation requests the page from its own frontend.
rm -rf config/sites
mkdir -p config/sites
cp -R "${FIXTURE_DIR}/sites/." config/sites/
sed -i "s|###SITE_BASE_URL###|${SITE_BASE_URL}|" config/sites/main/config.yaml

cat > config/system/additional.php <<'PHP'
<?php
// Local instance for documentation images only. Never deployed.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = '.*';
$GLOBALS['TYPO3_CONF_VARS']['BE']['debug'] = false;
PHP

vendor/bin/typo3 extension:setup --no-interaction

# 5. Seed. Plain SQL: the tables are core tables, and a seed that needs no
#    tooling of its own is one less thing to keep working.
echo "[${PROJECT_NAME}] Importing the screenshot seed ..."
mariadb -h db -u db -pdb db < "${FIXTURE_DIR}/seed.sql"
vendor/bin/typo3 cache:flush --no-interaction

# 6. The reading time of the seeded page, calculated the way it always is:
#    through the frontend, not written by the seed.
vendor/bin/typo3 reading-time:recalculate --no-interaction

# "Last changed" is the time of that calculation, a new one on every start.
# Pinned, so the images stay byte-identical between runs.
mariadb -h db -u db -pdb db -e \
    "UPDATE pages SET tx_readingtime_calculated_at = 1767258000 WHERE tx_readingtime_calculated_at > 0;"

echo "[${PROJECT_NAME}] TYPO3 is ready."
echo "[${PROJECT_NAME}] Backend: ${SITE_BASE_URL}typo3   (${ADMIN_USER} / ${ADMIN_PASS})"
echo "[${PROJECT_NAME}] Images:  ddev playwright test -c playwright.screenshots.config.ts"

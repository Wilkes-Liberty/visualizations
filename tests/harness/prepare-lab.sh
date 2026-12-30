#!/bin/sh
# Prepare an isolated Drupal lab for PHPUnit, Playwright and upgrade rehearsals.
# Usage: tests/harness/prepare-lab.sh <d11|d103> [--install-site]
set -eu

ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
CORE=$1
shift || true
INSTALL_SITE=0
for arg in "$@"; do
  case "$arg" in
    --install-site) INSTALL_SITE=1 ;;
    *) echo "Unknown argument: $arg" >&2; exit 2 ;;
  esac
done

LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
case "$CORE" in
  d11)
    CONSTRAINT='11.5.*'
    LAB="$LAB_BASE/d11"
    DRUSH_CONSTRAINT='^13'
    EXTRA='drupal/entity_usage:^5.0 drupal/paragraphs:^1.19 drupal/charts:^5.1'
    OPTIONAL='drupal/audit_chain drupal/tool:1.0.0-rc1 drupal/mcp_sentinel:^3.10.3 drupal/key drupal/encrypt drupal/consumers drupal/simple_oauth drupal/upload_guard:@dev drupal/arcgis:@dev drupal/models_3d:@dev drupal/clamav'
    ;;
  d103)
    CONSTRAINT='10.3.*'
    LAB="$LAB_BASE/d103"
    DRUSH_CONSTRAINT='^12'
    EXTRA='drupal/entity_usage:^2.3 drupal/paragraphs:^1.17 drupal/charts:^5.1'
    OPTIONAL='drupal/upload_guard drupal/arcgis drupal/models_3d drupal/clamav'
    ;;
  *)
    echo "Usage: $0 <d11|d103> [--install-site]" >&2
    exit 2
    ;;
esac

export COMPOSER_MEMORY_LIMIT=-1
export COMPOSER_NO_INTERACTION=1
mkdir -p "$LAB_BASE"

if test ! -f "$LAB/composer.json"; then
  echo "Creating Drupal $CONSTRAINT at $LAB"
  rm -rf "$LAB"
  composer create-project "drupal/recommended-project:$CONSTRAINT" "$LAB" --no-interaction --stability=stable
fi

cd "$LAB"
composer config allow-plugins.dealerdirect/phpcodesniffer-composer-installer true
composer config allow-plugins.composer/installers true
composer config allow-plugins.drupal/core-vendor-hardening true
composer config allow-plugins.drupal/core-composer-scaffold true
composer config allow-plugins.php-http/discovery true

require_set() {
  # shellcheck disable=SC2086
  if ! composer require --with-all-dependencies $1; then
    echo "WARN: could not require: $1" >&2
    return 1
  fi
}

require_set "drupal/core-dev drush/drush:$DRUSH_CONSTRAINT drupal/coder"
if test -x vendor/bin/phpcs; then
  vendor/bin/phpcs --config-set installed_paths \
    "$LAB/vendor/drupal/coder/coder_sniffer,$LAB/vendor/sirbrillig/phpcs-variable-analysis,$LAB/vendor/slevomat/coding-standard" \
    >/dev/null || true
fi
require_set "$EXTRA" || true
for package in $OPTIONAL; do
  composer require --with-all-dependencies "$package" || composer require --with-all-dependencies "$package:@dev" || echo "WARN: optional $package not resolved" >&2
done

mkdir -p web/modules/contrib web/libraries/leaflet/dist web/libraries/maplibre-gl/dist web/tiles web/sites/simpletest
ln -sfn "$ROOT" web/modules/contrib/visualizations

# Local map SDKs for visitor-activated maps. Pin reviewed distributions.
if test ! -s web/libraries/leaflet/dist/leaflet.js; then
  curl -fsSL --retry 3 "https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" -o web/libraries/leaflet/dist/leaflet.js
  curl -fsSL --retry 3 "https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" -o web/libraries/leaflet/dist/leaflet.css
fi
if test ! -s web/libraries/maplibre-gl/dist/maplibre-gl.js; then
  curl -fsSL --retry 3 "https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.js" -o web/libraries/maplibre-gl/dist/maplibre-gl.js
  curl -fsSL --retry 3 "https://unpkg.com/maplibre-gl@4.7.1/dist/maplibre-gl.css" -o web/libraries/maplibre-gl/dist/maplibre-gl.css
fi
php "$ROOT/tests/harness/make-tile.php" web/tiles/blank.png

cp web/core/phpunit.xml.dist phpunit.xml
php "$ROOT/tests/harness/configure-phpunit.php" phpunit.xml "$LAB"
mkdir -p web/sites/simpletest/browser_output web/sites/simpletest/browser-output

if test "$INSTALL_SITE" -eq 1; then
  mkdir -p web/sites/default/files
  chmod 777 web/sites/default/files
  if test ! -f web/sites/default/settings.php; then
    cp web/sites/default/default.settings.php web/sites/default/settings.php
  fi
  vendor/bin/drush site:install standard \
    --db-url="sqlite://localhost/sites/default/files/lab.sqlite" \
    --account-name=admin --account-pass=admin --account-mail=admin@example.com \
    --site-name="Visualizations lab" -y
  # Expose the AJAX fixture only in this isolated test installation.
  mkdir -p web/modules/custom
  ln -sfn "$ROOT/tests/modules/visualizations_lifecycle_test" web/modules/custom/visualizations_lifecycle_test
  vendor/bin/drush en visualizations visualizations_providers visualizations_lifecycle_test locale language content_translation -y
  for extra in visualizations_package visualizations_mcp visualizations_audit_chain charts entity_usage paragraphs; do
    vendor/bin/drush en "$extra" -y || echo "WARN: could not enable $extra" >&2
  done
  vendor/bin/drush -y config:set system.performance js.preprocess 0
  vendor/bin/drush -y config:set system.performance css.preprocess 0
  vendor/bin/drush cr
  vendor/bin/drush -r web php:script "$ROOT/tests/harness/populate.php"
fi

echo "Lab ready: $LAB"
composer show --locked drupal/core | awk 'NR==1{print}'
ls web/modules/contrib web/modules/contrib/visualizations >/dev/null

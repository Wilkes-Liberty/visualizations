#!/bin/sh
# Rehearse populated upgrades from 1.0.0-alpha1, alpha2 and alpha3, then rollback.
# Usage: tests/harness/run-upgrade.sh [d11]
set -eu

CORE=${1:-d11}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
SOURCE="$LAB_BASE/$CORE"
WORK="$LAB_BASE/upgrade-$CORE"
RESULTS="$LAB_BASE/results/upgrade-$CORE.txt"
MODULE_DEST="$WORK/web/modules/contrib/visualizations"
DRUSH="$WORK/vendor/bin/drush"

if test ! -x "$SOURCE/vendor/bin/drush"; then
  echo "Lab missing. Run tests/harness/prepare-lab.sh $CORE --install-site first." >&2
  exit 1
fi

mkdir -p "$LAB_BASE/results" "$LAB_BASE/snapshots"
: > "$RESULTS"
log() { printf '%s\n' "$*" | tee -a "$RESULTS"; }

drush() {
  "$DRUSH" -r "$WORK/web" "$@"
}

writable_site() {
  chmod -R u+w "$WORK/web/sites/default" 2>/dev/null || true
}

copy_module() {
  ref=$1
  rm -rf "$MODULE_DEST"
  mkdir -p "$MODULE_DEST"
  if test "$ref" = "HEAD"; then
    tar -C "$ROOT" --exclude .git --exclude tests/playwright/node_modules --exclude tests/playwright/test-results -cf - . | tar -x -C "$MODULE_DEST"
  else
    git -C "$ROOT" archive "$ref" | tar -x -C "$MODULE_DEST"
  fi
}

snapshot() {
  name=$1
  dest="$LAB_BASE/snapshots/$name"
  rm -rf "$dest"
  mkdir -p "$dest"
  cp "$WORK/web/sites/default/files/lab.sqlite" "$dest/lab.sqlite"
  cp -a "$WORK/web/sites/default/files" "$dest/files"
  if test -d "$WORK/config/sync"; then
    cp -a "$WORK/config/sync" "$dest/config"
  fi
}

restore_snapshot() {
  name=$1
  dest="$LAB_BASE/snapshots/$name"
  writable_site
  rm -rf "$WORK/web/sites/default/files"
  cp -a "$dest/files" "$WORK/web/sites/default/files"
  cp "$dest/lab.sqlite" "$WORK/web/sites/default/files/lab.sqlite"
}

enable_available() {
  modules="visualizations locale language content_translation"
  for candidate in visualizations_providers visualizations_package visualizations_mcp visualizations_audit_chain; do
    if test -f "$MODULE_DEST/${candidate}.info.yml" || test -f "$MODULE_DEST/modules/$candidate/${candidate}.info.yml"; then
      modules="$modules $candidate"
    fi
  done
  # shellcheck disable=SC2086
  drush en $modules -y
}

bootstrapped() {
  drush php:eval 'print "bootstrapped";' 2>/dev/null | grep -q bootstrapped
}

rehearse() {
  tag=$1
  log "=== Upgrade from $tag ==="
  copy_module "$tag"
  writable_site
  rm -rf "$WORK/web/sites/default/files" "$WORK/config/sync"
  mkdir -p "$WORK/web/sites/default/files" "$WORK/config/sync"
  chmod 777 "$WORK/web/sites/default/files"
  chmod u+w "$WORK/web/sites/default/settings.php" 2>/dev/null || true
  if ! drush site:install standard \
    --db-url="sqlite://localhost/sites/default/files/lab.sqlite" \
    --account-name=admin --account-pass=admin --account-mail=admin@example.com \
    --site-name="Visualizations upgrade" -y; then
    log "FAIL: site install for $tag"
    return 1
  fi
  if ! bootstrapped; then
    log "FAIL: $tag did not bootstrap after install"
    return 1
  fi
  enable_available
  drush php:script "$ROOT/tests/harness/populate.php"
  snapshot "$tag"
  copy_module HEAD
  drush updatedb -y
  drush cr
  if ! bootstrapped; then
    log "FAIL: $tag did not bootstrap after updatedb"
    return 1
  fi
  # A successful bootstrap alone does not prove the new table exists.
  drush php:eval '$storage = \Drupal::entityTypeManager()->getStorage("visualization_attribute_table"); $storage->getQuery()->accessCheck(FALSE)->count()->execute();'
  drush config:export -y --destination="$WORK/config/sync"
  drush config:import -y --source="$WORK/config/sync"
  before=$(drush config:status --format=string 2>/dev/null || true)
  drush config:export -y --destination="$WORK/config/sync"
  drush config:import -y --source="$WORK/config/sync"
  after=$(drush config:status --format=string 2>/dev/null || true)
  if test -n "$after" && test "$after" != "$before"; then
    log "FAIL: second config import was not idempotent for $tag"
    log "$after"
    return 1
  fi
  log "PASS: $tag updb and two config import cycles"
  drush php:eval "print implode(',', array_keys(\Drupal::moduleHandler()->getModuleList()));"
  log ""
}

writable_site
chmod -R u+w "$WORK" 2>/dev/null || true
rm -rf "$WORK"
mkdir -p "$WORK"
tar -C "$SOURCE" -cf - . | tar -x -C "$WORK"
ln -sfn "$ROOT" "$WORK/web/modules/contrib/visualizations-current" 2>/dev/null || true

STATUS=0
for tag in 1.0.0-alpha1 1.0.0-alpha2 1.0.0-alpha3; do
  if ! rehearse "$tag"; then
    STATUS=1
  fi
done

log "=== Uninstall with retained placements ==="
copy_module HEAD
enable_available || true
if drush pmu visualizations_providers -y; then
  log "PASS: visualizations_providers uninstalled"
else
  log "WARN: visualizations_providers uninstall refused (expected if placements require it)"
fi
if drush pmu visualizations -y; then
  log "PASS: visualizations uninstalled"
else
  log "WARN: visualizations uninstall refused with retained content (expected)"
fi

log "=== Rollback to 1.0.0-alpha3 (c55dbc5) ==="
if test ! -f "$LAB_BASE/snapshots/1.0.0-alpha3/lab.sqlite"; then
  log "FAIL: alpha3 snapshot missing"
  exit 1
fi
restore_snapshot 1.0.0-alpha3
copy_module c55dbc543e53fdd78c5b2b36211e34d8ffba9714
drush cr || true
if bootstrapped; then
  log "PASS: alpha3 snapshot boots after rollback"
  drush php:eval "print \Drupal::entityTypeManager()->getStorage('node')->getQuery()->accessCheck(FALSE)->count()->execute();"
  log ""
else
  log "FAIL: alpha3 rollback did not bootstrap"
  STATUS=1
fi
exit "$STATUS"

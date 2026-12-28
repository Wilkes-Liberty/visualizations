#!/bin/sh
# PHPCS Drupal and DrupalPractice on the module, excluding lab-only harnesses.
# Usage: tests/harness/run-phpcs.sh [d11|d103]
set -eu

CORE=${1:-d11}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
LAB="$LAB_BASE/$CORE"
PHPCS="$LAB/vendor/bin/phpcs"
LOG="$LAB_BASE/results/$CORE-phpcs.txt"

if test ! -x "$PHPCS"; then
  echo "Lab missing. Run tests/harness/prepare-lab.sh $CORE first." >&2
  exit 1
fi

mkdir -p "$LAB_BASE/results"
# Coder still records the old VariableAnalysis src/ path; the package now
# ships the standard at the repository root.
"$PHPCS" --config-set installed_paths \
  "$LAB/vendor/drupal/coder/coder_sniffer,$LAB/vendor/sirbrillig/phpcs-variable-analysis,$LAB/vendor/slevomat/coding-standard" \
  >/dev/null
"$PHPCS" \
  --standard=Drupal,DrupalPractice \
  --extensions=php,module,inc,install,test,profile,theme,yml \
  --ignore='*/tests/harness/*,*/tests/playwright/*' \
  "$ROOT" | tee "$LOG"

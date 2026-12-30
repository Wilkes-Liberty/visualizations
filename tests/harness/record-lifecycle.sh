#!/bin/sh
# Record cold and warm request cost for zero, single and mixed placements.
# Usage: tests/harness/record-lifecycle.sh [d11] [port]
set -eu

CORE=${1:-d11}
PORT=${2:-8888}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
LAB="$LAB_BASE/$CORE"
export PLAYWRIGHT_BASE_URL="http://127.0.0.1:$PORT"
export PLAYWRIGHT_ROUTES="$LAB/web/sites/default/files/playwright-routes.json"
export PLAYWRIGHT_BROWSERS_PATH=${PLAYWRIGHT_BROWSERS_PATH:-"$LAB_BASE/playwright-browsers"}
export RECORD_REVISION
RECORD_REVISION=$(git -C "$ROOT" rev-parse HEAD)
export RECORD_OUTPUT=${RECORD_OUTPUT:-"$LAB_BASE/results/$CORE-lifecycle.json"}

if test ! -f "$PLAYWRIGHT_ROUTES"; then
  echo "Lab is not populated. Run tests/harness/prepare-lab.sh $CORE --install-site" >&2
  exit 1
fi

cd "$ROOT/tests/playwright"
if test ! -d node_modules; then
  npm install
fi

if test -z "${PLAYWRIGHT_CHANNEL:-}${PLAYWRIGHT_EXECUTABLE_PATH:-}"; then
  npx playwright install chromium
fi

mkdir -p "$LAB_BASE/results"
node record-lifecycle.mjs

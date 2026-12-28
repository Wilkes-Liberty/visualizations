#!/bin/sh
# Run headless Chromium checks against a populated lab.
# Usage: tests/harness/run-playwright.sh [d11] [port]
set -eu

CORE=${1:-d11}
PORT=${2:-8888}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
LAB="$LAB_BASE/$CORE"
export PLAYWRIGHT_BASE_URL="http://127.0.0.1:$PORT"
export PLAYWRIGHT_ROUTES="$LAB/web/sites/default/files/playwright-routes.json"
export PLAYWRIGHT_BROWSERS_PATH=${PLAYWRIGHT_BROWSERS_PATH:-"$LAB_BASE/playwright-browsers"}

if test ! -f "$PLAYWRIGHT_ROUTES"; then
  echo "Lab is not populated. Run tests/harness/prepare-lab.sh $CORE --install-site" >&2
  exit 1
fi

cd "$ROOT/tests/playwright"
if test ! -d node_modules; then
  npm install
fi

# Reuse the machine Chrome. Fall back to Playwright's Chromium if needed.
if ! command -v google-chrome >/dev/null 2>&1; then
  npx playwright install chromium
fi

# Start the lab if nothing answers on the port.
if ! curl -fsS "$PLAYWRIGHT_BASE_URL/user/login" >/dev/null 2>&1; then
  mkdir -p "$LAB_BASE/results"
  "$ROOT/tests/harness/serve.sh" "$CORE" "$PORT" >"$LAB_BASE/results/$CORE-serve.log" 2>&1 &
  PID=$!
  trap 'kill $PID 2>/dev/null || true' EXIT
  i=0
  while test "$i" -lt 30; do
    curl -fsS "$PLAYWRIGHT_BASE_URL/user/login" >/dev/null 2>&1 && break
    i=$((i + 1))
    sleep 1
  done
fi

npx playwright test --reporter=list

#!/bin/sh
# Run the Visualizations PHPUnit suites in a prepared lab.
# Usage: tests/harness/run-phpunit.sh <d11|d103>
set -eu

CORE=${1:?Usage: tests/harness/run-phpunit.sh <d11|d103>}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
LAB="$LAB_BASE/$CORE"
MODULE="$LAB/web/modules/contrib/visualizations"
JUNIT="$LAB_BASE/results/$CORE-phpunit.xml"
LOG="$LAB_BASE/results/$CORE-phpunit.txt"

if test ! -f "$LAB/vendor/bin/phpunit"; then
  echo "Lab missing. Run tests/harness/prepare-lab.sh $CORE first." >&2
  exit 1
fi

mkdir -p "$LAB_BASE/results" "$LAB/web/sites/simpletest"
cd "$LAB/web"
mkdir -p sites/simpletest/browser_output "$LAB/sites/simpletest/browser_output"
php -S 127.0.0.1:8888 .ht.router.php >"$LAB_BASE/results/$CORE-server.log" 2>&1 &
SERVER_PID=$!
trap 'kill "$SERVER_PID" 2>/dev/null || true' EXIT
i=0
while test "$i" -lt 30; do
  curl -fsS http://127.0.0.1:8888/core/misc/drupal.js >/dev/null 2>&1 && break
  i=$((i + 1))
  sleep 0.2
done
# Refresh env values and the visualizations testsuite (PHPUnit 9 reads one suite).
php "$ROOT/tests/harness/configure-phpunit.php" "$LAB/phpunit.xml" "$LAB"
set +e
php -d memory_limit=2G ../vendor/bin/phpunit \
  -c core/phpunit.xml \
  --testdox \
  --testsuite visualizations \
  --log-junit "$JUNIT" \
  | tee "$LOG"
STATUS=$?
set -e
kill "$SERVER_PID" 2>/dev/null || true
trap - EXIT
php "$ROOT/tests/harness/summarize-phpunit.php" "$JUNIT" "$LOG" "$LAB_BASE/results/$CORE-summary.json"
exit "$STATUS"

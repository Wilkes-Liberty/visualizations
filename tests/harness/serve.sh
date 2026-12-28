#!/bin/sh
# Start the lab's PHP built-in server for Playwright and manual checks.
# Usage: tests/harness/serve.sh <d11|d103> [port]
set -eu

CORE=${1:?Usage: tests/harness/serve.sh <d11|d103> [port]}
PORT=${2:-8888}
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/../.." && pwd)
LAB_BASE=${VISUALIZATIONS_LAB:-/tmp/visualizations-labs}
LAB="$LAB_BASE/$CORE"

if test ! -f "$LAB/web/index.php"; then
  echo "Lab missing. Run tests/harness/prepare-lab.sh $CORE --install-site first." >&2
  exit 1
fi

# SQLite paths in settings.php are relative to the Drupal root.
cd "$LAB/web"
exec php -S "127.0.0.1:$PORT" "$ROOT/tests/harness/router.php"

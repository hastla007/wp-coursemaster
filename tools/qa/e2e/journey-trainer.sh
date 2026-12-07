#!/usr/bin/env bash
# FLOW-205 / SEAM-107: operator journey (course manager, role rights of trainer, support and
# learner) on a live site (fresh WordPress from vendor, plugin of this working tree,
# `cc-fixture-neutral-v1`, `php -S`, Playwright). Steps: journey-trainer.js; spec:
# docs/r3/FLOW-205-journeys.md. Afterwards: exactly one access mail to the learner who got access
# in the journey (the repeated submissions of the form send none), `wp course-captain status` and
# `wp course-captain metrics` run without failure, no PHP messages in the server log.
#
# Usage: tools/qa/e2e/journey-trainer.sh [db_name]
# Table prefix `ccapjt_` in the given test database (name must contain "test", D-01); only tables
# with this prefix are created and dropped. AXE_PATH=<axe.min.js> adds axe-core (not bundled, not
# downloaded). CCAP_E2E_PORT (default 8772), CCAP_E2E_OUT (results directory, default: a new temp
# directory), CCAP_E2E_KEEP=1 keeps the site, CCAP_E2E_PREFIX another table prefix.
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
# shellcheck source=../../release/php-min.sh
source "$ROOT/tools/release/php-min.sh"; ccap_php_min || exit 1
# shellcheck source=lib-site.sh
source "$ROOT/tools/qa/e2e/lib-site.sh"
DB=${1:-${WP_TESTS_DB_NAME:-ccap_test}}
PREFIX=${CCAP_E2E_PREFIX:-ccapjt_}
export CCAP_E2E_PORT=${CCAP_E2E_PORT:-8772}
export CCAP_E2E_PASS="e2e-$(head -c 9 /dev/urandom | od -An -tx1 | tr -d ' \n')"
e2e_init
OUTDIR=${CCAP_E2E_OUT:-$(mktemp -d /tmp/ccap-e2e-out-XXXX)}
mkdir -p "$OUTDIR"
trap e2e_cleanup EXIT

e2e_site_create
cp "$ROOT/tools/qa/e2e/mu-mail-capture.php" "$SITE/wp-content/mu-plugins/"
CLI="php $ROOT/tools/qa/e2e/live-setup.php $SITE"
SETUP=$($CLI setup)
$CLI users >/dev/null
$CLI staff >/dev/null
echo "fixture: $SETUP"
$CLI dispatch
: >"$SITE/wp-content/ccap-e2e-mail.jsonl"
e2e_server_start
STATUS=0
CCAP_E2E_URL="$URL" CCAP_E2E_SETUP="$SETUP" CCAP_E2E_OUT="$OUTDIR" node "$ROOT/tools/qa/e2e/journey-trainer.js" || STATUS=1
$CLI dispatch
$CLI dispatch
MAILS=$(grep -c '"to":"ina@example.test"' "$SITE/wp-content/ccap-e2e-mail.jsonl" || true)
echo "mails to the learner: $MAILS (expected 1: the access mail; none for the repeated submissions)"
[[ "$MAILS" == "1" ]] || STATUS=1
OPS=0
$WP --path="$SITE" course-captain status >"$OUTDIR/status.txt" 2>&1 || OPS=$?
$WP --path="$SITE" course-captain metrics >"$OUTDIR/metrics.txt" 2>&1 || OPS=$(( OPS > 0 ? OPS : $? ))
cat "$OUTDIR/status.txt" "$OUTDIR/metrics.txt"
[[ "$OPS" != "1" ]] || { echo "FAIL: ops command failed"; STATUS=1; }
cp "$SITE/wp-content/ccap-e2e-mail.jsonl" "$OUTDIR/mail.jsonl" 2>/dev/null || true
e2e_check_log || STATUS=1
echo "results: $OUTDIR"
if [[ $STATUS -eq 0 ]]; then echo "journey-trainer: OK"; else echo "journey-trainer: FAILED"; fi
exit $STATUS

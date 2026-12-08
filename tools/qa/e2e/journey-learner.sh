#!/usr/bin/env bash
# FLOW-205 / SEAM-106: learner journey on a live site (fresh WordPress from vendor, plugin of this
# working tree, `cc-fixture-neutral-v1`, the neutral E2E code redeemer `mu-e2e-code-redeemer.php`
# as the shop, `php -S`, Playwright). Steps: journey-learner.js; spec: docs/r3/FLOW-205-journeys.md.
# Afterwards: mails to the learner counted (mail sink `mu-mail-capture.php`; a repeated dispatch
# sends nothing more), `wp course-captain metrics` must not warn about duplicates or orphaned
# pending grants, no PHP messages in the server log.
#
# Usage: tools/qa/e2e/journey-learner.sh [db_name]
# Table prefix `ccapjl_` in the given test database (name must contain "test", D-01); only tables
# with this prefix are created and dropped. AXE_PATH=<axe.min.js> adds axe-core (not bundled, not
# downloaded). CCAP_E2E_PORT (default 8771), CCAP_E2E_OUT (results directory, default: a new temp
# directory), CCAP_E2E_KEEP=1 keeps the site, CCAP_E2E_PREFIX another table prefix.
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
# shellcheck source=../../release/php-min.sh
source "$ROOT/tools/release/php-min.sh"; ccap_php_min || exit 1
# shellcheck source=lib-site.sh
source "$ROOT/tools/qa/e2e/lib-site.sh"
DB=${1:-${WP_TESTS_DB_NAME:-ccap_test}}
PREFIX=${CCAP_E2E_PREFIX:-ccapjl_}
export CCAP_E2E_PORT=${CCAP_E2E_PORT:-8771}
export CCAP_E2E_PASS="e2e-$(head -c 9 /dev/urandom | od -An -tx1 | tr -d ' \n')"
e2e_init
OUTDIR=${CCAP_E2E_OUT:-$(mktemp -d /tmp/ccap-e2e-out-XXXX)}
mkdir -p "$OUTDIR"
trap e2e_cleanup EXIT

e2e_site_create
cp "$ROOT/tools/qa/e2e/mu-mail-capture.php" "$ROOT/tools/qa/e2e/mu-e2e-code-redeemer.php" "$SITE/wp-content/mu-plugins/"
CLI="php $ROOT/tools/qa/e2e/live-setup.php $SITE"
SETUP=$($CLI setup)
$CLI users >/dev/null
$CLI redeemer >/dev/null
echo "fixture: $SETUP"
$CLI dispatch
: >"$SITE/wp-content/ccap-e2e-mail.jsonl"
e2e_server_start
STATUS=0
CCAP_E2E_URL="$URL" CCAP_E2E_SETUP="$SETUP" CCAP_E2E_CLI="$CLI" CCAP_E2E_DISPATCH="$CLI dispatch" CCAP_E2E_OUT="$OUTDIR" \
	node "$ROOT/tools/qa/e2e/journey-learner.js" || STATUS=1
$CLI dispatch
FIRST=$(grep -c '"to":"ina@example.test"' "$SITE/wp-content/ccap-e2e-mail.jsonl" || true)
$CLI dispatch
AGAIN=$(grep -c '"to":"ina@example.test"' "$SITE/wp-content/ccap-e2e-mail.jsonl" || true)
echo "mails to the learner: $FIRST (after a repeated dispatch: $AGAIN)"
[[ "$FIRST" -ge 1 && "$FIRST" == "$AGAIN" ]] || STATUS=1
METRICS=$($WP --path="$SITE" course-captain metrics --format=json 2>/dev/null || true)
echo "$METRICS" >"$OUTDIR/metrics.json"
php -r '$m = json_decode($argv[1], true); if (!is_array($m)) { fwrite(STDERR, "no metrics\n"); exit(1); } foreach ($m["metrics"] as $x) { echo $x["id"], " ", $x["status"], " ", $x["key"], "\n"; if (in_array($x["key"], array("duplicates", "orphaned_pending"), true) && "ok" !== $x["status"]) { exit(1); } }' "$METRICS" || STATUS=1
cp "$SITE/wp-content/ccap-e2e-mail.jsonl" "$OUTDIR/mail.jsonl" 2>/dev/null || true
e2e_check_log || STATUS=1
echo "results: $OUTDIR"
if [[ $STATUS -eq 0 ]]; then echo "journey-learner: OK"; else echo "journey-learner: FAILED"; fi
exit $STATUS

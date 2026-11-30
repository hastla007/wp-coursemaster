#!/usr/bin/env bash
# R3-13: keyboard walkthrough and accessibility checks of the learner screen "Redeem code" on a
# live site (fresh WordPress from vendor, plugin of this working tree, `cc-fixture-neutral-v1`,
# the neutral E2E code redeemer `mu-e2e-code-redeemer.php` as connected plugin, `php -S`,
# Playwright; CCAP_E2E_BROWSER = chromium | firefox | webkit, default chromium). Steps and checks:
# see redeem-a11y.js. Afterwards the outbox and the mail queue run once and every unlocked course
# must have produced exactly one mail to the learner (mail sink `mu-mail-capture.php`).
#
# Usage: tools/qa/e2e/redeem-a11y.sh [db_name]
# Table prefix `ccaprdm_` in the given test database (name must contain "test", D-01);
# only tables with this prefix are created and dropped. AXE_PATH=<axe.min.js> adds axe-core
# (not bundled, not downloaded by this script). CCAP_E2E_PORT (default 8769), CCAP_E2E_OUT
# (results directory, default: a new temp directory), CCAP_E2E_KEEP=1 keeps the site,
# CCAP_E2E_PREFIX another table prefix (parallel runs), CCAP_E2E_SHOTS=<dir> screenshots.
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
# shellcheck source=../../release/php-min.sh
source "$ROOT/tools/release/php-min.sh"; ccap_php_min || exit 1
# shellcheck source=lib-site.sh
source "$ROOT/tools/qa/e2e/lib-site.sh"
DB=${1:-${WP_TESTS_DB_NAME:-ccap_test}}
PREFIX=${CCAP_E2E_PREFIX:-ccaprdm_}
export CCAP_E2E_PORT=${CCAP_E2E_PORT:-8769}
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
REDEEMER=$($CLI redeemer)
[[ "$(php -r 'echo implode(",", json_decode($argv[1], true)["redeemers"]);' "$REDEEMER")" == "e2e-codes" ]] || { echo "E2E redeemer not enabled: $REDEEMER"; exit 1; }
COURSE_B=$(php -r 'echo json_decode($argv[1], true)["course_b_uid"];' "$REDEEMER")
echo "fixture: $SETUP course B: $COURSE_B"
# Mails of the fixture (manual grants) are sent before the walkthrough, so only its own count.
$CLI dispatch
: >"$SITE/wp-content/ccap-e2e-mail.jsonl"
e2e_server_start
STATUS=0
CCAP_E2E_URL="$URL" CCAP_E2E_SETUP="$SETUP" CCAP_E2E_COURSE_B_UID="$COURSE_B" CCAP_E2E_OUT="$OUTDIR" node "$ROOT/tools/qa/e2e/redeem-a11y.js" || STATUS=1
$CLI dispatch
$CLI dispatch
MAILS=$(grep -c '"to":"ina@example.test"' "$SITE/wp-content/ccap-e2e-mail.jsonl" || true)
echo "mails to the learner: $MAILS (expected 2: C-A and C-B, nothing for the pending, invalid, repeated or double-submitted codes)"
[[ "$MAILS" == "2" ]] || STATUS=1
cp "$SITE/wp-content/ccap-e2e-mail.jsonl" "$OUTDIR/mail.jsonl" 2>/dev/null || true
e2e_check_log || STATUS=1
echo "results: $OUTDIR"
if [[ $STATUS -eq 0 ]]; then echo "redeem-a11y: OK"; else echo "redeem-a11y: FAILED"; fi
exit $STATUS

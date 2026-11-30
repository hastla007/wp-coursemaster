#!/usr/bin/env bash
# R2-07: author productivity and course change measured with scripted reference flows on a live
# site (fresh WordPress from vendor, plugin of this working tree, `cc-fixture-neutral-v1`,
# `php -S`, Playwright; CCAP_E2E_BROWSER = chromium | firefox | webkit, default chromium).
# Flows, metrics and checks: see author-productivity.js; report and thresholds:
# author-productivity-report.js, author-productivity-thresholds.json.
#
# Usage: tools/qa/e2e/author-productivity.sh [db_name]
# Table prefix `ccapprod_` in the given test database (name must contain "test", D-01); only
# tables with this prefix are created and dropped. CCAP_E2E_RUNS (default 3) runs of the R2
# flows on the same site; CCAP_E2E_BASELINE=0 skips the R1 baseline (flow-author.js, metered
# with action-meter.js). AXE_PATH=<axe.min.js> adds axe-core (not bundled, not downloaded by
# this script). CCAP_E2E_PORT (default 8769), CCAP_E2E_OUT (results directory, default: a new
# temp directory), CCAP_E2E_SHOTS=<dir> screenshots of the first run, CCAP_E2E_KEEP=1 keeps
# the site, CCAP_E2E_PREFIX another table prefix (parallel runs).
set -euo pipefail
ROOT=$(cd "$(dirname "$0")/../../.." && pwd)
# shellcheck source=../../release/php-min.sh
source "$ROOT/tools/release/php-min.sh"; ccap_php_min || exit 1
# shellcheck source=lib-site.sh
source "$ROOT/tools/qa/e2e/lib-site.sh"
DB=${1:-${WP_TESTS_DB_NAME:-ccap_test}}
PREFIX=${CCAP_E2E_PREFIX:-ccapprod_}
RUNS=${CCAP_E2E_RUNS:-3}
export CCAP_E2E_PORT=${CCAP_E2E_PORT:-8769}
export CCAP_E2E_PASS="e2e-$(head -c 9 /dev/urandom | od -An -tx1 | tr -d ' \n')"
e2e_init
OUTDIR=${CCAP_E2E_OUT:-$(mktemp -d /tmp/ccap-e2e-out-XXXX)}
mkdir -p "$OUTDIR"
rm -f "$OUTDIR"/productivity-run*.json
trap e2e_cleanup EXIT

e2e_site_create
CLI="php $ROOT/tools/qa/e2e/live-setup.php $SITE"
SETUP=$($CLI setup)
$CLI users >/dev/null
LESSON_A=$(php -r 'echo json_decode($argv[1], true)["lesson_a_01"];' "$SETUP")
echo "fixture: $SETUP"
e2e_server_start
STATUS=0
E2E=$ROOT/tools/qa/e2e
if [[ "${CCAP_E2E_BASELINE:-1}" != 0 ]]; then
	# R1 baseline: Flow 1 of R1-18 (course built from scratch), unchanged, every action metered.
	rm -rf "$OUTDIR/baseline-r1"; mkdir -p "$OUTDIR/baseline-r1"
	CCAP_E2E_URL="$URL" CCAP_E2E_CLI="$CLI" CCAP_E2E_OUT="$OUTDIR/baseline-r1" CCAP_E2E_METER_OUT="$OUTDIR/baseline-r1/meter.json" \
		node -r "$E2E/action-meter.js" "$E2E/flow-author.js" || { echo "R1 baseline flow failed"; STATUS=1; }
fi
for RUN in $(seq 1 "$RUNS"); do
	# Each run gets its own quiz lesson without questions (F3).
	BUILDER=$($CLI builder "$LESSON_A")
	echo "run $RUN: builder $BUILDER"
	CCAP_E2E_URL="$URL" CCAP_E2E_SETUP="$SETUP" CCAP_E2E_BUILDER="$BUILDER" CCAP_E2E_OUT="$OUTDIR" CCAP_E2E_RUN="$RUN" \
		node "$E2E/author-productivity.js" || STATUS=1
done
node "$E2E/author-productivity-report.js" "$OUTDIR" >/dev/null || STATUS=1
e2e_check_log || STATUS=1
echo "report: $OUTDIR/productivity.md"
if [[ $STATUS -eq 0 ]]; then echo "author-productivity: OK"; else echo "author-productivity: FAILED"; fi
exit $STATUS

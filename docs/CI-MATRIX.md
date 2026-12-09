# Course Captain – CI-Matrix

**Stand:** 09.12.2026 · **Quelle:** `.github/workflows/ci.yml` (einziger Workflow; diese Seite beschreibt ihn nur, sie steuert nichts). Planung und Gründe: R0-18 §1 (`docs/r0/R0-18-release-qa-automatisierung.md`), Sharding E-720…E-726. Die Laufzeit- und Datenbankzeilen stehen maschinenlesbar in [`KOMPATIBILITAET.md`](KOMPATIBILITAET.md) (Schlüssel `ci_rows`) und werden von `tests/unit/CompatibilityMatrixTest.php` gegen `ci.yml` geprüft.

## 1. Auslöser und Spuren

| Auslöser | Wann | Besonderheit |
|---|---|---|
| `pull_request` | jeder PR | überholte Läufe desselben PR werden abgebrochen (`concurrency`) |
| `push` | `main` und Tags `v*` | – |
| `schedule` | nachts 03:17 UTC | zusätzlich Multisite (M-MS) und Digest-Drift der Service-Images |
| `workflow_dispatch` | von Hand | mit Multisite |
| `workflow_call` | aus einem Release-Workflow, Eingabe `lane` (`pr`, `main`, `nightly`, `release`) | mit Multisite |

Rechte standardmäßig nur `contents: read`; Shell immer `bash` mit `pipefail`; alle Actions per Commit-SHA gepinnt.

## 2. Jobs

| Job (Name in GitHub) | Was läuft | Lokal nachstellen |
|---|---|---|
| **J-01 lint-php** (PHP 8.5; 8.6 experimentell, darf scheitern) | `composer validate --strict`; `php -l` auf `course-captain.php`, `uninstall.php`, `src`; PHPCS mit voller WPCS und PHPCompatibilityWP 8.5- (`phpcs.xml.dist`); Bootstrap-Datei parst auf altem PHP (`tools/qa/phpcs-bootstrap-compat.xml`, RC-047) | `composer lint`, `composer lint:bootstrap-compat` |
| **J-03 lint-i18n** | Textdomain-Lint (`tests/guards/textdomain-lint.php`); POT aktuell (neu erzeugen und mit `languages/course-captain.pot` vergleichen, ohne `POT-Creation-Date`) | `composer guard:textdomain`, `wp i18n make-pot …` |
| **J-05 phpstan** | PHPStan Stufe 8 ohne Baseline (`phpstan.neon.dist`: `course-captain.php`, `uninstall.php`, `src`, `tests/guards`, `docs/sdk/example-connector`) | `composer analyse` |
| **J-06 sast** | Semgrep 1.186.0 mit den Repo-Regeln `tools/semgrep/` (Selbsttest, dann Scan: `ERROR` blockiert, `WARNING` wird nur berichtet) über `course-captain.php`, `uninstall.php`, `src`, `assets`, `blocks` | `semgrep --test tools/semgrep/` |
| **J-07 deps** | `composer audit --locked`; Service-Images per Digest gepinnt (Warnung bis zum ersten Pin-Lauf); nachts Digest-Drift (`tools/ci/image-digests.sh`) | `composer audit --locked` |
| **J-08 secrets** | gitleaks 8.28.0 (Binärdatei mit Prüfsumme): PR = nur der Diff, sonst die ganze Historie | – |
| **J-10 free-guard** | Selbsttest und Lauf von `tests/guards/free-guard.php` (keine Updater, Lizenzclients, Pro-Code in `src`, `assets`, `blocks`, `templates`, `build`) | `composer guard:free`, `composer guard:free-selftest` |
| **J-11 unit** (PHP 8.5; 8.6 experimentell) | `phpunit.xml.dist` mit JUnit-Artefakt. Enthält u. a. die Doku-Wächter `SettingsDocTest` (Einstellungshandbuch, wie `tools/docs/settings-doc.php --check`), `ApiRouteDocTest` (Routentabelle in `docs/API.md`), `AddressCheckTest` (du/Sie, wie `tools/i18n/check-address.php`), `GmCoverageTest`, `CompatibilityMatrixTest`, `UserDocsStateTest`, `WordListTest`, `SdkDocsTest` | `composer test` |
| **J-12 integration shard check** | `tools/ci/shard-tests.php plan` und `verify` für Single- und Multisite: die Shards ergeben zusammen genau die ganze Suite (nichts fehlt, nichts doppelt; neue Testdateien kommen automatisch dazu, Gewichte aus `tools/ci/integration-weights.json`) | `php tools/ci/shard-tests.php verify --config=phpunit-integration.xml.dist --shards=3` |
| **J-12 integration** *Zeile* *Shard* | ganze Integrationssuite (`phpunit-integration.xml.dist`) je Datenbankzeile in 3 Shards, je Shard eigener Runner und eigene Datenbank, Grenze 45 min | `composer test:integration` |
| **J-12 integration M-MS** *Shard* | Multisite-Suite (`phpunit-integration-multisite.xml.dist`) in 3 Shards, nur nachts, von Hand und im Release; nach Shard 1 zusätzlich `tests/integration/cli/ms-002-network-activate.sh` (Netzwerkaktivierung per WP-CLI) | `composer test:integration-ms`, `composer test:cli-ms002` |
| **J-12 integration** (Sammelprüfung) | grün nur, wenn der Shard-Check und jeder Shard jeder Zeile (M-MS, wo er läuft) grün sind; führt die JUnit-Logs je Zeile zusammen; Warnung bei einem Shard über 25 min (E-723). **Dies ist die Pflichtprüfung für Merges.** | – |
| **J-17 build-zip** | Free-ZIP aus dem Commit bauen (`tools/release/build-zips.sh`, `SOURCE_DATE_EPOCH` = Commit-Zeit), Artefaktprüfung (`tools/release/check-zip.php`: Positiv-/Negativliste – u. a. kein `docs/`, `tests/`, `tools/` –, Versionen, readme, `php -l`, Free-Guard), Installation/Deaktivierung/Reaktivierung/Deinstallation ohne Datenlöschung (`tools/release/artifact-test.sh`, MariaDB 11.8) | `tools/release/build-zips.sh --package=free --ref=HEAD --out=dist` |
| **J-17b old runtime** | ZIP auf PHP 8.4 / WordPress 6.9 / MariaDB 10.11: Installation geht, Aktivierung wird ohne Schreibzugriff verweigert, Admin-Hinweis erscheint (RC-047). Keine unterstützte Zeile | `tools/release/old-runtime-test.sh` |

## 3. Datenbank- und Laufzeitzeilen (J-12)

| Zeile | PHP | WordPress | Datenbank | Rolle |
|---|---|---|---|---|
| M-Z | 8.5 | 7.1.4 | MariaDB 12.3 | Zielzeile |
| M-U | 8.5 | 7.0.8 | MariaDB 12.3 | untere WordPress-Linie (MINVER-1) |
| M-M | 8.5 | 7.1.4 | MySQL 8.4 | unter „unterstützt ab“, best effort mit Statuswarnung |
| M-M9 | 8.5 | 7.1.4 | MySQL 9.7 | Ziel-MySQL |
| M-MS | 8.5 | 7.1.4 | MariaDB 12.3 | Multisite (nachts, von Hand, Release) |
| J-17b | 8.4 | 6.9 | MariaDB 10.11 | nur Verweigerung der Aktivierung |

## 4. Was CI nicht abdeckt

- **Partner-Plugins:** WooCommerce, Voucher Captain, Mitgliedschafts-Plugins und Course Captain Pro laufen nicht in dieser CI; ihre Suiten und CI-Jobs liegen in captain-pro ([KOMPATIBILITAET.md](KOMPATIBILITAET.md) §3). Der Kern testet den Connector-Vertrag mit Testdoubles (`tests/support/FakeConnector.php` u. a.) und dem SDK-Beispiel (`tests/integration/SdkExampleConnectorTest.php`).
- **Browser-Abläufe:** E2E-Skripte unter `tools/qa/e2e/` (z. B. `composer qa:author-productivity`) laufen von Hand, nicht in `ci.yml`.
- **Tools ohne eigenen Job:** `tools/docs/settings-doc.php --check`, `tools/i18n/check-address.php` und `tools/qa/gm-coverage.php` laufen über die Unit-Wächter (J-11), nicht als eigener Schritt.

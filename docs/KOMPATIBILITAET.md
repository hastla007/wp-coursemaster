# Course Captain – Kompatibilitätsmatrix (Free-Kern)

**Stand:** 01.12.2026 · **Gilt für:** den Free-Kern in diesem Repository (R3-09, Kern-Teil). Die Zeilen für WooCommerce, Voucher Captain, Mitgliedschaften und das Pro-Add-on pflegt `captain-pro` (`addons/course-captain-pro`, Inhaberentscheidung vom 30.11.2026); hier stehen nur die Verweise.

Die Tabelle zwischen den Markierungen ist maschinenlesbar und wird von `tests/unit/CompatibilityMatrixTest.php` gegen Code, Plugin-Kopf, `readme.txt` und die CI-Matrix geprüft. Wer einen Wert im Code ändert, muss diese Tabelle im selben Commit anpassen, sonst wird der Unit-Lauf rot.

## 1. Laufzeit, Daten und Verträge

<!-- MATRIX-START -->
| Schlüssel | Wert | Quelle im Code | Bedeutung |
|---|---|---|---|
| php_min | 8.5.0 | `Requirements::MIN_PHP`, Plugin-Kopf `Requires PHP`, `readme.txt` | darunter keine Aktivierung (RC-047, J-17b) |
| wp_min | 7.0 | `Requirements::MIN_WP`, Plugin-Kopf `Requires at least`, `readme.txt` | untere WordPress-Linie (R0-20 §1.2: aktuelle und vorige Hauptversion) |
| wp_tested | 7.1 | `readme.txt` `Tested up to` | aktuelle WordPress-Linie |
| mariadb_min | 10.6.0 | `Requirements::MIN_MARIADB` | harte Untergrenze (E-08) |
| mysql_min | 8.0.0 | `Requirements::MIN_MYSQL` | harte Untergrenze (E-08) |
| mariadb_supported | 12.3.0 | `Requirements::SUPPORTED_MARIADB` | „unterstützt ab“; ältere Server nur mit Warnung (E-58, MINVER-1) |
| mysql_supported | 9.7.0 | `Requirements::SUPPORTED_MYSQL` | „unterstützt ab“; ältere Server nur mit Warnung (E-58, MINVER-1) |
| schema | 1.4.0 | `Schema::VERSION` | aktueller Datenbankstand; Pfad 1.0.0 → 1.1.0 → 1.2.0 → 1.3.0 → 1.4.0 (R3-11 UPG-001; 1.3.0 = Tabellen `ccap_counter` und `ccap_certificate_number`, E-824; 1.4.0 = nur neue einfache Indizes auf `ccap_notification` und `ccap_outbox_delivery`, PB-RV3-09/-10/-11) |
| schema_compat_min | 1.0.0 | `Schema::COMPAT_MIN` | ältester Code, der diesen Datenstand ohne Contract-Schritt lesen darf (E-90, E-520) |
| contract | 0.1.0 | `COURSE_CAPTAIN_CONTRACT_VERSION` | Connector- und Add-on-Vertrag; mit dem R1-Release `1.0.0` (R0-19 §1.5) |
| features | certificates, settings.fields.v1, settings.hints.v1, connectors.v1, connectors.flow_owner.v1, connectors.source_groups.v1, connectors.settings.v1, connectors.diagnostics.v1 | `Api::features()` | Merkmale für `course_captain_supports()` |
| connector_states | not_installed, inactive, active_incompatible, active_compatible, connected, degraded, failed | `ConnectorRegistry` | Partnerstatus je Connector (R0-19 §6, R3-10) |
| ci_rows | M-Z: PHP 8.5 / WP 7.1.4 / mariadb:12.3; M-U: PHP 8.5 / WP 7.0.8 / mariadb:12.3; M-M: PHP 8.5 / WP 7.1.4 / mysql:8.4; M-M9: PHP 8.5 / WP 7.1.4 / mysql:9.7 | `.github/workflows/ci.yml` (J-12) | jede Zeile führt die ganze Integrationssuite aus, seit E-723…E-725 verteilt auf 3 Shards (Job `integration-shard`); M-MS (Multisite) und J-17b (PHP 8.4 / WP 6.9) zusätzlich |
<!-- MATRIX-END -->

## 2. Versionsfenster und Regeln

| Thema | Regel | Nachweis |
|---|---|---|
| Vertragsbereich eines Connectors | Composer-artige Bereiche (`^1.0`, `>=0.1 <2.0`); passt der laufende Vertrag nicht, wird der Connector `active_incompatible`, Zustellungen pausieren, Grants bleiben | `ContractCompatibilityTest` CC-001…CC-003, `ConnectorCompatibilityTest` EVC-001 (12 Fälle), `tests/unit/ContractRangeTest.php` |
| Vertragssprünge des Kerns | PATCH ohne Wirkung, MINOR additiv, MAJOR bricht alte Bereiche | `tests/unit/ContractBumpMatrixTest.php` CB-001…CB-003 |
| Abkündigung | zwei MINOR plus sechs Monate (E-570) | CC-007 |
| Upgrade | jeder Auslöser (Aktivierung, Admin, Cron, CLI), übersprungene Releases, Wiederholung ohne Wirkung | `UpgradeCompatibilityTest` UPG-001/UPG-002, `MigrationResumeTest` |
| Downgrade / Rollback | eine Minor zurück nur bei reinem Expand-Schritt (E-90): normaler Betrieb; sonst Schreiben `503`, keine DDL, keine Zustellung | `DowngradeE90Test` E90-001…E90-003, UPG-005 |
| Backup-Restore | älteres Backup zurückspielen, danach Upgrade; Connector-Freigabe fail-closed, Reconcile heilt | UPG-003, `IntegrationGateTest` IGT-006 |
| Partner deaktiviert / entfernt | kein Massenwiderruf, Zustellungen pausiert, Wiederanlauf ohne Duplikate | CC-003, IGT-004, `FinancialEventsContractTest` (fx12) |
| Pro fehlt / älter / neuer | Free-Verhalten identisch (FG-05) | CC-004, CC-005 |
| Connector-Einstellungen und Partnerdiagnose | nur bei registriertem Connector sichtbar, gespeicherte Werte bleiben ohne Connector erhalten | `ConnectorSettingsTest` CST-001…CST-010 |
| Leistung | Grenzwerte der Kernpfade (Lernbereich, REST, Zustellung) | R1-Nachweise NFR/BIG (`docs/r1/`), Leistungsmessung mit echten Partnern in captain-pro |

## 3. Partner und Add-ons (Verweis auf captain-pro)

| Partner | Fenster | Ort |
|---|---|---|
| WooCommerce | gepinnt 11.3.1, HPOS an/aus, Classic/Block-Checkout | captain-pro `addons/course-captain-pro` (E-460), Woo-Suite und CI-Job dort |
| Voucher Captain | Mindestversion nach E-660 (`active_incompatible/version_too_low`), Saga-Tests VCH/VRC | captain-pro |
| Mitgliedschafts-Plugins | Brücken je Plugin | captain-pro (`course.membership`, MBR-001…MBR-010) |
| Course Captain Pro | Build je Free-Minor, Vertragsbereich im Add-on-Kopf | captain-pro (R3-18) |

Die End-to-End-Abnahme, die Leistungsmessung mit echten Partnern und die dokumentierte Freigabe (DoD R3-09) gehören zum R3-GATE (`docs/r3/R3-GATE-protokoll-entwurf.md`).

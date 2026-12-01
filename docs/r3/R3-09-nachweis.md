# R3-09 · R3-Abnahme und Kompatibilitätsmatrix – Nachweis (Free-Kern-Teil)

**Stand:** 01.12.2026 · **Branch:** `r11-h` (auf `main` c3012be)
**DoD (TODO R3-09):** Versionsfenster, Partnerstatus, Rollback, E2E, Performance, dokumentierte Freigabe.
**Voraussetzungen:** R3-07 und R3-08 sind **offen** (weitere Suite-Connectoren, Pro-Funktionen; beide erst nach R3-GATE). Dieser Nachweis liefert nur den Teil, der im Kern ohne echte Partner prüfbar ist.
**Aufteilung (Inhaberentscheidung vom 30.11.2026):** Partner- und Pro-Zeilen der Matrix, E2E mit echten Partnern und Leistungsmessung mit echten Partnern liegen in `captain-pro`.

## 1. Ergebnis

Der Kern hat eine maschinenlesbare Kompatibilitätsmatrix `docs/KOMPATIBILITAET.md` (Laufzeit, WordPress-Fenster, Datenbanken, Schema mit E-90-Untergrenze, Vertragsversion, Merkmale, Partnerzustände, CI-Zeilen) mit Regeln für Versionsfenster, Upgrade, Downgrade/Rollback, Restore und Partnerausfall. `tests/unit/CompatibilityMatrixTest.php` hält sie mit Code, Plugin-Kopf, `readme.txt` und der CI-Matrix synchron.

## 2. Abbildung der DoD

| DoD-Teil | Kern (hier) | Status | Pro / Gate |
|---|---|---|---|
| Versionsfenster | Matrix §1 (PHP, WP 7.0–7.1, MariaDB/MySQL, Vertrag 0.1.0, Merkmale) + CMX-001/002/004; Vertragsbereiche CC-001, EVC-001, CB-001…003 | erledigt | Woo 11.3.1, Voucher-Mindestversion, Pro-Builds: captain-pro |
| Partnerstatus | Zustände in Matrix §1 + CMX-003; Anzeige R3-16 PST-001…007; Partnerdiagnose R3-14 CST-009 | erledigt | – |
| Rollback | E-90-Fenster in Matrix §1/§2; UPG-005, E90-001…003, UPG-003 (Restore) | erledigt | Alt-Release-ZIP-Upgrade (Release-Spur) |
| E2E | Kern-E2E mit Doubles: IGT-001…009, RUX-001…009, `tools/qa/e2e/redeem-a11y.sh` | Kern erledigt | E2E mit echtem Shop/Voucher/Affiliate: captain-pro |
| Performance | Kern-Grenzwerte aus R1 (NFR/BIG) | Kern unverändert | Messung mit echten Partnern: captain-pro |
| dokumentierte Freigabe | Gate-Entwurf `docs/r3/R3-GATE-protokoll-entwurf.md` | **offen** (Inhaberin) | – |

## 3. Tests (`@group R3-09`)

| Test | Prüft |
|---|---|
| CMX-001 `runtime_rows` | `php_min`, `wp_min`, `wp_tested`, Datenbank-Grenzen gegen `Requirements`, Plugin-Kopf, `readme.txt` |
| CMX-002 `data_and_contract_rows` | `schema`, `schema_compat_min`, `contract`, `features` gegen `Schema`, Plugin-Hauptdatei, `Api::features()` |
| CMX-003 `connector_states` | Partnerzustände gegen `ConnectorRegistry` |
| CMX-004 `ci_rows` | Zeilen des Jobs J-12 in `.github/workflows/ci.yml` (nur gelesen) |

## 4. Offen

R3-09 bleibt offen: Voraussetzungen R3-07/R3-08, Partner-/Pro-Zeilen und E2E/Leistung mit echten Partnern (captain-pro), Freigabe der Inhaberin. Das Dokumentationspaket SUITE-111 (SDK, Beispiel-Connector) ist ebenfalls offen.

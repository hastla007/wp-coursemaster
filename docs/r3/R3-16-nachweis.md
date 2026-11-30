# R3-16 · Gemeinsame Suite-Providerstatus-Anzeige – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r312` (auf PR #10: R3-01 + R3-10)
**DoD (TODO R3-16):** Partnerstatus/Vertragsversion/letzte Ereignisannahme, Fehler- und Correlation-ID ohne Cross-Plugin-Datenzugriff und mit Berechtigungschecks.
**Voraussetzungen:** R3-10 (erledigt, Free-Kern), R3-12 (Free-Kern-Teil mit diesem Branch), R0-34 (erledigt).
**Quellkonzept:** R0-34 §2.1 (Datenvertrag `IntegrationStatus`), §2.5 (Rechte, L-/A-Felder), §2.6 (Zugriffswege, „Keine Cross-Plugin-Daten“, `partner_reported`), §3.1/§3.2 (Ort, Liste), AB-9, IA-02, INT-009/010/020/029/045/047/052; E-202 (kein gemeinsames Suite-Menü über Plugin-Grenzen), E-254…E-256, E-430…E-434, E-540…E-545. **Course-Delta:** neue Festlegungen **E-585…E-587** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-12/R3-16“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Systemstatus → Integrationen zeigt jetzt eine „Suite-Providerstatus“-Tabelle, und REST `GET /integrations[/{connector}]` sowie `wp course-captain integrations providers` liefern denselben Datensatz je Partner/Connector – Zustand, Vertragsversionen (Course, Connector-Bereich, Partner), letzte angenommene Ereigniszustellung, letzter angenommener Befehl und letzter Fehler jeweils mit Correlation-ID –, gebildet ausschließlich aus Daten, die Course Captain selbst speichert, lesbar nur mit `ccap_view_system_status`, A-Felder nur mit `ccap_manage_integrations`; dazu Flatter-Dämpfung des Status-Audits und ein Rate-Limit für Verbindungstests.

## 2. Dateien

| Datei | Inhalt |
|---|---|
| `src/Ops/ProviderStatus.php` | **neu:** Datensatz `ProviderStatus` 1.0 (`all()`, `one()`), REST-Routen `GET /integrations` (`filter=detected|all`), `GET /integrations/{connector}`; Quellen nur `IntegrationStatus` (dokumentierte Konstanten), `ccap_integration`, eigene `ccap_outbox_delivery`/`ccap_outbox_event`, `ccap_inbox_event` |
| `tests/integration/ProviderStatusTest.php` | **neu:** PST-001…PST-007 |
| `docs/r3/R3-16-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien (additiv)**

| Datei | Änderung |
|---|---|
| `src/Ops/OpsScreen.php` | Bereich „Suite-Providerstatus“ (Anbieter, Zustand, Vertragsversion, letzte angenommene Ereignis, letzter empfangener Befehl, letzter Fehler und Correlation-ID); Hinweistext für `ccap_rate_limited` |
| `src/Ops/Monitor.php` | registriert `ProviderStatus` (eine Zeile; kein Eingriff in den Kernel) |
| `src/Ops/OpsCommand.php` | `wp course-captain integrations providers [--all] [--format=json]` |
| `src/Connector/ConnectorRegistry.php` | AB-9-Dämpfung in `changed()` (E-585); Rate-Limit in `test()` für Personen (E-586) |
| `src/Kernel/UninstallManifest.php` | Option `course_captain_connector_status_audit` |
| `docs/api/routes.v1.json` | zwei neue GET-Routen (mit `CCAP_UPDATE_SNAPSHOTS=1` neu geschrieben) |

**Schema:** unverändert **1.2.0**. Kein neues `FOR UPDATE`.

## 3. Abbildung der DoD

| DoD-Teil | Umsetzung | Tests |
|---|---|---|
| **Partnerstatus** | `state`, `state_reason`, übersetzter `state_label`, `state_since`, `checked_at`, `opt_in`, `paused` (Rolle), `queue`, `privacy.class`; Partner ohne Connector aus der lesenden Erkennung | PST-001, PST-005 |
| **Vertragsversion** | `contract.course` (V-01), `connector_range`, `partner` (veröffentlichte Partner-Vertragskonstante), `partner_version`, `required`, `compatible` | PST-001, PST-005 |
| **letzte Ereignisannahme** | `last_accepted_event` (letzte `delivered`-Zustellung an `connector:<id>`: Zeit, Typ, `event_id`, Schema, Correlation-ID) und `last_inbound` (letzter angenommener Befehl: Zeit, Befehl, Schema, Ergebniscode, Correlation-ID) | PST-001, PST-004, PST-005 |
| **Fehler- und Correlation-ID** | `last_error` (Zeit, Fehlerklasse, `ccap_*`-Code, Fehler-ID, Correlation-ID) | PST-001, PST-005 |
| **ohne Cross-Plugin-Datenzugriff** | nur Kern-Tabellen/-Optionen; `partner_reported` immer `null`; Test protokolliert alle SQL-Abfragen und Optionslesungen während PHP-, REST- und CLI-Aufruf: nur `ccap_*`/WP-Kerntabellen, keine Partner-Option; Kanarienwerte in Partner-Optionen erscheinen nirgends | PST-003 |
| **Berechtigungschecks** | #22 für Lesen (PHP, REST 401/403, Admin-Seite), Connector-Akteure nie, A-Feld `skipped` nur #20, unbekannter Anbieter 404, ungültige ID erreicht den Code nicht | PST-002, PST-005 |

## 4. Tests (`@group R3-16`, `tests/integration/ProviderStatusTest.php`)

| Test | Anker | Inhalt |
|---|---|---|
| PST-001 `provider_record` | R0-34 §2.1 | vollständiger Datensatz nach angenommenem Befehl, zugestelltem Ereignis und späterem Zustellfehler: Zustand `degraded/retries_pending`, Verträge, letzte Annahme mit Correlation-ID des Befehls, letzter Befehl `grant.create`/`created`, letzter Fehler `partner_error`/`ccap_temporarily_unavailable` mit eigener Correlation-ID, `partner_reported` null, ohne A-Feld; Partner ohne Connector |
| PST-002 `permissions` | §2.5, INT-009/010/047 | Lernender, Connector-Akteur, Gast → `ccap_forbidden`; Admin mit `skipped`; REST anonym 401 `ccap_auth_required`, Lernender 403, Support 200 `no-store, private`, Filter `all` (E-256), Einzelabruf ohne/mit A-Feld, 404 |
| PST-003 `no_cross_plugin_access_and_no_personal_data` | §2.6, R0-17 | SQL-/Optionsprotokoll, Kanarien (Partner-Option, E-Mail, Quellreferenz, `user:<id>`, Ausnahmetext, `payload`) fehlen in PHP, REST, CLI und HTML |
| PST-004 `same_record_on_every_path` | INT-052 | PHP = REST = CLI-JSON (ohne `checked_at`), CLI-Textzeile |
| PST-005 `admin_view` | §3.2 | Tabelle mit allen Spalten und Correlation-ID für #22, keine Aktionen für Support, Lernender abgewiesen |
| PST-006 `status_audit_damper` | AB-9, INT-045 | 10 Wechsel in Folge: Action jedes Mal, höchstens ein Audit je Zielzustand; nach dem Fenster `suppressed: 4`; Option nicht autoload, im Deinstallationsmanifest |
| PST-007 `connection_test_rate_limit` | IA-02, INT-029 | 10 Tests ok, 11. → 429 `integration_action` mit `retry_after`; anderer Connector unberührt; CLI frei; Admin-Formular meldet `ccap_rate_limited` |

## 5. Ergebnisse

Siehe Abschnitt „Läufe“ am Ende.

## 6. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-/Pro-Prüfung; Free-Guard 0 Befunde. Kein gemeinsames Suite-Menü über Plugin-Grenzen (E-202): jede Captain-Instanz zeigt nur ihre eigene Sicht.
- **Datenschutz:** nur IDs, Codes, Zeiten, Zähler, Correlation-IDs; nie Payload, `user_ref`, Quellreferenz, Fehlertext (`last_error` des Dispatchers wird nicht gelesen), Pause nur mit Rolle.
- **Sicherheit:** `permission_callback` = `Monitor::can_view_status` (401/403 im Fehlerformat), Routen-Muster begrenzt die Connector-ID, vorbereitete Abfragen.

## 7. Offen

| Thema | Grund |
|---|---|
| `partner_reported` | erst, wenn ein Partner eine dokumentierte Status-API veröffentlicht (R0-34 §2.6) |
| Zustände `hold_mode`/`outbound_catch` (AB-8), Diagnosepaket „nur Integration X“, Aktionsrouten `POST /integrations/{connector}/…` | nicht Teil der DoD (E-588) |

## Läufe

Lauf 30.11.2026 im Worktree `local/r312`, Datenbank `ccap_test_r312` (PHP 8.5):

phpcs 0 Fehler · PHPStan 0 (`--memory-limit=1G`) · Unit **198 / 3 666** (2 übersprungen, vorbestehend; neu `EventContractTest` 3 Tests) · Integration **851 / 48 635**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie bei R3-01/R3-10; neu `ConnectorCompatibilityTest` 19 Tests einschließlich 12 Matrixfällen, `ProviderStatusTest` 7 Tests). Die Katalogprüfung in `Outbox::record()` war im ersten vollen Lauf aktiv und hat zwei echte Abweichungen gefunden, die vor dem grünen Lauf behoben wurden: das Akteursformat `system:cron:0` (Regel erweitert) und ein leerer `course_uid` bei Zertifikatsereignissen (jetzt `null`); Fixtures in Tests, die selbst Ereignisse schreiben, sind ausgenommen (Prüfung nur für Aufrufer unter `src/`) · Free-Guard 0 Befunde (297 Dateien) · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 422 msgids), 20 neue Texte in `de_DE` und `de_DE_formal` übersetzt, `.mo` neu · `routes.v1.json` mit `CCAP_UPDATE_SNAPSHOTS=1` neu (2 GET-Routen), `hooks.v1.json` unverändert (keine neuen Hooks), neue Snapshots `events.v1.json`, `event-envelope.v1.schema.json` · Schema unverändert 1.2.0 · CON-009-Liste unverändert (kein neues `FOR UPDATE`). Multisite-Suite nicht gesondert gelaufen (alle Daten sind je Site, AB-10).

**Integrationslauf `local/next` (30.11.2026, nach dem Merge von `local/e90`, `local/r311`, `local/r312`, `local/r313`; Datenbank `ccap_test_next`, PHP 8.5):** Unit **284 / 3 815** (2 übersprungen, vorbestehend) · Integration **878 / 42 131**, 62 übersprungen, grün (11:40 min lokal) · Multisite **893 / 44 633**, 62 übersprungen, grün (≈ 13 min) · phpcs 0 · PHPStan 0 · Free-Guard 0 · Textdomain-Lint 0. E90-001…E90-003 grün. Beim Multisite-Lauf korrigiert: PST-003 (`ProviderStatusTest`) erlaubt zusätzlich die WordPress-Netzwerktabellen (`sitemeta`, `site`, `blogs`, `blogmeta`), die der Kern auf Multisite für Rechteprüfungen liest (`site_admins`); Partner-Tabellen bleiben verboten.

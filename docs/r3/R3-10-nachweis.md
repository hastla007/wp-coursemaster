# R3-10 · Integrations-Monitoring und Support-Recovery – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r310` (auf R3-01, PR #9)
**DoD (TODO R3-10):** Connector-Health, Fehlerevent-Queue, Reconcile-UI, manuelle Reparatur und Alarmierung ohne Datenleck geprüft.
**Umfang:** Inhaberentscheidung 30.11.2026 – Pro-Code nur in captain-pro. Dieser Nachweis deckt den **Free-Kern-Teil**: Betreiberwerkzeug für **jeden** registrierten Connector (Vertrag v1, R3-01). Connector-spezifische Regeln (WooCommerce, Voucher Captain) liegen außerhalb.
**Voraussetzungen:** R3-03 und R3-05 sind formal **noch offen** (WooCommerce-Refund/Recovery und Voucher-Race-Tests gehören zu captain-pro). Der Free-Kern-Teil hängt fachlich nur an R3-01 (Connector-Vertrag) und ist mit dem Test-Double `FakeConnector` vollständig prüfbar; die Abnahme mit echten Connectoren folgt mit R3-03/R3-05 bzw. R3-06.
**Quellen:** R0-34 §2.2–§2.6 (Zustände, Ableitungsregeln AB-2…AB-7, Rechte), §3.2 Nr. 4/5 (Detailansicht, Dead-Letter-Liste), §3.4 (Alarmierung), §4.1 IA-04/IA-05/IA-06, §4.2 ID-1…ID-7, §4.3 (Audit), §4.4 SR-4/SR-5, §5 (Diagnose), §6 INT-024…INT-049; R0-13 §3 (Reparaturmuster, K-14 Reconcile, K-16), §4 (Audit); R0-17 §2 (DK-06/DK-07/DK-12: keine Payloads, Referenzen); R0-19 §5.4 (Outbox), §5.8 (GrantSourceAdapter/Reconciler); R0-21 (CAS, keine externen Aufrufe in TX); E-255, E-257, E-258, E-311, E-430…E-434 (insb. E-433). Neue Festlegungen **E-540…E-545** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-10“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Jeder freigegebene Connector hat jetzt eine Gesundheit aus Schwellen (Fehlerserie, fehlgeschlagene Tests, Dead-Letter je Stunde, Alter des letzten Erfolgs) mit den Zuständen `connected`/`degraded`/`failed`, eine Fehler-Event-Liste nur mit Metadaten, sichere Reparaturaktionen (Retry einzeln/alle, Verwerfen mit Begründung, Pause/Fortsetzen, Reconcile über den `GrantSourceAdapter`) mit Rechten, Nonce je Aktion und Connector, Request-Key und Audit, einen Schutzschalter (pausiert oder `failed` → keine Zustellung, Befehle laufen weiter) und Alarmierung über Admin-Hinweis, Site Health und eine gebündelte Mail – in Admin, CLI und Diagnosepaket ohne Payloads, Fehlertexte oder Personenbezug.

## 2. Dateien

| Datei | Inhalt |
|---|---|
| `src/Connector/ConnectorHealth.php` | **neu:** Schwellen (Filter `course_captain_connector_health_thresholds`), Zustellmetriken je Connector (Zähler/Zeiten aus `ccap_outbox_delivery`), Zustandsableitung nach AB-2…AB-7/E-540, Pause-Speicher (Option `course_captain_connector_pause`) |
| `src/Ops/ConnectorRecovery.php` | **neu:** `failures()` (Fehler-Event-Liste, Metadaten), `health()`, `retry()`, `discard()`, `pause()`, `resume()`, `reconcile()` – Rechte, SR-4, CAS, Audit, Request-Key |
| `src/Ops/ConnectorScreen.php` | **neu:** Detailansicht „Zustand und fehlgeschlagene Ereignisse“ (Systemstatus → Integrationen → `connector=<id>`), admin-post-Verarbeitung mit Nonce `ccap_integration_<aktion>_<id>` |
| `src/Ops/ConnectorAlerts.php` | **neu:** Admin-Hinweise (failed, Pause > 7 Tage, Dead-Letter > 24 h), Alarm-Mail bei `failed` (E-257, höchstens 1/24 h, gebündelt, stündlicher Nachversand) |
| `tests/integration/ConnectorRecoveryTest.php` | **neu:** MON-001…MON-012 (Abschnitt 4) |
| `docs/r3/R3-10-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien**

| Datei | Änderung |
|---|---|
| `src/Connector/ConnectorRegistry.php` | additiv: `derive()` delegiert an `ConnectorHealth`; `status()` + `paused`, `health`; `record_failure()` zählt `streak`/`test_streak` (optionaler Parameter `$outbound = true`); `record_success()` beendet Serien, ein Test setzt `cleared_at`; neu `halted_subscribers()` |
| `src/Connector/CommandProcessor.php` | eine Zeile: Befehlsfehler mit `$outbound = false` (zählen nicht zur Serie) |
| `src/Event/OutboxDispatcher.php` | Claim lässt angehaltene Connector-Abonnenten aus (`subscriber_id NOT IN …`, fehlertolerant) |
| `src/Ops/OpsScreen.php` | Weiche auf `ConnectorScreen` (Aktionen, Detailansicht), Link je Connector, Weiterleitung mit `connector`, Ergebnistexte; `connector_form()` öffentlich |
| `src/Ops/OpsCommand.php` | `wp course-captain integrations health|failures|retry|discard|pause|resume|reconcile <id>` |
| `src/Ops/RepairService.php` | `claim()`, `complete()`, `reason()` öffentlich (gemeinsames Request-Key-/Begründungsmuster) |
| `src/Ops/HealthChecks.php` | registriert `ConnectorAlerts`; Site-Health-Detail mit Dead-Letter-Zahl |
| `src/Ops/Diagnostics.php` | Abschnitt `connectors`: `paused`, `health`, `failures` (neueste 20, Metadaten), Serien in `last_failure` |
| `src/Ops/IntegrationStatus.php` | Texte für `degraded/queue_stale`, `degraded/paused_by_admin`, `failed/consecutive_failures`, `failed/auth_failed` |
| `src/Ops/AuditView.php` | Audit-Aktionen `integration_paused`, `integration_resumed`, `delivery_retried`, `dead_letter_discarded`, `reconcile_applied` (Bereich Betrieb) |
| `src/Kernel/UninstallManifest.php` | Optionen `course_captain_connector_pause`, `course_captain_connector_alerts` (REC-020) |
| `tests/support/FakeConnector.php` | additiv: einstellbares Ergebnis `health_check()` (`$health`) |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/api/hooks.v1.json` | neuer Filter, Monitoring-/Recovery-Vertrag; Hook-Snapshot neu (1 Filter), `routes.v1.json` unverändert |
| `docs/r0/ENTSCHEIDUNGEN.md` | E-540…E-545 |
| `languages/*` | `.pot` neu, neue Texte in `de_DE` (du) und `de_DE_formal` (Sie), `.mo` neu |

**Schema:** unverändert **1.2.0** (keine Migration). Pause und Alarmzustand liegen in Optionen, Serien im vorhandenen JSON `ccap_integration.last_failure` (E-540/E-541). Kein neues `FOR UPDATE` (CON-009-Liste unverändert).

## 3. Abbildung der DoD

| DoD-Teil | Umsetzung | Tests |
|---|---|---|
| **Connector-Health** | `ConnectorHealth::state()`: `failed/auth_failed`, `failed/dead_letter_threshold` (≥ 3 neue Dead-Letter in 60 min, `dead` und permanent `failed`), `failed/consecutive_failures` (≥ 10 ausgehende Fehler in Folge), `failed/health_check_failed` (3 Tests in Folge), `degraded/paused_by_admin`, `degraded/dead_letters_present`, `degraded/queue_stale` (nie versuchte Zustellung > 15 min, letzter Erfolg älter), `degraded/retries_pending`, `connected/ok`; Schwellen filterbar; `health` im Statusdatensatz; Schutzschalter `halted_subscribers()` | MON-001, MON-002 |
| **Fehlerevent-Queue** | `ConnectorRecovery::failures()` (#22): Event-Typ, Event-ID, Schema, Objekttyp, Status, Fehlerklasse, Versuche (automatisch/manuell), Erstellt/letzter Versuch, Correlation-ID, „Person betroffen“ ja/nein; seitenweise; Detailansicht und CLI `integrations failures` | MON-003, MON-009, MON-011 |
| **Reconcile-UI** | `reconcile()` über den `GrantSourceAdapter` (eine Referenz oder 200 bekannte je Lauf, Cursor, Named Lock, `GrantReconciler`), Formular in der Detailansicht mit Ergebnis und „Fortsetzen“, CLI `integrations reconcile` | MON-007, MON-008, MON-011 |
| **Manuelle Reparatur** | Retry einzeln/alle (#20, ≤ 1 000, ≤ 5 manuelle Wiederholungen), Verwerfen einzeln/alle (#20 + #23, Begründung), Pause (Begründung)/Fortsetzen (#20), Verbindungstest; Nonce je Aktion und Connector, Bestätigung, Request-Key, CAS, Audit | MON-004, MON-005, MON-006, MON-008 |
| **Alarmierung** | Admin-Hinweis (Episode je Zustand), Site Health mit Dead-Letter-Zahl, Mail bei `failed` (≤ 1/24 h, gebündelt, ohne Personendaten, Ausgangs-/Haltemodus beachtet), Action `course_captain_connector_status_changed` | MON-010 |
| **ohne Datenleck** | Kanarienwerte (E-Mail des Lernenden, Bearer-Token und E-Mail in `last_error`, Quellreferenz) fehlen in Liste, HTML, Mail, Hinweisen, CLI (Text/JSON), Diagnosepaket und Audit | MON-003, MON-007, MON-009, MON-010, MON-011 |

## 4. Tests (`@group R3-10`, `tests/integration/ConnectorRecoveryTest.php`)

| Test | Anker | Inhalt |
|---|---|---|
| MON-001 `consecutive_failures_halt_and_test_recovers` | AB-5, AB-6, E-540, E-541 | Zustellfehler → `degraded/retries_pending`, Serie wächst; eingehender Befehlsfehler zählt nicht; Schwelle (per Filter 3) → `failed/consecutive_failures`, genau ein Audit `integration_status_changed` nach `failed`; angehalten: keine Zustellung an den Connector, `cache` läuft; erfolgreicher Test → Serie 0, Zustellung läuft, `connected/ok` |
| MON-002 `thresholds` | AB-3, AB-4, E-311 | 2 fehlgeschlagene Tests `connected`, 3 → `failed/health_check_failed`, Test ok → `connected`; `auth_failed` → `failed/auth_failed`; 2 frische Dead-Letter → `degraded/dead_letters_present`, 3 → `failed/dead_letter_threshold` mit `by_error_class`; guter Test startet das Fenster neu (bleibt `degraded`); alte Dead-Letter nur `degraded`; `queue_stale` bei 30 min alter, nie versuchter Zustellung und 40 min altem Erfolg; `last_success_age`, Standardschwellen |
| MON-003 `failed_event_view_has_metadata_only` | R0-34 §3.2 e, INT-049 | exakte Feldliste, `has_person`, keine Kanarien/`user:`/`payload`/`object_id`; Seiten; `ccap_support` (#22) liest; Lernender und Connector-Akteur `ccap_forbidden`; unbekannter Connector `ccap_not_found` |
| MON-004 `retry` | IA-04, ID-1…ID-3, SR-4, INT-030…032, INT-042 | fremde Zustellungs-ID → 404 ohne Wirkung; einzeln: `pending`, Versuche 0, manuell 1, gleiche Event-ID, `next_attempt_at` gesetzt; gleicher Key → gleiches Ergebnis, ein Audit; anderer Inhalt → `ccap_idempotency_conflict`; `pending` → 0; alle: nur eigener Abonnent, Audit mit Zähler und SHA-256; 5 manuelle → `manual_retry_limit`, „alle“ meldet `skipped`; `dispatching` unberührt; abgeschaltet → `ccap_integration_state_invalid` |
| MON-005 `discard` | IA-06, INT-014/015, INT-048 | Begründung < 10 → `ccap_reason_required`; Admin ohne #23 darf nicht verwerfen, aber erneut senden; abgeschalteter Connector: einzeln und alle → `skipped/discarded` mit `discarded_at`, Events bleiben; Audit mit Begründung und Fehlerklassen; nichts übrig → kein Audit |
| MON-006 `pause_and_resume` | IA-05, AB-7, INT-038/039 | ohne Begründung abgelehnt; Pause → `degraded/paused_by_admin`, Rolle statt Person; zweite Pause `unchanged` ohne Audit; Zustellzeilen entstehen, nichts wird zugestellt, `cache` läuft; Fortsetzen stellt zu, `connected/ok`; nicht freigegeben → `ccap_integration_state_invalid` |
| MON-007 `reconcile` | K-14, E-543, R0-19 §5.8 | zwei Quellen per `source.sync`; verlorener Refund: Lauf über bekannte Referenzen → widerrufen, zweiter Lauf `stale` ohne Wirkung; Einzelreferenz, gleicher Key → gleiches Ergebnis; Audit `reconcile_applied` mit Referenz nur als SHA-256; Quelle fällt aus → Fehler gezählt, letzter Fehler `partner_error`/`reconcile` mit Lauf-Correlation-ID ohne Text; ohne #23 verboten; ohne Grant-Quelle → `no_grant_source` |
| MON-008 `admin_post_rights_and_nonces` | R0-07, SR-4, INT-047 | Lernender und `ccap_support` → `ccap_forbidden`; Nonce eines anderen Connectors bzw. einer anderen Aktion → `ccap_invalid_nonce`; fehlende Bestätigung abgelehnt; keine Wirkung, kein Audit; Admin: Pause, Weiterleitung mit `connector`; Retry mit fremder ID 404, eigener ok; Verwerfen, Reconcile, Fortsetzen, zweites Fortsetzen `unchanged` |
| MON-009 `detail_page` | R0-34 §3.2 Nr. 4/5 | #22 sieht Zustand, Schwellen, Liste, keine Formulare; Admin sieht Retry, Verwerfen, Pause, Reconcile, Test mit Nonce je Connector; keine Kanarien im HTML; Link aus der Liste; unbekannter Connector |
| MON-010 `alerting` | E-257, §3.4, INT-046 | Wechsel nach `failed` → eine Mail an `admin_email` mit Connector, Zustand, Link, ohne Kanarien; zweiter Ausfall innerhalb 24 h gesammelt, stündlicher Lauf nach 24 h sendet; Ausgangsmodus `off` sendet nichts; Admin-Hinweise failed/Pause > 7 Tage/Dead-Letter > 24 h; Site Health `recommended` mit Dead-Letter-Zahl |
| MON-011 `cli_and_diagnostics_without_leak` | R0-34 §5, INT-019 | `integrations health|failures` Text und JSON, `retry` nur mit `--yes`, `discard` nur mit Begründung, `pause` (Rolle `cli`), `resume`, `reconcile --format=json`, unbekannter Connector Exit 1; Diagnosepaket mit `health` und `failures`; nirgends Kanarien, `user:<id>`, `payload` |
| MON-012 `audit_catalogue` | R0-34 §4.3 | fünf neue Audit-Aktionen im Bereich Betrieb |

## 5. Ergebnisse

Lauf 30.11.2026 im Worktree `local/r310`, Datenbank `ccap_test_r310`:

phpcs 0 Fehler · PHPStan 0 (`--memory-limit=1G`) · Unit **195 / 3 595** (2 übersprungen, vorbestehend) · Integration **807 / 42 046**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie bei R3-01; neu `ConnectorRecoveryTest` 12 Tests) · nach einer letzten Korrektur (`cleared_at` bleibt bei späteren Fehlern erhalten, MON-002 um diesen Fall ergänzt) erneut grün: `ConnectorRecoveryTest`, `ConnectorContractTest`, `A11yI18nTest`, `ApiContractTest`, `OpsDashboardTest`, `OutboxTest` (59 / 8 354) · Free-Guard 0 Befunde · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 383 msgids), 71 neue Texte in `de_DE` und `de_DE_formal` übersetzt, `.mo` neu · Hook-Snapshot `docs/api/hooks.v1.json` mit `CCAP_UPDATE_SNAPSHOTS=1` neu (1 Filter), `routes.v1.json` unverändert · CON-009-Liste unverändert (kein neues `FOR UPDATE`) · Schema unverändert 1.2.0. Multisite-Suite nicht gesondert gelaufen (Pause/Alarm-Optionen und Zustellzeilen sind je Site, AB-10).

## 6. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-, Entitlement- oder Pro-Prüfung; Free-Guard 0 Befunde. Das Werkzeug wirkt für jeden über `course_captain_register_connectors_v1` registrierten Connector (FG-05).
- **Datenschutz (R0-17, R0-34 §2.1/§5):** Liste, Detailansicht, CLI, Mail, Hinweise und Diagnosepaket enthalten nur IDs, Codes, Zähler, Zeiten und Correlation-IDs; `ccap_outbox_delivery.last_error` (kann Partnertexte enthalten) wird nie gelesen; „Person betroffen“ nur als ja/nein; Pause mit Rolle statt Person, Begründung nur im (pseudonymisierten) Audit; Reconcile-Referenz im Audit nur als SHA-256, Cursor ist eine interne Grant-ID.
- **Sicherheit:** Rechte #22/#20/#23 nach R0-34 §2.5, Connector-Akteure nie; Nonce je Aktion **und** Connector; fremde Zustellungs-IDs → 404 ohne Wirkung (kein Existenz-Orakel); Bestätigung bei Verwerfen, Pause, Reconcile; vorbereitete Abfragen, ganzzahlige ID-Listen.
- **Nebenläufigkeit (R0-21):** CAS auf Status (`… AND status IN ('failed','dead')`), gezählt werden betroffene Zeilen, `dispatching` bleibt unberührt; Request-Keys in `ccap_request_idempotency`; Reconcile mit Named Lock je Connector und Sperre je Quellobjekt im `GrantReconciler`, externe Aufrufe außerhalb von Transaktionen; kein neues `FOR UPDATE`.
- **Robustheit:** Der Dispatcher-Filter ist fehlertolerant (Fehler → nichts angehalten); Connector-Aufrufe laufen weiter über `ConnectorRegistry::guard()`.

## 7. Bewusst nicht umgesetzt / offen (E-545)

| Thema | Grund |
|---|---|
| Replay ab Zeitpunkt/Typ (IA-03, INT-033…037), Event-Klassen ändern (IA-08) | nicht Teil der DoD-Aktionen; Lease-/Cursor-Lauf, folgt mit R3-12/R3-16 |
| Rate-Limit des Verbindungstests (IA-02, INT-029), Flatter-Dämpfung des Status-Audits (AB-9, INT-045) | nachgelagert (R3-16) |
| Zustände `hold_mode`/`outbound_catch` (AB-8, INT-044) | der Dispatcher hält Connector-Zustellungen im Haltemodus heute nicht an; Anzeige wäre irreführend |
| REST `GET /integrations` und Aktionsrouten | Diagnose über Admin, CLI, Site Health und Paket; REST mit R3-16 |
| Reconcile-Vorschau (K-14 `--apply`), Reconcile unbekannter Referenzen | Vertrag v1 hat keine Auflistung/Vorschau; Partner nutzt `source.sync` (E-543) |
| Lease-Konflikttest „zweiter Reconcile-Lauf parallel“ | `GET_LOCK` ist je Verbindung wiedereintrittsfähig; im Ein-Verbindungs-Test nicht nachstellbar (Codepfad `ccap_resource_busy` vorhanden) |
| Abnahme mit echten Connectoren | R3-03/R3-05 (captain-pro) bzw. R3-06 |

# R3-01 · Öffentliche Connector-Schnittstelle absichern – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r301`
**DoD (TODO R3-01):** Versionierte Events/Commands/Queries, Idempotenz, Outbox, Partnererkennung, Diagnose.
**Voraussetzung:** R2-GATE – nach **E-396** („R2 und R3 starten jetzt“) für den Start aufgehoben.
**Quellen:** R0-19 §1.6 (Versionshandshake), §4.1 (PHP-API, Payload `grant_access_v1`), §4.2 (`course_captain_register_connectors_v1`, `course_captain_connector_status_changed`), §5.1 (Envelope v1), §5.4 Nr. 5/9/10 (Dedupe, Inbox, Grant-Idempotenz), §5.7 (Connector-Registry), §5.8 (GrantSourceAdapter/Reconciler), §6 (Integrationszustände, Fehlerklassen), §9 CT-04/05/07/08/09; R0-34 §1.3, §2.1–§2.6 (Datenvertrag, Ableitungsregeln, Rechte, keine Cross-Plugin-Daten), §5 (Diagnose); R0-40 §2 (Grant-Quellen, Inbox-Dedupe), §6.1/§6.5 (FIN-003/005/041/044); R0-39 FG-01…FG-12 (keine Lizenzlogik im Kern, FG-05 Andockpunkte); R0-36 C8 (Partnererkennung über Versions-API); R0-32 W5 (Kausalität), V4 (Abschalten nimmt nichts zurück); R0-21 (Sperren, CAS); E-38, E-53, E-120, E-291, E-311. Neue Festlegungen **E-430…E-434** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-01“). Clean Room (E-01): neu entworfen, ohne LB-Vorbild.

## 1. Ergebnis in einem Satz

Der Free-Kern enthält jetzt den versionierten, lizenzfreien Connector-Vertrag v1: Partner-Connectoren registrieren sich mit Versionshandshake und Partnererkennung, senden nach Betreiberfreigabe versionierte Befehle mit Idempotenzschlüssel (Dedupe, Replay, Out-of-order), lesen über versionierte Abfragen, erhalten versionierte Events über die bestehende Outbox und erscheinen mit Vertrag, letzter Annahme, letztem Fehler und Correlation-ID in Systemstatus, Site Health, CLI und Diagnosepaket; ein fehlerhafter Connector bricht nie einen Kernablauf. Einen Connector liefert der Kern nicht (E-430).

## 2. Dateien

| Datei | Inhalt |
|---|---|
| `src/Connector/Connector.php` | Interface Vertrag v1: `id`, `label`, `version`, `contract_range`, `detect_partner`, `capabilities`, `health_check` |
| `src/Connector/GrantSourceConnector.php` | Fähigkeit `grant_source`: `grant_source_adapter()`, `source_status_mapper()` (bestehende `GrantSourceAdapter`/`SourceStatusMapper`, R0-19 §5.8) |
| `src/Connector/EventSubscriber.php` | Fähigkeit `event_subscriber`: `subscribed_events()` (Typ/Präfix → Schema-Major), `handle( $envelope )` |
| `src/Connector/PartnerDetection.php` | Ergebnis der Partnererkennung (`missing`, `installed`, `active( $version )`, `standalone`) |
| `src/Connector/ContractRange.php` | SemVer-Bereiche (`>=`, `<`, `^`, `~`, exakt); ungültig = inkompatibel |
| `src/Connector/ConnectorRegistry.php` | Registrierung (nie Fatal, Ablehnungen mit Grund), Handshake/Zustände, Betreiberfreigabe `enable`/`disable`/`test` (Cap `ccap_manage_integrations`, Audit), Statusdatensatz nach R0-34 §2.1, Statuswechsel → Action + Audit, stündliche Erkennung, Outbox-Abonnenten mit Datenschutzfilter (E-120) und Schema-Major, Zustell-Handler, letzte Annahme/letzter Fehler, Isolation aller Connector-Aufrufe (`guard`) |
| `src/Connector/ConnectorClient.php` | an die Connector-ID gebundener Zugang: `command()`, `query()` (werfen nie) |
| `src/Connector/CommandProcessor.php` | Befehls-Envelope v1, Validierung, Freigabe- und Quellprüfung, Inbox-Dedupe, Lease, Sperre je Quellobjekt, `stale`, Ausführung über `GrantService`/`GrantReconciler` im Korrelationskontext, Ergebnis-/Fehlerspeicher |
| `src/Connector/QueryService.php` | Abfragen v1 `contract`, `grants` (nur eigene Quelle), `command` (nur eigene Befehle) |
| `src/Event/CorrelationContext.php` | Korrelations-/Kausalitätskontext eines Befehls für Outbox und `ccap_grant_event` |
| `tests/support/FakeConnector.php` | Test-Double (Quelle `fake` über `FakeSource`, Event-Abonnent, jede Methode kann werfen) |
| `tests/integration/ConnectorContractTest.php` | Contract-Tests CONN-001…CONN-016 (Abschnitt 4) |
| `tests/unit/ContractRangeTest.php` | Handshake-Bereiche (18 Fälle) |
| `docs/r3/R3-01-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien**

| Datei | Änderung |
|---|---|
| `src/Storage/Schema.php` | Schema **1.2.0** (additiv): Tabelle `ccap_integration`; `ccap_inbox_event` + `causation_id`, `object_ref`, `object_version`, `error_class`, `result`, Indizes `connector_object`, `connector_received` (E-431) |
| `src/Event/Outbox.php` | `subscribers_for( $type, $privacy_tags )` ergänzt verbundene Connector-Abonnenten; `correlation_id`/`causation_id` aus `CorrelationContext` |
| `src/Event/OutboxDispatcher.php` | Handler der verbundenen Connectoren (`connector:<id>`) neben den internen |
| `src/Access/GrantService.php` | `ccap_grant_event.correlation_id` aus dem Kontext; Envelope-`actor_type` `connector` für Connector-Akteure |
| `src/Kernel/Plugin.php`, `src/Kernel/CronHooks.php` | Registrierungs-Action direkt nach `course_captain_loaded_v1`; stündlicher Schritt `connectors` |
| `src/Contract/Api.php` | Merkmal `connectors.v1` |
| `src/Ops/IntegrationStatus.php` | registrierter Connector ersetzt die Katalogregel derselben ID (R0-34 §1.3), weitere Connectoren als `kind: connector`; Texte für die neuen Zustände |
| `src/Ops/OpsScreen.php` | Bereich „Connectors“ unter Integrationen (Vertrag, letzte angenommene Kommunikation, letzter Fehler, Correlation-ID, abgelehnte Registrierungen), Aktionen Freigeben/Abschalten/Verbindungstest mit Nonce, Bestätigung und Cap |
| `src/Ops/OpsCommand.php` | `wp course-captain integrations enable|disable|test <id>` |
| `src/Ops/HealthChecks.php`, `src/Ops/OpsStatus.php` | Site-Health-Test `course_captain_connectors`, Systemstatus-Prüfung `connectors` |
| `src/Ops/Diagnostics.php` | Abschnitt `connectors` (ohne Payload/Personenbezug/Ausnahmetext) |
| `src/Privacy/PrivacyService.php` | Klassifikation `ccap_integration` = `system` |
| `src/Ops/AuditView.php` | Audit-Aktionen `integration.enabled`, `integration.disabled`, `integration_status_changed` (Bereich Betrieb) |
| `tests/integration/OpsDashboardTest.php` | SUP-017: Diagnosepaket hat den neuen Abschnitt `connectors` |
| `tests/integration/NotesTest.php` | NOTE-010 prüft „1.1.0 oder neuer“ statt exakt 1.1.0 |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/api/hooks.v1.json` | Vertrag dokumentiert, Hook-Snapshot neu (CT-05); keine REST-Route geändert, `routes.v1.json` unverändert |
| `docs/r0/ENTSCHEIDUNGEN.md` | E-430…E-434 |
| `languages/*` | `.pot` neu, neue Texte in `de_DE` (du) und `de_DE_formal` (Sie), `.mo` neu |

## 3. Vertrag (Kurzfassung; Volltext `docs/API.md` §4)

- **Registrierung** auf `course_captain_register_connectors_v1( ConnectorRegistry $registry )`; Rückgabe `ConnectorClient` oder `WP_Error ccap_validation_failed` (`invalid_id`, `duplicate_id`, `invalid_capabilities`).
- **Handshake/Partnererkennung:** `contract_range()` gegen `COURSE_CAPTAIN_CONTRACT_VERSION`; Zustände `not_installed`, `inactive`, `active_incompatible/connector_contract_mismatch` (Fehlerklasse `incompatible_contract`, nie wieder aufgerufen), `failed/health_check_failed`, `active_compatible/not_enabled`, nach Freigabe `connected`, `degraded`, `failed/dead_letter_threshold`. Wechsel → `course_captain_connector_status_changed` + Audit `integration_status_changed`.
- **Befehle v1:** `grant.create`, `grant.revoke`, `grant.suspend`, `grant.resume`, `source.sync`; Schema-Major `1`; Idempotenzschlüssel je Connector; Dedupe in `ccap_inbox_event`; `duplicate`/`replayed`, `ccap_idempotency_conflict`, `stale`; eigene Quelle erzwungen (`ccap_source_not_allowed`).
- **Abfragen v1:** `contract`, `grants`, `command`.
- **Events:** Envelope v1 der Outbox an verbundene Abonnenten (`connector:<id>`), Datenschutzfreigabe je Klasse (E-120), Schema-Major-Filter.
- **Korrelation:** `correlation_id`/`causation_id` des Befehls in allen Folge-Events und Grant-Ereignissen.
- **Diagnose:** Systemstatus → Integrationen → „Connectors“, Site Health, CLI `integrations status|enable|disable|test`, Diagnosepaket `connectors`.

## 4. Tests (`@group R3-01`)

| Test | Anker | Inhalt |
|---|---|---|
| CONN-001 `registration_and_handshake` | CT-08 | Registrierung über die Action (einmal), Client gebunden; doppelte/ungültige ID, unbekannte Fähigkeit → abgelehnt ohne Exception; Status `active_compatible/not_enabled` mit Vertrag, Partnerversion, Fähigkeiten; Freigabe → `connected/ok`, Rolle, Audit; `supports('connectors.v1')`, `events.v1` weiter `false` |
| CONN-002 `incompatible_contract_is_disabled_with_diagnostic` | CT-08, FIN-044 | Bereich `>=2.0 <3.0` → `active_incompatible`, Action + Audit; Freigabe und Befehl `ccap_incompatible_contract`, keine Inbox, kein Grant, keine Zustellung, Abfrage verweigert; letzter Fehler gespeichert |
| CONN-003 `disabled_partner_and_opt_out` | CT-09, R0-32 V4 | Abschalten → `ccap_feature_unavailable/not_enabled`, Grant bleibt; Partner inaktiv → `inactive`, `partner_inactive`; nicht installiert → bei „nur erkannte“ ausgeblendet |
| CONN-004 `idempotent_replay` | FIN-003 | ein Grant, Events mit Correlation-/Causation-ID und Akteur `connector:fake-shop`, `ccap_grant_event.correlation_id`; Wiederholung → `duplicate`, `replayed`, gleiche UIDs, keine neuen Events; Inbox ohne Payload; letzte Annahme mit Correlation-ID |
| CONN-005 `duplicate_and_invalid_commands` | CT-04 | gleicher Schlüssel/anderer Inhalt → 409; neuer Schlüssel gleiche Position → natürliche Dedupe; fremder Lernender → Konflikt, Wiederholung liefert denselben Fehler (`replayed`); 9 Envelope-Fehler (Befehl, Schema-Major 2, Schlüssel, IDs, Version, Payload, fremde Quelle `manual`/`woo_order`) ohne Inbox-Zeile; unbekannter Kurs |
| CONN-006 `out_of_order_commands` | FIN-041, E-29 | v1 create, v2 suspend, v3 resume, v5 revoke; verspätetes v4 resume → `stale`, bleibt widerrufen; resume nach Widerruf `unchanged`; Pull-Weg `source.sync` mit Snapshot-Revision 2 dann 1 → `stale` |
| CONN-007 `throwing_connector_is_isolated` | GM-156 | Ausnahme in `id()`, `detect_partner()`, `subscribed_events()`, `handle()`, Snapshot, `health_check()`: Registrierung abgelehnt, Zustand `failed`, Abonnent fällt nur selbst weg, interne Zustellungen laufen, `degraded/retries_pending`, kein Ausnahmetext gespeichert; Quellfehler → `ccap_temporarily_unavailable` (wiederholbar), erneuter Aufruf mit demselben Schlüssel läuft (Versuche 2) |
| CONN-008 `outbound_events_through_the_outbox` | CT-07, E-120 | Zustellung Envelope v1 an verbundenen Abonnenten; Major-2-Abo bekommt nichts; Lernfortschritt nur mit Freigabe (IK-2), Prüfungsergebnis nicht; Abschalten → `skipped/disabled`; permanente Ablehnung → `failed` |
| CONN-009 `queries` | R0-19 §4.1 L | `contract`, `grants` nur eigene Quelle, `command` nur eigene Befehle, unbekannte Abfrage |
| CONN-010 `diagnostics_and_rights` | R3-16-Basis, R0-34 §2.5 | ohne Cap `ccap_forbidden` (Status, Freigabe, Abschalten, Test), Connector kann sich nicht selbst freigeben; Admin-Formular mit Nonce/Bestätigung; Statusliste mit letzter Annahme/Fehler/Correlation-ID; Site Health `recommended` bei inkompatiblem Connector; Diagnosepaket ohne Personenbezug; Integrationsseite; CLI enable/disable/test |
| CONN-011 `course_uid_and_learner_required` | E-30 | Kurs über UID; ohne Konto `ccap_user_required`, Inbox `rejected` |
| CONN-012 `hourly_sync_records_state_changes` | AB-1, AB-9 | Partner pausiert/zurück → genau zwei Wechsel, Freigabe bleibt |
| CONN-013 `migration_from_schema_1_1_0` | MIG | 1.1.0 ohne Tabelle/Spalten → 1.2.0, Inbox-Altzeile bleibt, kein Drift, zweiter Lauf ohne `dbDelta` |
| CONN-014 `new_code_on_old_schema` | MIG-016 | ohne `ccap_integration`: kein Fehler, kein Austausch, Grants und Outbox laufen |
| CONN-015 `in_progress_and_expired_lease` | CT-04 | laufender Schlüssel → `ccap_request_in_progress`; abgelaufene Lease → Übernahme, Grant bleibt einfach |
| CONN-016 `hooks_documented` | CT-05 | Hook-Snapshot und `docs/API.md` |
| `ContractRangeTest` (Unit) | CT-08 | 17 Bereichsfälle + Syntax |

## 5. Ergebnisse

Lauf 30.11.2026 im Worktree `local/r301`, Datenbank `ccap_test_r301`:

phpcs 0 Fehler · PHPStan 0 · Unit **193 / 3 430** (2 übersprungen, vorbestehend; neu `ContractRangeTest` 18 Fälle) · Integration **779 / 38 073**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie zuvor; neu `ConnectorContractTest` 16 Tests) · Free-Guard 0 Befunde · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 303 msgids), alle neuen Texte in `de_DE` und `de_DE_formal` übersetzt, `.mo` neu · Hook-Snapshot `docs/api/hooks.v1.json` mit `CCAP_UPDATE_SNAPSHOTS=1` neu geschrieben (2 neue Actions), `routes.v1.json` unverändert. Multisite-Suite nicht gesondert gelaufen (Statuszeile und Inbox sind wie alle Kerntabellen je Site).

## 6. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-, Entitlement- oder Pro-Prüfung; Free-Guard 0 Befunde. Pro (und Dritte) docken nur über `course_captain_register_connectors_v1` an (FG-05).
- **Datenschutz:** Inbox ohne Payload; Statuszeile mit Rolle statt Person; Diagnose und letzter Fehler ohne Ausnahmetexte, Payloads, `user_ref`; personenbezogene Event-Klassen nur mit Freigabe (E-120); keine Daten aus Partner-Tabellen oder -Optionen (R0-34 §2.6, FIN-INV-08).
- **Sicherheit:** Befehle nur über den gebundenen Client, eigene Quelle erzwungen, Kern-Quellen (`manual`, `group_seat`, `free_enrollment`) gesperrt; Freigabe/Abschalten nur mit `ccap_manage_integrations`, Nonce und Bestätigung; vorbereitete Abfragen.
- **Nebenläufigkeit (R0-21):** Sperre je Quellobjekt, Lease 60 s, eindeutiger Inbox-Schlüssel, Grant-Idempotenz über `grant_source`.

## 7. Grundlage für Folgeaufgaben

- **R3-02/R3-03 WooCommerce:** Connector-ID `woocommerce` (ersetzt die Katalogzeile), `GrantSourceConnector` mit Quelle `woo_order`; Hooks des Shops rufen `command( source.sync )` mit `idempotency_key` = Inbox-Dedupe-Hash nach R0-40 §2.2 und `object_version` = Bestellrevision; Refund/Chargeback über `grant.revoke`/`grant.suspend`/`grant.resume` oder Snapshot; Reconcile-Lauf über denselben Befehl.
- **R3-04/R3-05 Voucher Captain:** Connector-ID `voucher-captain`, Quelle `voucher`, `source_reference` = `redemption_key`; Saga-Schritte als `grant.create` (Status bleibt Kernsache) bzw. Snapshot nach `commit`/`release`; `causation_id` verknüpft die Schritte.
- **R3-20 Mitgliedschaft:** Quelle `membership` mit `SourceStatusMapper` nach R0-40 §2.4 und `source.sync`.
- **R3-12/R3-16:** öffentliche Event-Hooks, Pull-API, Webhooks und Schema-Evolution bauen auf `EventSubscriber` und Outbox auf; die Statusanzeige nutzt den Statusdatensatz (`ccap_integration`).

## 8. Bewusst nicht umgesetzt / offen

| Thema | Grund |
|---|---|
| Öffentliche Hooks `course_captain_event_v1`/Aliase, Pull-API `get_events_v1`, Webhooks mit HMAC | Pro bzw. R3-12 (E-38, E-430) |
| Globale PHP-Funktionen `course_captain_*_v1` | E-291; Befehle über `ConnectorClient` (E-430) |
| Dispatcher-Stopp bei `failed`, Pause je Abonnent, Retry je Provider in der Oberfläche | R3-16/R3-10 (E-433) |
| Secrets je Connector (E-87), Fähigkeiten `code_redeemer`, `recipient_resolver`, `context_provider`, `access_offer_provider` | nicht Teil der DoD; additiv in späteren Minor-Versionen (E-434) |
| REST `GET /integrations` | nicht nötig für die DoD; Diagnose über Admin, CLI, Site Health und Paket |

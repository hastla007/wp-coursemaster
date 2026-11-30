# R3-12 · Event- und Connector-Vertragskompatibilität absichern – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r312` (auf PR #10: R3-01 + R3-10)
**DoD (TODO R3-12):** Schema-Evolution, Retry/Replay, deaktivierte Partner, Webhook-Signaturen und Versionshandshake durch Contract-Tests nachgewiesen.
**Umfang:** Inhaberentscheidung 30.11.2026 – Pro-Code nur in captain-pro. Dieser Nachweis deckt den **Free-Kern-Teil**: die Vertragsflächen, gegen die jeder Connector (Pro oder Dritte über `course_captain_register_connectors_v1`, FG-05) gebaut wird. Der Webhook-**Transport** ist Pro; hier liegen nur Signaturvertrag, Testvektoren und Andockpunkt.
**Voraussetzungen:** R3-01 erledigt; **R3-06 (gemeinsames Integrations-Gate) ist formal offen**. Der Kern-Teil hängt fachlich nur am Connector-Vertrag und ist mit Test-Doubles vollständig prüfbar; die Abnahme mit echten Partnern folgt mit R3-06/R3-19.
**Quellen:** R0-19 §1.4 (Bruchdefinition), §1.5 (Abkündigung), §1.6 (Handshake), §5 (Editionstabelle), §5.1 (Envelope, Schema-Evolution), §5.3 (Katalog), §5.4 Nr. 5/7/9 (at-least-once, Replay, Inbox-Dedupe), §5.7 (EventSubscriber, `DeliveryContext`, Webhook-Signatur), §9 CT-05…CT-09, CT-11, CT-12; R0-34 IA-03, ID-4, INT-033…INT-039, INT-043; R0-32 V4; E-38 (Beschlussprotokoll), E-119, E-120, E-290, E-311, E-430…E-434, E-540…E-545, E-570. Neue Festlegungen **E-580…E-584, E-588** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-12/R3-16“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Der öffentliche Ereignisvertrag ist jetzt maschinenlesbar festgeschrieben (geschlossener Katalog mit 26 Typen, Envelope-JSON-Schema, Snapshot-Gate, Evolutionsprüfung), jedes in den Test-Suites gespeicherte öffentliche Ereignis wird gegen ihn validiert, Befehle und Zustellungen tolerieren additive Minor-Änderungen und weisen fremde Majors ab, Retry und ein neues Replay ab Zeitpunkt/Typ behalten die `event_id` (Abonnenten bleiben idempotent), deaktivierte, inaktive, fehlende und pausierte Partner tauschen nachweislich nichts aus, der Webhook-Signaturvertrag ist mit 12 ausführbaren Vektoren und einem Zustellkontext (stabile Zustell-ID) belegt, und der Versionshandshake ist als Matrix getestet.

## 2. Edition (E-580)

Die Zeile „E-38 … **In Free**; Pro nur für fertige Adapter und Webhooks“ in Abschnitt 5 von `ENTSCHEIDUNGEN.md` ist die **ursprüngliche Empfehlung**; verbindlich ist der Beschluss im Beschlussprotokoll (öffentliche Events, Read-API, Registry → Pro, Abweichung „ja“), bestätigt durch R0-19 §5 und E-430. Deshalb **nicht** im Free-Kern: Hook `course_captain_event_v1`/Aliase, Pull-API `get_events_v1`/R-53 `GET /events`, Event-Log ohne Abonnent (E-119), Webhook-Transport; `supports('events.v1')` bleibt `false` (EVC-007). Falls die Inhaberin E-38 im Sinne der Empfehlung ändert, wären Hook und Pull-API ein additives Minor auf dem hier gebauten Katalog.

## 3. Dateien

| Datei | Inhalt |
|---|---|
| `src/Event/EventCatalog.php` | **neu** (`@api`): Katalog v1 (Typ → Schema-Version, Objekttyp, `privacy_tags`, Pflicht-/optionale Payload-Schlüssel, Stabilität), Envelope-Feldliste, Liste verbotener Schlüssel, `validate()`, `evolution()`, `export()`, `json_schema()`, `matches()`, `is_public()` |
| `src/Connector/DeliveryContext.php` | **neu** (`@api`): stabile Zustell-ID, `event_id`, Abonnent, Versuch, manuelle Wiederholungen |
| `src/Connector/ContextAwareSubscriber.php` | **neu** (`@api`): `handle_delivery( $envelope, DeliveryContext )` (additive Erweiterung von `EventSubscriber`) |
| `docs/api/events.v1.json`, `docs/api/event-envelope.v1.schema.json` | **neu:** Snapshots des Katalogs und des JSON Schema (Test-Gate wie `routes.v1.json`) |
| `docs/api/webhook-signature.v1.json` | **neu:** Signaturvertrag + 12 Testvektoren |
| `tests/integration/ConnectorCompatibilityTest.php` | **neu:** EVC-001…EVC-008 (EVC-007 mit 12 Matrixfällen) |
| `tests/unit/EventContractTest.php` | **neu:** EVU-001…EVU-003 |
| `tests/support/WebhookSignatureReference.php`, `tests/support/FakeWebhookConnector.php` | **neu:** Referenzprüfung der Vektoren; Test-Double eines signierenden Transports (nicht ausgeliefert) |

**Geänderte gemeinsame Dateien (additiv)**

| Datei | Änderung |
|---|---|
| `src/Event/Outbox.php` | Schema-Version je Typ aus dem Katalog (`schema_version()`), leerer `course_uid` → `null`, Katalogprüfung jedes gespeicherten öffentlichen Ereignisses nur mit `COURSE_CAPTAIN_TESTING` |
| `src/Event/OutboxDispatcher.php` | Connector-Abonnenten erhalten den `DeliveryContext` als zweites Argument; interne Handler unverändert |
| `src/Connector/ConnectorRegistry.php` | nur Katalogtypen an Connectoren (E-581); Handler ruft `handle_delivery()` bei `ContextAwareSubscriber`; neu `delivery_decision()`; (R3-16: Audit-Dämpfung, Test-Rate-Limit) |
| `src/Ops/ConnectorRecovery.php` | neu `replay()` (IA-03) |
| `src/Ops/ConnectorScreen.php`, `src/Ops/OpsScreen.php` | Formular „Ereignisse erneut senden“/„Replay fortsetzen“ (Nonce je Aktion und Connector, Begründung, Bestätigung, Request-Key), Ergebnistext |
| `src/Ops/OpsCommand.php` | `wp course-captain integrations replay <id> …` |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/r0/ENTSCHEIDUNGEN.md`, `languages/*` | Vertrag, Changelog, E-580…E-588, Übersetzungen |

**Schema:** unverändert **1.2.0** (keine Migration). **Kein neues `FOR UPDATE`** (Replay arbeitet mit `INSERT IGNORE` und CAS-`UPDATE … WHERE status IN (…)`, Named Lock je Connector), CON-009-Liste unverändert.

## 4. Abbildung der DoD

| DoD-Teil | Umsetzung | Tests |
|---|---|---|
| **Schema-Evolution** | Katalog + Snapshot + `evolution()` (Bruch-/Additivregeln E-582); JSON Schema für Partner; Katalogprüfung aller gespeicherten öffentlichen Ereignisse in der ganzen Integrationssuite; Befehle tolerieren `1.x` und unbekannte Felder, fremder Major abgewiesen ohne Inbox-Zeile; Zustellung nur an passenden Major, Major-2-Envelope an Major-1-Abonnent → permanenter Fehler | EVC-001, EVC-002, EVC-003, EVU-001, EVU-002 |
| **Retry/Replay** | Retry behält Ereignis- und Zustell-ID; Replay ab Zeitpunkt/Typ: Backfill nach Freigabe, Reset `failed/dead/skipped`, zugestellte nur mit Flag + Begründung (E-311), Datenschutz neu geprüft, Aufbewahrungsgrenze, Request-Key, Rechte, Pause, CLI; Abonnent wendet jede `event_id` einmal an | EVC-004, EVC-005, EVC-008 |
| **Deaktivierte Partner** | Opt-out → offene Zustellungen `skipped/disabled`, keine neuen Zeilen, Befehle/Abfragen/Replay/Retry/Pause abgewiesen, Grants bleiben; Partner inaktiv/fehlend → `inactive`/`not_installed` ohne Austausch und ohne neue Zustellzeilen, bereits offene Zustellungen bleiben `pending` (R3-11, E-620), Freigabe bleibt; Rückkehr → `connected`, verpasste Ereignisse per Replay; Pause hält zurück | EVC-005, EVC-007 |
| **Webhook-Signaturen** | Vertrag + 12 Vektoren, Referenzprüfung (nur Test), Zustellkontext mit stabiler `X-CC-Delivery-Id`, Rotation, ±300 s, Manipulation; eingehende Wiederholung derselben Partner-`event_id` → `duplicate` ohne zweite Wirkung | EVU-003, EVC-006, EVC-008 |
| **Versionshandshake** | Matrix aus 12 Fällen (Bereiche `>=`, `^`, `~`, `=`, nächster Major/Minor, zu alt, ungültig, leer × Partner aktiv/inaktiv/fehlend): Zustand, Fehlerklasse, Freigabe nur bei kompatibel, Befehlsfehler, nie aufgerufen, keine Zustellzeilen; `connectors.v1` ja, `events.v1` nein | EVC-007 (+ `ContractRangeTest` aus R3-01) |

## 5. Tests (`@group R3-12`)

| Test | Anker | Inhalt |
|---|---|---|
| EVC-001 `catalogue_snapshots_and_evolution_gate` | CT-05, CT-06, CT-12 | keine Bruch-/Additivbefunde gegen den eingecheckten Katalog; Snapshots `events.v1.json`, `event-envelope.v1.schema.json`; Schema-Version je Typ = Outbox; keine verbotenen Schlüssel im Katalog |
| EVC-002 `emitted_envelopes_match_the_catalogue` | CT-06, E-581 | echte Abläufe (Grant anlegen/aussetzen/fortsetzen/verlängern/widerrufen, Gruppe anlegen/einladen/aussetzen): alle gespeicherten öffentlichen Envelopes gültig; Connector mit Abo `*` erhält nur Katalogtypen, `assignment.submitted` nie; keine E-Mail-Adresse |
| EVC-003 `schema_evolution_and_unknown_fields` | CT-12 | Befehl `1.7` mit unbekannten Envelope-/Payload-Feldern angenommen; `2.0`/`0.9` → `ccap_incompatible_contract`, `1`/`x.y` → `ccap_validation_failed`, ohne Inbox-Zeile; Major-1-Abonnent erhält 1.x, Major-2-Abonnent nichts; Minor `1.4` mit unbekannten Feldern zugestellt, Major 2 → `PermanentDeliveryError`, letzter Fehler `incompatible_contract` |
| EVC-004 `retry_and_replay_keep_event_ids` | CT-07, IA-03/IA-04, INT-030/033/034/037/039, E-311 | Backfill 2 Zeilen, zweiter Lauf ohne Flag unverändert; Retry mit gleicher Zustell-ID; Begründungspflicht; Replay mit Flag setzt 4 zurück, gleiche `event_id`s, Empfänger wendet jede einmal an; Audit mit Zählern ohne Payload; nicht freigegebene Klasse → `skipped/privacy_not_granted`, nach Freigabe zugestellt; Aufbewahrungsgrenze; 4 ungültige Eingaben; Request-Key; `ccap_support`/Connector-Akteur verboten; Pause → `paused`; CLI nur mit `--yes`, JSON |
| EVC-005 `disabled_partners` | CT-09, IA-07, INT-043, R0-32 V4 | siehe Tabelle 4 |
| EVC-006 `webhook_signature_contract` | CT-11 | Header `X-CC-Signature` mit zwei `v1` (Rotation), `X-CC-Event-Id` = `event_id`, `X-CC-Delivery-Id`; Prüfung mit altem Secret gültig, Body/Secret/Zeit (+301 s) ungültig; eingehender Partner-Webhook → Befehl mit `idempotency_key` = Partner-`event_id`, Wiederholung `duplicate`/`replayed`, ein Grant |
| EVC-007 `version_handshake_matrix` (12 Fälle) | CT-08, R0-19 §1.6 | Tabelle 4 |
| EVC-008 `delivery_context` | E-583 | Kontext über Handler und Dispatcher, gleiche Zustell-ID, `is_redelivery()` |
| EVU-001…EVU-003 (Unit) | CT-06, CT-11, CT-12 | 12 Envelope-Verstöße einzeln erkannt; 9 Bruchregeln, Additiv mit/ohne Minor, Tag entfernen erlaubt; alle Signaturvektoren und Signieren byte-genau |

## 6. Ergebnisse

Siehe Abschnitt „Läufe“ am Ende (gemeinsam mit R3-16).

## 7. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-/Entitlement-/Pro-Prüfung; kein Webhook-Transport, kein Secret-Speicher im Kern; Free-Guard 0 Befunde.
- **Datenschutz:** Katalog verbietet Personen-/Geheimschlüssel in Payloads (CT-06, auch verschachtelt); Replay prüft die Datenklassen-Freigabe (E-120) neu; Audit und CLI ohne Payload, `user_ref` oder Quellreferenz; Testvektoren enthalten nur synthetische Secrets.
- **Sicherheit:** Replay nur mit #20 + #23, Begründung, Bestätigung, Nonce je Aktion und Connector, Request-Key; Typmuster und Datum validiert (`ccap_invalid_param`); Connector-Akteure nie.
- **Nebenläufigkeit (R0-21):** Named Lock je Connector (`ccap_resource_busy`), Schritte zu 500 in eigener Transaktion, `INSERT IGNORE` auf `UNIQUE (event_uuid, subscriber_id)`, Zustandswechsel per CAS; `pending`/`dispatching` bleiben unberührt; kein neues `FOR UPDATE`.

## 8. Bewusst nicht umgesetzt / offen (E-588)

| Thema | Grund |
|---|---|
| Hook `course_captain_event_v1`, Pull-API, Event-Log ohne Abonnent, Webhook-Transport mit Secrets/Egress-Allowlist | Pro (E-38, E-580, E-87) |
| Paralleler Betrieb zweier Majors | kein Typ hat Major 2; Regel in E-582 festgelegt, Mechanik mit dem ersten Major-2-Typ |
| Ereignistypen aus R0-19 §5.3, die der Kern noch nicht erzeugt (`enrollment.*`, `lesson.*`, `exam.submitted`, `course.usage_recorded`, `course.completion_reset`) | späteres additives Minor |
| Zwei parallele Replays (INT-035/INT-036, Fencing) | `GET_LOCK` ist je Verbindung wiedereintrittsfähig; im Ein-Verbindungs-Test nicht nachstellbar (Codepfad `ccap_resource_busy` vorhanden, wie E-545) |
| Event-Klassen nachträglich ändern (IA-08), Reconcile-Vorschau | nicht Teil der DoD |
| Abnahme mit echten Partnern | R3-06, R3-19 |

## Läufe

Lauf 30.11.2026 im Worktree `local/r312`, Datenbank `ccap_test_r312` (PHP 8.5):

phpcs 0 Fehler · PHPStan 0 (`--memory-limit=1G`) · Unit **198 / 3 666** (2 übersprungen, vorbestehend; neu `EventContractTest` 3 Tests) · Integration **851 / 48 635**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie bei R3-01/R3-10; neu `ConnectorCompatibilityTest` 19 Tests einschließlich 12 Matrixfällen, `ProviderStatusTest` 7 Tests). Die Katalogprüfung in `Outbox::record()` war im ersten vollen Lauf aktiv und hat zwei echte Abweichungen gefunden, die vor dem grünen Lauf behoben wurden: das Akteursformat `system:cron:0` (Regel erweitert) und ein leerer `course_uid` bei Zertifikatsereignissen (jetzt `null`); Fixtures in Tests, die selbst Ereignisse schreiben, sind ausgenommen (Prüfung nur für Aufrufer unter `src/`) · Free-Guard 0 Befunde (297 Dateien) · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 422 msgids), 20 neue Texte in `de_DE` und `de_DE_formal` übersetzt, `.mo` neu · `routes.v1.json` mit `CCAP_UPDATE_SNAPSHOTS=1` neu (2 GET-Routen), `hooks.v1.json` unverändert (keine neuen Hooks), neue Snapshots `events.v1.json`, `event-envelope.v1.schema.json` · Schema unverändert 1.2.0 · CON-009-Liste unverändert (kein neues `FOR UPDATE`). Multisite-Suite nicht gesondert gelaufen (alle Daten sind je Site, AB-10).

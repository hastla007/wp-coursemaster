# R3-17 · Workflow-Captain-Fallback und Zuständigkeitsgrenzen – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r317` (auf PR #11: R3-01, Kernerweiterungen, R3-10, R3-11/12/13/16, E-90)
**DoD (TODO R3-17):** Native Course-Abläufe bleiben bei fehlendem/abgelaufenem Workflow erhalten; keine Doppelaktion, Retry/Disable/Versionstest.
**Umfang:** Inhaberentscheidung 30.11.2026 – Pro-Code nur in captain-pro; schreibende Workflow-Aktionen `course.enroll`/`course.revoke` liegen in **Workflow Captain Pro** (E-570, ändert E-39b). Dieser Nachweis deckt den **Free-Kern-Teil**: Zuständigkeitsgrenze, Übernahme- und Fallback-Mechanik am Connector-Vertrag, Diagnose. Kein Pro- und kein Workflow-Code.
**Voraussetzungen:** R3-12 und R3-16 (Free-Kern-Teile erledigt, in PR #11).
**Quellen:** Konzept Kap. 8 (Workflow-Zeile, „Bei Deaktivierung von Workflow bleibt die direkte Kursfreischaltung erhalten. Kein doppeltes Verarbeiten …; optionaler Ownership-Handshake“), Kap. 18.2, Kap. 44 (Zeilen „Workflow Captain nicht für nativen Course-Abschluss nötig“, „Bei Plugin-/Vertragsausfall kein Fatal und keine doppelte Geschäftsaktion“); R0-32 W5 (Schleifen/Kausalität), W9 (kanonisches Ereignis), W12 (Fachplugin ohne Workflow lauffähig), W15 (Laufzeitmatrix), W17 (LMS-Muster), **W18** (kein stiller Takeover, Modi plugin-eigen/ergänzend/übernommen, Unterdrückung erst nach dauerhafter Annahme, Fallback bei Lizenzende); R0-34 §2.1 `ownership_claims`, D34-8/**E-259** (Übernahme nur mit sichtbarem Hinweis und Abschaltmöglichkeit); R0-36 (keine Course-Zeile in den Partnerplanungen); R0-19 §4.1/§5.7 (Connector-Vertrag), §5.4 (at-least-once, Dedupe); E-39b → **E-570**, E-580 (offen), E-430…E-434, E-620; R3-12/R3-16-Nachweise. Neue Festlegungen **E-640…E-647** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-17“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Der Kern führt seine Abläufe immer selbst aus; ein Connector mit der neuen, additiven Fähigkeit `flow_owner` kann fünf Mail-Abläufe einer geschlossenen Liste nur übernehmen, wenn der Betreiber das je Ablauf annimmt, der Connector in diesem Moment wirksam ist **und** er den einzelnen Vorgang per Compare-and-Set beansprucht – fehlt er, ist er abgelaufen, abgeschaltet, inkompatibel, pausiert, fehlerhaft, lehnt er ab oder ist er zu spät, sendet der Kern selbst, und ein Vorgang, den eine Seite schon übernommen hat, kann die andere nicht mehr ausführen.

## 2. Zuständigkeitsgrenze (E-641)

| Ablauf (Kern) | Auslöser | Übernehmbar? | Verhalten mit Workflow-Connector |
|---|---|---|---|
| Mail „Zugang freigeschaltet“ (`access_granted`) | `access.changed` | **ja** `mail.access_granted` | nativ; übernommen nur nach Annahme + Beanspruchung je Vorgang |
| Mail „Zugang abgelaufen“ (`access_expired`, ab Werk aus) | `grant.expired` | **ja** `mail.access_expired` | wie oben |
| Mail „Gruppenplatz eingelöst“ (`seat_claimed`) | `seat.claimed` | **ja** `mail.seat_claimed` | wie oben |
| Mail „Kurs abgeschlossen“ (`course_completed`) | `course.completed` (Datenklasse `learning_progress`) | **ja** `mail.course_completed` | wie oben; nur mit freigegebener Datenklasse (sonst `privacy_not_granted` → nativ) |
| Mail „Bewertung abgeschlossen“ (`grading_completed`) | `exam.reevaluated` (`assessment_result`) | **ja** `mail.grading_completed` | wie oben |
| Gruppeneinladung (`seat_invitation`) | `seat.invited` | nein – `secret_in_mail` | immer nativ (Einlöse-Token entsteht erst im Sendeschritt, E-112) |
| Zertifikat korrigiert/widerrufen, Versuch ungültig/annulliert | – | nein – `required_notice` | immer nativ (Pflichtmitteilungen) |
| Aufgaben-Mails (eingereicht/zurückgegeben/bewertet) | `assignment.*` (intern) | nein – `internal_event` | immer nativ (Ereignisse erreichen keine Connectoren, E-581) |
| Testmail, Betriebsalarme | – | nein – `operator_tool` | immer nativ |
| Zertifikat ausgestellt, Zugang übertragen (Mails) | noch nicht verdrahtet | nein – `not_wired_yet` | später als Minor der Liste möglich (E-647) |
| Grant-Lebenszyklus (anlegen, ablaufen, Pending-Timeout, Widerruf) | – | nein – `course_owns_state` | immer Kern; Partner nur über eigene Grant-Quelle (R3-01) |
| Fortschritt/Kursabschluss, Zertifikatsausstellung | – | nein – `course_owns_state` | immer Kern (Kap. 8: „Course besitzt Status/Ergebnis; Workflow orchestriert nur“) |
| Aufbewahrung, Anonymisierung, Löschung | – | nein – `legal_duty` | immer Kern |
| Erinnerungen | gibt es im Kern noch nicht | – | – |

**Betriebsarten (W18):** *nativ* (Standard, auch mit verbundenem Workflow), *ergänzend* (Workflow abonniert Ereignisse und tut Zusätzliches – keine Annahme nötig, der Kern sendet weiter), *übernommen* (nur Liste oben, E-642…E-644). Eine Workflow-Aktion `course.notify` ist nicht vorgesehen.

**Verhalten je Connector-Zustand** (für einen angenommenen Ablauf; Spalte „Grund“ = `reason` in Diagnose bzw. `fallback:<grund>` an der gesendeten Mail):

| Zustand des Übernehmers | Wer sendet neue Vorgänge? | Wartende Vorgänge | Grund |
|---|---|---|---|
| registriert, kompatibel, freigegeben, verbunden, abonniert | Connector nach Beanspruchung; sonst Kern nach 3 600 s | warten (`handover_pending`, Prüfung alle 300 s) | `ok` |
| nicht registriert (Lizenz abgelaufen, Add-on deaktiviert/im Update) | Kern | sofort Kern (nächste Prüfung) | `not_registered` |
| Partner inaktiv / fehlt | Kern | Kern | `partner_inactive` / `partner_missing` |
| Vertragsbereich passt nicht (Update) | Kern | Kern | `incompatible` |
| Ablauf-Major passt nicht / Ablauf nicht mehr erklärt | Kern | Kern | `incompatible_flow_version` / `not_declared` |
| pausiert oder `failed` | Kern | Kern | `halted` |
| Ereignis nicht abonniert / Datenklasse nicht freigegeben | Kern | Kern | `not_subscribed` / `privacy_not_granted` |
| Zustellung `failed`/`dead`/`skipped`, keine Zustellzeile | Kern (für diesen Vorgang) | – | `delivery_failed` / `no_delivery` |
| Connector lehnt ab (`decline`) | Kern sofort | – | `declined` |
| vom Betreiber abgeschaltet | Kern; **Annahmen enden** (Audit) | sofort Kern | – (keine Annahme mehr) |
| Annahme zurückgenommen | Kern | sofort fällig | – |

Kehrt ein abwesender Übernehmer zurück, erhält er seine liegengebliebenen Zustellungen (E-620), aber die Beanspruchung eines inzwischen nativ gesendeten Vorgangs liefert `native` – keine zweite Mail. Neue Vorgänge übernimmt er ohne neue Annahme.

## 3. Mechanik

1. **Erklären** (E-640): `Connector::capabilities()` enthält `flow_owner` (nur mit `event_subscriber` und Interface `FlowOwnerConnector`), `owned_flows()` liefert `['mail.access_granted' => '1', …]`. Validierung gegen `FlowOwnership::FLOWS`; Ungültiges wird ignoriert und angezeigt.
2. **Annehmen** (E-644, E-259): `FlowOwnership::accept()` – Admin-Formular mit Bestätigung, CLI `--accept`; Audit; höchstens ein Übernehmer je Ablauf; nur wenn der Connector jetzt wirksam übernehmen kann.
3. **Je Vorgang** (E-642, E-643): Das Ereignis wird wie bisher an `notification` (Kern) und `connector:<id>` zugestellt. Der Sendeschritt des Kerns wartet, solange der Übernehmer wirksam ist und seine Zustellung läuft; der Connector ruft `ConnectorClient::claim_flow( $flow, $event_id )`. Beide verlassen `queued`/`retry_wait` derselben Zeile `ccap_notification` per CAS – genau einer handelt. Ergebnis `claimed`/`already_claimed` → Connector handelt (idempotent über `event_id`), `native` → nicht handeln.
4. **Fallback**: jeder andere Fall sendet nativ (Tabelle oben), mit `reason_code = fallback:<grund>`.

Keine Schemaänderung (1.2.0), kein neues `FOR UPDATE` (nur CAS-`UPDATE … WHERE status IN (…)`), keine neuen Hooks/Routen.

## 4. Dateien

| Datei | Inhalt |
|---|---|
| `src/Connector/FlowOwnerConnector.php` | **neu** (`@api`): Interface `owned_flows()` |
| `src/Connector/FlowOwnership.php` | **neu**: Liste `FLOWS`/`NATIVE_ONLY`, `declared()`, `accepted()`, `decision()`, `blocker()`, `native_check()`, `claim()`, `accept()`, `withdraw()`, `claims()`, Admin-Hinweise, Labels |
| `tests/integration/FlowHandoverTest.php` | **neu**: FLW-001…FLW-012 |
| `tests/support/FakeFlowOwner.php` | **neu**: Test-Double eines Workflow-Connectors (beansprucht, lehnt ab, ignoriert, scheitert vorübergehend/dauerhaft; „sendet“ dedupliziert nach Ereignis-ID) |
| `docs/r3/R3-17-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien (additiv)**

| Datei | Änderung |
|---|---|
| `src/Connector/ConnectorRegistry.php` | Fähigkeit `flow_owner` in `CAPABILITIES`, Registrierungsregel, `disable()` beendet Annahmen (3 Stellen, je wenige Zeilen) |
| `src/Connector/ConnectorClient.php` | neue Methode `claim_flow()` |
| `src/Notification/NotificationService.php` | Übernahmeprüfung am Anfang des Sendeschritts, `fallback:<grund>` an gesendeten Zeilen, `handover_claim()`, Admin-Hinweis registriert |
| `src/Ops/ProviderStatus.php` | Feld `ownership_claims` (R0-34) |
| `src/Ops/ConnectorScreen.php`, `src/Ops/OpsScreen.php` | Bereich „Übernahme von Course-Captain-Abläufen“ mit Annahme/Rücknahme, Ergebnistexte |
| `src/Ops/OpsCommand.php` | `wp course-captain integrations flows <id> [--accept=…|--withdraw=…] [--format=json]` |
| `src/Ops/AuditView.php` | Labels `integration.flow_accepted`/`integration.flow_withdrawn` |
| `src/Contract/Api.php` | Merkmal `connectors.flow_owner.v1` |
| `src/Kernel/UninstallManifest.php` | Option `course_captain_flow_handover` |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/r0/ENTSCHEIDUNGEN.md`, `languages/*` | Vertrag, Changelog, E-640…E-647, 24 neue Texte (du/Sie) |

## 5. Abbildung der DoD

| DoD-Teil | Umsetzung | Tests |
|---|---|---|
| **Native Abläufe bleiben bei fehlendem Workflow erhalten** | Standard nativ, auch mit verbundenem Übernehmer ohne Annahme; Fallback bei nicht registriertem Connector | FLW-001, FLW-004 |
| **… bei abgelaufenem Workflow** | abgelaufene Lizenz = Add-on registriert nichts → `not_registered` → nativ, wartende Vorgänge sofort; Rückkehr ohne Doppelmail | FLW-004 |
| **keine Doppelaktion** | CAS auf einer Zeile; `sending`/`unknown` nie beanspruchbar; Replay und wiederholte Beanspruchung `already_claimed`; Beanspruchung vor dem Kern-Abonnenten legt die Zeile an, der Kern legt keine zweite an; späte Beanspruchung nach nativem Versand `native` | FLW-002, FLW-004, FLW-007, FLW-008, FLW-009, FLW-010 |
| **keine verlorene Aktion** | jeder Nicht-Übernahme-Fall sendet nativ (Rücknahme, Abschalten, Abwesenheit, Inkompatibilität, Pause, Dead-Letter, keine Zustellzeile, Ablehnung, Wartezeit) | FLW-003, FLW-005, FLW-006, FLW-007, FLW-008, FLW-009 |
| **Retry** | Zustellfehler → Kern wartet, Retry gelingt → Beanspruchung, keine Kernmail; dauerhafter Fehler → Kernmail sofort | FLW-007 |
| **Disable** | Opt-out beendet Annahmen (Audit `cause: disabled`), wartender Vorgang sofort nativ; danach nur `proposed` | FLW-005 |
| **Versionstest** | Vertragsbereich passt nach Update nicht → nativ; Ablauf-Major 2 → ignoriert und nativ; Minor `1.4` toleriert; ungültige/native/unbekannte Erklärungen angezeigt, nicht abgelehnt; `flow_owner` ohne `event_subscriber` bzw. ohne Interface abgelehnt; Partner inaktiv → nativ; Partnerversion außerhalb des vom Übernehmer erklärten Bereichs (R3-19, E-660: `active_incompatible/version_too_low|version_too_high`) → `incompatible`, nativ mit `fallback:incompatible`, passender Bereich → wieder wirksam | FLW-006 (`version_handshake`, `partner_version_range_falls_back`) |

## 6. Tests (`@group R3-17`, `tests/integration/FlowHandoverTest.php`)

| Test | Anker | Inhalt |
|---|---|---|
| FLW-001 `native_by_default` | W12, W18 | verbundener, freigegebener Übernehmer ohne Annahme: Kernmail genau einmal, `reason_code` leer, Connector erhält das Ereignis (ergänzend), Beanspruchung `409`, Diagnose `proposed/not_accepted`, Merkmal `connectors.flow_owner.v1` |
| FLW-002 `handover_on_exactly_once` | W18, E-643 | Annahme → Beanspruchung → keine Kernmail, Zeile `suppressed/handed_over`, `lock_owner = connector:workflow-captain`; Replay der Zustellung und direkte Wiederholung `already_claimed`, eine Workflow-Nachricht; Providerstatus `ownership_claims` = Diagnose; Audit; zweite Annahme `unchanged` |
| FLW-003 `withdraw_mid_flight` | E-644 | wartender Vorgang (`retry_wait/handover_pending`, 0 Versuche, Lauf eingeplant) → Rücknahme macht ihn sofort fällig → Kernmail; Beanspruchung danach abgewiesen |
| FLW-004 `owner_missing_or_expired` | Kap. 8, W18 „Fallback bei Lizenzende“, E-620 | Zustellung scheitert, nächster Request ohne Add-on → Kernmail `fallback:not_registered`, Zustellung bleibt `pending`; Rückkehr: Zustellung kommt an, Beanspruchung `native`, keine zweite Mail; neue Vorgänge wieder übernommen |
| FLW-005 `disable_ends_handover` | IA-07, E-644 | Opt-out beendet Annahmen (Audit), Kernmail; nach erneuter Freigabe nur `proposed`, Kern sendet weiter |
| FLW-006 `version_handshake` | R0-19 §1.6, E-640 | siehe Tabelle 5 „Versionstest“ |
| FLW-007 `retry_and_dead_delivery` | R0-19 §5.4 | Retry → Beanspruchung, keine Kernmail; dauerhafter Zustellfehler → `fallback:delivery_failed`, späte Beanspruchung `native` |
| FLW-008 `decline_grace_and_no_delivery` | E-642 | Ablehnung → `fallback:declined`; zugestellt, nie beansprucht, älter als 3 600 s → `fallback:grace_expired`; Abo fehlt → `not_subscribed`; keine Zustellzeile → `fallback:no_delivery` |
| FLW-009 `pause_races_and_unknown` | V-4, AB-7 | Beanspruchung vor dem Kern-Abonnenten legt die Zeile an, Kern legt keine zweite an; laufende Kern-Lease und `unknown` nicht beanspruchbar; Pause → `fallback:halted` |
| FLW-010 `claim_validation_and_single_owner` | E-643 | unbekannter Ablauf, ungültige Ereignis-ID, unbekannte Entscheidung, unbekanntes Ereignis, falsches Ereignis (`event_mismatch`) – je mit `correlation_id`; fremder Connector `not_accepted`; zweiter Übernehmer `ccap_conflict` |
| FLW-011 `rights_cli_admin` | E-259, R0-34 §2.5 | Support, Lernende und Connector-Akteure verboten; CLI Liste/Annahme/JSON; Detailseite für #22 ohne, für #20 mit Formularen; Nonce je Aktion; Bestätigung bei Annahme; Admin-Hinweise „übernommen“ bzw. „Fallback“; Option im Deinstallations-Manifest, nicht autoload |
| FLW-012 `boundary_catalogue` | E-641 | jeder übernehmbare Ablauf ist eine verdrahtete, informative Mailart mit öffentlichem Auslöser; jede andere Mailart steht mit Grund in `NATIVE_ONLY` |

## 7. F-24 – `course.enroll`/`course.revoke` (E-646)

Nicht im Code. Die Suite-Spezifikation 1.0.0 reserviert nur den Präfix `course.`; die Actions CC-1…CC-4 kommen als MINOR (F-24), und der Befehlsprozessor wird parallel von R3-19 geändert. Entwurf für das MINOR: zwei Befehle über `ConnectorClient::command()` mit Pflichtfeldern (`idempotency_key`, `causation_id` gegen Schleifen W5, `user_id`, `course_uid`, `reason_code`, `source_reference` = Workflow-Lauf/-Schritt), feste Quelle `workflow` (Widerruf nur eigener Grants, `ccap_source_not_allowed`), Tagesgrenze je Connector (`429 ccap_rate_limited`, Bucket `workflow_action`), Betreiber-Schalter ab Werk aus (`404 ccap_feature_unavailable`, `reason: actions_disabled`), Audit je Befehl.

## 8. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-/Pro-Prüfung im Kern; „abgelaufen“ heißt nur „nicht registriert“. Free-Guard 0 Befunde.
- **Datenschutz:** Diagnose und Audit nur mit Ablauf-Schlüssel, Rolle, Zeit, Grund; nie Empfänger, Payload oder Mailtext. Übernahme setzt die Datenklassen-Freigabe des auslösenden Ereignisses voraus (E-120).
- **Sicherheit:** Annahme/Rücknahme nur #20, Connector-Akteure nie; Nonce je Aktion und Connector; Annahme mit Bestätigung; Beanspruchung nur durch den an seine ID gebundenen Client des aktuellen Übernehmers. Einladungen mit Token bleiben nativ.
- **Nebenläufigkeit (R0-21):** CAS auf `ccap_notification` (`UPDATE … WHERE status IN ('queued','retry_wait')`), Dedupe über `dedupe_key`; kein `FOR UPDATE`, CON-009-Liste unverändert.

## 9. Bewusst nicht umgesetzt / offen (E-647)

| Thema | Grund |
|---|---|
| Workflow-Captain-Connector mit `flow_owner`, Abnahme mit dem echten Partner | Workflow Captain Pro (E-570), R3-06/R3-19 |
| F-24-Befehle `course.enroll`/`course.revoke` | späteres MINOR der Suite-Spezifikation (E-646) |
| weitere übernehmbare Abläufe (Erinnerungen, `certificate_issued`, `access_transferred`) | erst nach ihrer Verdrahtung, als Minor der Liste |
| einstellbare Wartezeit, Vorgangsliste im Mail-Protokoll | nicht Teil der DoD |
| E-580 (Hook/Pull-API) | Frage an die Inhaberin, unverändert |

## Läufe

Lauf 30.11.2026 im Worktree `local/r317`, Datenbank `ccap_test_r317` (PHP 8.5):

Unit **284 / 3 820** (2 übersprungen, vorbestehend) · Integration **890 / 32 812**, 62 übersprungen, grün (16:54 min; neu `FlowHandoverTest` 12 Tests / 256 Zusicherungen, dreimal einzeln mit zufälliger Reihenfolge grün) · Multisite **905 / 42 572**, 62 übersprungen, grün (12:14 min) · phpcs 0 · PHPStan 0 (`--memory-limit=1G`) · Free-Guard 0 Befunde (302 Dateien) · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 487 msgids), 24 neue Texte in `de_DE` und `de_DE_formal` übersetzt, `.mo` neu · Schema unverändert **1.2.0** · keine neuen Hooks/Routen (`hooks.v1.json`, `routes.v1.json` unverändert) · CON-009-Liste unverändert (kein neues `FOR UPDATE`).

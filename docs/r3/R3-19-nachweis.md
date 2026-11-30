# R3-19 · Suite-Vertragsfehler und doppelte Finanzereignisse abnehmen – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r319` (auf PR #11: R3-01, Kern-Erweiterungen mit `CodeRedeemer` und Reconciler-Zielen, R3-10, R3-11/12/13/16, E-90)
**DoD (TODO R3-19):** Voucher-Reserve/Commit/Release, Teilrefund, doppelte Kauf-/Affiliate-Events, Replay, inkompatible Version und Recovery mit konkreten E2E-Fixtures.
**Umfang:** Inhaberentscheidung 30.11.2026 – Pro-Connectoren (WooCommerce, Voucher, Membership) liegen nur in `hastla007/captain-pro` (`addons/course-captain-pro`, Schlüssel `course.commerce`/`course.membership`), der Free-Kern enthält keinen Pro-Code. Dieser Nachweis deckt die **Kern-Abnahme**: dieselben Szenarien als partnerneutrale Fixtures, abgespielt gegen den echten Kern über den Connector-Vertrag v1. **Pro-Seite E2E in captain-pro** (siehe §7).
**Quellen:** R0-40 §1.2 (FIN-INV-01…08), §2 (Schlüssel), §3 (Voucher-Saga), §4.2/§4.3 (Status, Teilrefund), §5 (FR-01…FR-21), §6 (FIN-001…FIN-081); R0-19 §5.1, §5.4 Nr. 9/10, §6; R0-34 IA-03…IA-06, INT-003; R0-09 §2.2, §2.3, §4.4, G-06/G-13; Beschlüsse E-29, E-35, E-37, E-293, E-294, E-460…E-466, E-500…E-506, E-540…E-545, E-580…E-584, E-620; Nachweise `docs/r3/R3-02…R3-05-nachweis.md`, `R3-10-nachweis.md`, `R3-12-nachweis.md`. Neue Festlegungen **E-660…E-663** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-19“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Dreizehn partnerneutrale Finanz-Fixtures (Voucher-Reserve/Commit/Release, Zeitablauf und Partnerausfall, Void neben einer zweiten Quelle, Teilrefund je Position und als Betrag, Platzreduktion einer Gruppenposition, zurückgenommener Refund und Chargeback, Reihenfolgefehler, doppelte Kauf- und Affiliate-Ereignisse, Replay, inkompatible Partner- und Vertragsversion, Recovery über Retry/Reconcile/Pause) laufen gegen den echten Kern grün; dabei wurden zwei Kernlücken geschlossen: Grant-Ereignisse aus `source.sync`/Reconcile trugen einen Akteur außerhalb des Envelope-Formats (E-661), und eine zu alte oder zu neue Partnerversion konnte ein registrierter Connector nicht als `active_incompatible` melden (E-660).

## 2. Dateien

| Datei | Inhalt |
|---|---|
| `tests/fixtures/financial/fx01…fx13-*.json` | **neu:** 13 Fixtures (FX-01…FX-13), je Schritt Partneraktion + erwartete Kernwirkung |
| `tests/fixtures/financial/fixture.schema.json` | **neu:** Format der Fixtures (Schritte, Erwartungen, Platzhalter, Profile) – Vertrag für jeden Treiber |
| `tests/support/FinancialPartner.php` | **neu:** neutraler Connector (`grant_source`, `event_subscriber` mit `DeliveryContext`), dedupliziert auf `event_id` wie ein echter Konsument, schaltbare Partnerversion/-bereich, Zustellausfall |
| `tests/support/FinancialSource.php` | **neu:** Adapter + Mapper mit den Profilen `voucher` (E-502), `order` (E-466/E-462: Positionsrefund, Betragsrefund, Platzgruppen, `refund_reversed`), `affiliate` (keine Grants); Partnerausfall |
| `tests/support/FinancialFixtures.php` | **neu:** Lader und Strukturprüfung der Fixtures (auch ohne WordPress) |
| `tests/integration/FinancialEventsContractTest.php` | **neu:** Treiber (FX-01…FX-13 als Data-Provider) + FES-001…FES-004 |
| `tests/unit/FinancialInvariantsTest.php` | **neu:** FIN-050 (Kern bucht nie Geld), FIN-053 (kein Geldfeld im Ereigniskatalog), FES-005 (Fixtures gültig, Abdeckung), FES-006 (`ContractRange::below()`) |
| `src/Connector/PartnerDetection.php`, `src/Connector/ContractRange.php`, `src/Connector/ConnectorRegistry.php`, `src/Connector/CommandProcessor.php`, `src/Ops/IntegrationStatus.php` | Partner-Mindestversion (E-660), additiv |
| `src/Access/GrantReconciler.php`, `src/Connector/CommandProcessor.php`, `src/Ops/ConnectorRecovery.php` | Akteur `connector:<id>` für `source.sync`/Reconcile (E-661) |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/r0/ENTSCHEIDUNGEN.md` | Vertrag, Changelog, E-660…E-663 |

**Schema:** unverändert **1.2.0**. **Kein neues `FOR UPDATE`** (CON-009-Liste unverändert). **Keine neuen übersetzbaren Texte** (der Zustandstext „Gefunden … Benötigt …“ gilt jetzt auch für `version_too_high`); `.pot` unverändert.

## 3. Fixture → FIN-Fall → Test → Ergebnis

Treiber: `FinancialEventsContractTest::test_fixture` mit dem Datensatz = Dateiname. Partner `fin-<alias>`; Referenzen und Schlüssel werden je Lauf gesalzen.

| Fixture | Szenario (Schritte) | FIN-Fälle / Regeln | Test | Ergebnis |
|---|---|---|---|---|
| **FX-01** `fx01-voucher-reserve-commit` | reserviert → 2 Grants `pending_confirmation` (`voucher_reserved`), kein Zugang; Formular doppelt → `duplicate`; `committing` → `unchanged`; `committed` → `active` (`voucher_committed`); Commit wiederholt → `duplicate`; Partnersignal `voucher.redeemed` → `ccap_validation_failed`, kein Grant; verspäteter Reserve-Retry → `stale`; genau 2 × `grant.created`, 2 × `grant.activated` | FIN-003, FIN-004, FIN-015; R0-40 §2.3/§3.3, E-502 | `test_fixture@fx01…` | grün |
| **FX-02** `fx02-voucher-release` | `cancelled` nach Reserve → `revoked` (`voucher_cancelled`); später `committed` → kein Wiederaufleben (`ignored`, E-29); `lost` → `voucher_reservation_lost`; `released` → `released`; neuer Schlüssel n+1 → neuer Grant `active` | FIN-012, FIN-013, FIN-074; FR-12, E-29, E-505 | `test_fixture@fx02…` | grün |
| **FX-03** `fx03-voucher-timeout-partner-outage` | Partner fehlt bei Fristablauf → `failed` (`partner_unavailable`); nach Rückkehr `committed` → `active` (G-13, Revision 1); Zeitablauf → `failed` (`pending_timeout`), danach `released` ändert nichts und protokolliert nichts | FIN-040, FIN-076, FIN-016; E-503, E-294 | `test_fixture@fx03…` | grün |
| **FX-04** `fx04-voucher-voided-other-source` | Voucher-Grant + Shop-Grant für denselben Kurs; `voided` → nur Voucher-Grant `revoked` (`voucher_voided`), Zugang bleibt; `reactivated` → keine Wirkung; Neueinlösung (n+1) → neuer Grant; Shop-Vollrefund (Geschenkkartenzahlung) → nur Shop-Grant `revoked`, Zugang bleibt | FIN-073, FIN-074, FIN-055, FIN-027; FR-13/FR-16, E-35, CORE-04 | `test_fixture@fx04…` | grün |
| **FX-05** `fx05-order-partial-refund` | 3 Positionen bezahlt; Positionen 2 und 3 voll erstattet → nur deren Grants `revoked` (`item_refunded`), 2 × `grant.revoked`; Kurs c bleibt über manuellen Grant zugänglich; Betragsrefund ohne Position → `unchanged` | FIN-020, FIN-022, FIN-025; FR-03/FR-05 | `test_fixture@fx05…` | grün |
| **FX-06** `fx06-order-group-seat-reduction` | Gruppenposition 10 Plätze + Einzelposition; 9 Mitglieder; 3 erstattet → 7 Plätze über `GroupService::sync_source_group()`, die zwei zuletzt Beigetretenen verlieren den Zugang (R0-09 §4.4); Einzelposition erstattet → nur dieser Grant; alle Plätze erstattet → Gruppe `revoked` | FIN-021, FIN-020; FR-04, E-462 | `test_fixture@fx06…` | grün |
| **FX-07** `fx07-order-refund-reversed` | Refund → `revoked`; Refund gelöscht → neue Revision `active` (`refund_reversed`, Revision 2); manueller Widerruf wird von der Quelle nicht aufgehoben; Dispute → `suspended`, gewonnen → `active` (keine neue Revision); verloren → `revoked` (`chargeback_lost`); Refund danach ohne zweites Ereignis; erneut `paid` → keine Wiederaufnahme | FIN-024, FIN-031, FIN-032, FIN-036; FR-06/FR-08…FR-10, E-466 | `test_fixture@fx07…` | grün |
| **FX-08** `fx08-order-out-of-order` | unbezahlte Bestellung → kein Grant (E-293); Refund überholt `paid` → nichts angelegt, spätes `paid` (`object_version` 2 < 3) → `stale`; „gewonnen“ überholt „eröffnet“ → spätes „eröffnet“ `stale`, Grant bleibt `active` | FIN-026, FIN-034, FIN-008; FR-11, CORE-07 | `test_fixture@fx08…` | grün |
| **FX-09** `fx09-duplicate-purchase-events` | Hook-Sturm auf einen Zustand (eigene Schlüssel) → `stale` ohne Wirkung; gleicher Schlüssel 3 × → `duplicate`; gleicher Schlüssel, andere `object_version` bzw. Referenz → `ccap_idempotency_conflict`; direkter `grant.create` doppelt → `duplicate`, manipulierter Nutzer → Konflikt; neuer Schlüssel für denselben Quellschlüssel und anderen Nutzer → Konflikt (R0-09 §2.2), abgelehnt gespeichert | FIN-001, FIN-005, FIN-017; CORE-03 | `test_fixture@fx09…` | grün |
| **FX-10** `fx10-affiliate-events` | Affiliate-Partner ohne Grant-Quelle bucht „Provision“ (mit Betrag/Währung) 3 × → jedes Mal `ccap_source_not_allowed`, keine Inbox-Zeile; Provisionsrückbuchung als `grant.revoke` → abgewiesen, Zugang bleibt; partnerspezifischer Typ einer Grant-Quelle → `ccap_validation_failed`; unbekannte Geldfelder im `source.sync` toleriert und nirgends gespeichert; Affiliate erhält `grant.created`/`grant.activated` je genau einmal, ohne Geldfeld; Affiliate entfernt → Refund wirkt, keine Zustellzeile (E-620); Rückkehr `connected`, Replay holt das Ereignis mit derselben `event_id` nach | FIN-042, FIN-050, FIN-051/FIN-052 (Kernanteil: 0 Course-Buchungen), FIN-INV-01, FIN-INV-04; E-37, E-620, E-663 | `test_fixture@fx10…` | grün |
| **FX-11** `fx11-replay` | Replay ohne Flag → nichts; mit Flag → 2 zurückgesetzt, gleiche `event_id` **und** Zustell-ID, Abonnent wendet jede einmal an, kein neuer Grant/kein neues Ereignis; Dead-Letter nach Zustellausfall → Replay setzt zurück, Zustellung mit derselben Zustell-ID | FIN-006, FIN-007; IA-03, E-311, E-583, E-584 | `test_fixture@fx11…` | grün |
| **FX-12** `fx12-incompatible-version` | Partner auf 1.0.4 (Bereich `>=1.1.0 <3.0`) → `active_incompatible/version_too_low`; Reserve und Void → `409 ccap_incompatible_contract` (`reason`, nicht wiederholbar), keine Inbox-Zeile, Grant bleibt `active`; Zustellungen gehalten, nicht übersprungen (E-620); 3.1.0 → `version_too_high`; Connector-Build für Vertrag 2.x → `connector_contract_mismatch`; nach Update `connected` ohne neue Freigabe, der Partner sendet den Void erneut → wirkt einmal; Zustellungen nachgeholt | FIN-044, FIN-016; FR-20, INT-003, E-620, E-660 | `test_fixture@fx12…` | grün |
| **FX-13** `fx13-recovery` | Partner beim Refund nicht lesbar → `ccap_temporarily_unavailable` (wiederholbar, Inbox `failed`), gleicher Schlüssel nach Rückkehr → genau einmal ausgeführt, dann `duplicate`; verlorene `paid`-Nachricht → Reconcile einer Referenz legt an (E-543); verlorener Refund → Batch-Reconcile ändert genau eine Zeile, zweiter Lauf nichts; Pause während Refund → Grant-Übergänge erfolgen, Zustellungen bleiben `pending`; Zustellausfall → Dead-Letter → Retry aller (IA-04) → zugestellt mit stabilen Zustell-IDs | FIN-016, FIN-041, FIN-045, FIN-046, FIN-007; IA-04…IA-06, E-541…E-543 | `test_fixture@fx13…` | grün |

Für **jede** Fixture prüft der Treiber zusätzlich: kein Geld- oder Gutscheinschlüssel in den an Partner zugestellten Envelopes (FIN-INV-04) und keiner in den Inbox-Zeilen (Inbox speichert nur Befehl, Objektreferenz und Hash; FIN-INV-07).

### Weitere Tests

| Test | Anker | Inhalt | Ergebnis |
|---|---|---|---|
| FES-001 `interleaved_same_key` | CON-003, R0-19 §5.4 Nr. 9 | deterministische Verschränkung zweier Worker auf demselben Schlüssel: fremde Lease → `ccap_request_in_progress` (wiederholbar, keine Wirkung); Lease abgelaufen → Übernahme, genau einmal ausgeführt (`attempts` 2); danach `duplicate`; 1 Grant, 1 `grant.created` | grün |
| FES-002 `interleaved_partner_steps` | CORE-07, FIN-026/FIN-034 | Void (Rev. 3) überholt Commit (Rev. 2): mit `object_version` → Inbox `stale`, ohne → Reconciler `stale`; Endzustand `revoked` (`voucher_voided`), kein `grant.activated` | grün |
| FES-003 `parallel_duplicate_purchase_events` | FIN-002, CON-003 | Mehrprozess (`RaceRunner`, `CCAP_RACE_N`, Standard 4 × 2): gleicher Schlüssel parallel + Hook-Sturm mit eigenen Schlüsseln → genau ein `updated`, 1 Grant, 1 `grant.created`, 1 `grant.activated` | lokal **übersprungen** (kein pcntl); läuft in der CI-Zeile mit pcntl; FES-001/FES-002 decken die Verschränkungen deterministisch |
| FES-004 `partner_version_handshake` | E-660, INT-003, CT-08 | 8 Fälle (kein Bereich, `>=`, Vorabversion, zu neu, `^`, ungültiger Bereich, fehlende Version): Zustand/Grund, `partner.required`, Fehlerklasse, Statustext nennt den Bereich | grün |
| FIN-050 `core_never_books_money` (Unit) | FIN-INV-01…03, FIN-050 | kein `wpac_record_*`, `wpac_v1_record`, `/reinstatements`, `wc_create_refund(`, `wc_create_order(`, `->api_v1->`, `redemptions->refund(`, `vcap()` unter `src/`; Muster gegen Positivbeispiele geprüft | grün |
| FIN-053 `event_schemas_carry_no_money` (Unit) | FIN-INV-04, FIN-053 | Envelope und Payload (Pflicht + optional) aller Katalogtypen ohne Betrag/Währung/Steuer/Zahlungsart/Code/Gutscheinwert | grün |
| FES-005 `fixtures_are_valid_and_cover_the_r3_19_targets` (Unit) | — | alle Fixtures gültig, IDs eindeutig, jede I-Zeile mit Ziel R3-19 aus R0-40 §6 hat eine Fixture; 8 Fehlerarten werden erkannt | grün |
| FES-006 `range_below` (Unit) | E-660 | 12 Fälle `ContractRange::below()` | grün |

## 4. Gefundene Kernfehler

| Nr. | Fehler | Wirkung | Behebung | Test |
|---|---|---|---|---|
| F-1 | `GrantReconciler` schrieb Grant-Ereignisse aus `source.sync` und Reconcile mit dem Akteur `connector:<source_type>` statt `connector:<connector-id>` (so dokumentiert in `docs/API.md` und so bei `grant.create`). Quelltypen dürfen `_` enthalten (`woo_order`, R0-40 §2.2), `actor_ref` im Envelope nicht (`[a-z0-9-]`, E-581). | Jedes Grant-Ereignis eines Woo-Connectors (und jeder Quelle mit `_`) wäre gegen `event-envelope.v1.schema.json` ungültig gewesen; Partner, die validieren, hätten es abgelehnt. Bisherige Tests nutzten nur `fake`/`lifecycle`. Gefunden durch die Katalogprüfung der Outbox (R3-12) in FES-002. | Akteur optional an `reconcile()`; Befehlsprozessor und `ConnectorRecovery::reconcile()` übergeben `Actor::connector( $id )`; ohne Akteur `_` → `-` (E-661) | alle Fixtures (Katalogprüfung aktiv), FES-002 |
| F-2 | Ein registrierter Connector konnte eine zu alte oder zu neue **Partnerversion** nicht melden: die Registry kannte nur den Vertragsbereich, `PartnerDetection` nur „aktiv mit Version“. | FIN-044/INT-003 („Voucher Captain 1.0.x → `active_incompatible/version_too_low`“) war für Connectoren nicht erfüllbar; ein Connector musste selbst einen Fehler pro Befehl liefern, Zustellungen liefen weiter an einen inkompatiblen Partner (offen aus E-506/E-625). | `PartnerDetection::active( $version, $required )`, Handshake-Grund `version_too_low|version_too_high`, `partner.required`, `data.reason` an `ccap_incompatible_contract`, Text für `version_too_high` (E-660) | FX-12, FES-004, FES-006 |

Geprüft und **kein** Fehler: E-620 (keine Zustellzeilen während der Abwesenheit) gegen FR-20 – Ergebnis gleich über Replay (E-663, FX-10); Gruppen-Quellobjekte ohne Grant haben keinen Revisionsvermerk in `ccap_grant`, der Reconciler liest aber immer den aktuellen Snapshot und `sync_source_group()` ist idempotent (FX-06, kein doppelter Abbau).

## 5. Abdeckung R0-40 §6 (Ziel R3-19)

| FIN | Kern-Teil hier | Pro-Teil in captain-pro |
|---|---|---|
| FIN-001, FIN-005 | FX-09 | Woo-Hooks `payment_complete`/`processing`/`completed`, Dispute-Webhook 3 × mit echter Signatur |
| FIN-002 | FES-003 (CI mit pcntl), FES-001 | WOO-Race mit echtem Shop |
| FIN-006, FIN-007 | FX-11, FX-13 | 500 echte Bestellungen |
| FIN-016 | FX-03, FX-12, FX-13 | `vcap_temporary_failure` bei reserve/commit, `degraded` aus Partnerfehlern |
| FIN-024, FIN-027, FIN-031, FIN-032 | FX-04, FX-07 | echte Refund-/Dispute-Objekte; Affiliate-Korrektur aus Woo |
| FIN-040, FIN-041 | FX-03, FX-13 | Deaktivierung echter Plugins, 24 h Frist mit Retry-Job |
| FIN-042 | FX-10 | echtes Affiliate-Plugin |
| FIN-043 | – (Lizenz ist Pro, E-93) | captain-pro |
| FIN-044 | FX-12, FES-004 | Voucher Captain 1.0.x real |
| FIN-045 | FX-13 (Pause) | Haltemodus E-85 mit echtem Shop |
| FIN-050, FIN-053 | Unit-Tests oben (Kern) | gleicher Guard über `addons/course-captain-pro` |
| FIN-051, FIN-052, FIN-054, FIN-055 (E) | Kernanteil in FX-04/FX-10 (genau ein Grant je Quelle, 0 Course-Buchungen) | E2E mit Shop, Rabattcode, Partnerlink, Gutscheinkauf |

## 6. Wiederverwendung der Fixtures (captain-pro)

Die Fixtures sind partnerneutral und beschreiben **Partneraktion → erwartete Kernwirkung**; Format und Bedeutung jedes Schritts stehen in `tests/fixtures/financial/fixture.schema.json`, die Kern-Referenz ist der Treiber in `tests/integration/FinancialEventsContractTest.php`. captain-pro (`addons/course-captain-pro`) lädt sie in `tests/Course*` aus dem Kern-Checkout (CI-Job `course-core`, Pfad `<core>/tests/fixtures/financial/*.json`, optional mit `CourseCaptain\Tests\Support\FinancialFixtures::load()` aus der Autoload-Dev-Map des Kerns) und spielt sie über einen eigenen Treiber gegen die echten Connectoren: Profil `voucher` → `voucher-captain` (Quelle `voucher`, Saga-Zustände 1:1 nach E-502), Profil `order` → `woocommerce` (Quelle `woo_order`, Status nach E-466, Gruppenpositionen nach E-462), Profil `affiliate` → Affiliate-Plugin ohne Grant-Quelle. Erwartungen über Grants, Ereignisse, Zustellungen und Zustände gelten unverändert; Schlüssel- und Referenzwerte bildet der Pro-Treiber auf seine echten Schlüssel ab.

## 7. Pro-Seite (nicht in diesem Repository)

E2E mit echtem WooCommerce, Voucher Captain und Affiliate-Plugin, Saga-Retry-Job und Fristen, Lizenzrückfall (FIN-043), E-Zeilen FIN-051/052/054/055 und der FIN-050-Guard über das Add-on laufen in captain-pro (`course.commerce`, `course.membership`). R3-19 ist im TODO mit dem Vermerk **„Pro-Seite E2E in captain-pro“** abgehakt (E-662).

## 8. Querschnitt

- **Lizenz (R0-39):** keine Lizenz-/Pro-Prüfung im Kern; Test-Doubles nur unter `tests/`; Free-Guard 0 Befunde.
- **Datenschutz/Finanzen:** Kern speichert und sendet keine Beträge, Codes oder Provisionen (FX-Prüfung je Fixture, FIN-053); Inbox nur Befehl, Objektreferenz, Hash.
- **Nebenläufigkeit (R0-21):** keine neue Sperre, kein neues `FOR UPDATE`; Verschränkungen über Lease (FES-001) und `object_version`/Revision (FES-002, FX-08).
- **Vertrag:** additive Änderungen in 1.x (E-660), Fehlerbehebung am Akteur (E-661); `docs/API.md`, `docs/API-CHANGELOG.md`.

## Läufe

Lauf 30.11.2026 im Worktree `local/r319`, Datenbank `ccap_test_r319` (PHP 8.5):

Integration **895 / 32 412**, grün (63 übersprungen: Multisite-/Gruppenausschlüsse wie bisher und FES-003 ohne pcntl; neu `FinancialEventsContractTest` 17 Tests / 789 Zusicherungen) · Unit **288 / 3 862**, grün (2 übersprungen, vorbestehend; neu `FinancialInvariantsTest` 4 Tests) · phpcs 0 · PHPStan 0 (`--memory-limit=1G`) · Free-Guard 0 Befunde (300 Dateien) · Textdomain-Lint 0 · keine neuen übersetzbaren Texte (`.pot` unverändert) · Schema 1.2.0 · CON-009-Liste unverändert (kein neues `FOR UPDATE`). Die Katalogprüfung der Outbox (R3-12) war in allen Fixture-Läufen aktiv und hat F-1 gefunden. Mutationsprobe: zwei absichtlich falsche Erwartungen (Zugang eines entfernten Platzes, Revision nach Refund-Rücknahme) wurden vom Treiber erkannt.

# R3-02 · WooCommerce R3.1 – Mapping und Checkout (mit R3-03 · Refund und Recovery) – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/core` (auf `local/pr-r301`, R3-01; mit R3-20-Kern)
**DoD (TODO R3-02):** Produkte/Varianten/Orders/Guest/Seats zu Grant-Quellen; HPOS/API-Verträge.
**DoD (TODO R3-03):** Teilrefund/Chargeback/Out-of-order/Reconcile, E2E- und Security-Tests (noch offen, Stand in `TODO-WETTBEWERBSANALYSE.md`).
**Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur im privaten Repository `hastla007/captain-pro` als Add-on `addons/course-captain-pro`, nie in diesem Repository. **Kern-Teil hier, Pro-Teil in captain-pro `addons/course-captain-pro`:**

| Teil | Ort | Inhalt |
|---|---|---|
| **Kern** (dieser Nachweis) | `wp-coursemaster`, `src/` | neutrale, additive Erweiterung des Soll-Grant-Vertrags (E-462): quellgebundene Platzgruppen (Ergebnisschlüssel `groups`, `GroupService::sync_source_group()`), selektive Reaktivierung (`reactivate_after`, `reactivate_reason`), Audit-Beschriftung `group.seats_changed`; Ausschluss einer lokalen WooCommerce-Kopie `.woo/` (E-460) |
| **Pro-Teil in captain-pro** | `captain-pro`, `addons/course-captain-pro` | Connector `woocommerce` mit Quelle `woo_order` (Snapshot, Revision, Idempotenzschlüssel, Abgleich), Produkt-/Variations-Mapping und Produktreiter (E-461, E-465), eingefrorene Ziele, Statusregeln nach R0-40 §4.2/§4.3 (E-466), Kundenwechsel (E-463), Gastkauf nach E-30 (E-464), HPOS-Erklärung, Produktauflöser für Voucher-Zieltyp B; Woo-Suite mit gepinntem WooCommerce 11.3.1 (WOO-001…WOO-012, WOO-101…WOO-112, HPOS an/aus), PHPStan-Stubs, CI-Job |

**Quellen:** R0-40 §2.2 (`woo_order`), §4.1–§4.4, §5 FR-01…FR-11; R0-09 §4 (Gruppen/Seats, §4.4 Reduktion, §4.8 Wiedereinsetzung), §2.3 (manuelle Entscheidungen); R0-19 §5.8; R0-39 (FG-04/05/08, G-9); Beschlüsse E-29, E-30, E-117, E-430…E-434, E-480, E-482; neu **E-460…E-466** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-02/R3-03“, mit Vermerk, welche Festlegungen in captain-pro liegen). Clean Room (E-01): neu entworfen, nur gegen den öffentlichen Kernvertrag.

## 1. Ergebnis in einem Satz

Der Kern kann jetzt Grant-Quellen bedienen, die Plätze verkaufen und Widerrufe gezielt zurücknehmen: ein Mapper liefert neben Soll-Grants quellgebundene Platzgruppen, die der Reconciler über `GroupService::sync_source_group()` anlegt, verkleinert, sperrt, beendet und als neue Revision wiedereinsetzt, und `reactivate` lässt sich auf bestimmte Widerrufsgründe beschränken – neutral, opt-in und ohne Verhaltensänderung für bestehende Mapper; die WooCommerce-Quelle selbst ist Pro und liegt in captain-pro.

## 2. Kernvertrag (E-462)

| Schlüssel | Wirkung | ohne den Schlüssel |
|---|---|---|
| `reactivate_after` (Liste von Widerrufsgründen, je Soll-Grant) | `reactivate` erneuert nur einen beendeten Grant, dessen `revocation_reason` in der Liste steht; ein manueller oder fremder Widerruf wird nie von der Quelle aufgehoben | `reactivate` gilt für jeden beendeten Grant (E-482) |
| `reactivate_reason` (je Soll-Grant) | Grund der neuen Revision (z. B. `refund_reversed`) | `reactivated` |
| `groups` (Ergebnisschlüssel des Mappers) | je Eintrag `source_line`, `owner_user_id`, `name`, `seats`, `targets`, `target_status` `active|suspended|revoked`, `reason_code`, `valid_until`, `reactivate`: Gruppe mit Schlüssel `source_type` + `{reference}:{source_line}`; Anlage nur beim ersten `active` (Plätze ≥ 1, Besitzer existiert, mindestens ein vorhandener Kurs); weniger Plätze → R0-09 §4.4 (offene Einladungen zuerst, dann zuletzt Beigetretene); mehr Plätze → nur Grenze; Status an die Seat-Grants (manuelle Sperren bleiben); Besitzerwechsel mit Audit `group.owner_changed` (`source_subject_changed`); beendete Gruppe nur mit `reactivate` als neue Revision (§4.8); Audit `group.created`, `group.seats_changed`, `group.reinstated` | keine Gruppen |

`GroupService::sync_source_group( Actor, $source_type, $source_id, $spec )` ist öffentlich, aber nur für System-/Connector-Akteure (`ccap_forbidden` 403 für Nutzer); Quelltyp `manual`, ungültige Typen und Schlüssel → `ccap_invalid_param` 422; unbekannter Status → `unchanged`. Rückgabe `created|changed|unchanged`, im Reconciler-Ergebnis als `created`/`changed` gezählt. Die bisherigen Rümpfe von `reduce_seats()`, `set_status()`, `reinstate()` liegen jetzt in privaten Helfern (`shrink()`, `apply_status()`, `reinstate_locked()`), Verhalten unverändert; alles unter der Gruppensperre `group-seats:<id>` (Named Lock, kein neues `FOR UPDATE`, CON-009 unverändert).

Dateien: `src/Access/GrantReconciler.php`, `src/Access/GroupService.php`, `src/Access/SourceStatusMapper.php` (Vertragstext, Rückgabetyp `groups?`), `src/Ops/AuditView.php` (Beschriftung „Group seats changed“), `languages/*` (`.pot` neu, de_DE „Gruppenplätze geändert“, de_DE_formal gleich, `.mo` neu), `docs/API.md` („Rücknahme nur bestimmter Widerrufe und Quell-Gruppen“), `docs/API-CHANGELOG.md`. Werkzeug: `.gitignore`, `.gitattributes`, `tools/release/check-zip.php` und `tests/unit/DistributionTest.php` schließen `.woo/` aus (E-460). Kein Schemawechsel (bleibt 1.2.0), `src/Connector` unverändert, kein neuer Hook, keine REST-Route.

Nicht in diesem Repository (Inhaber-Entscheidung): kein Ordner `pro/`, keine Woo-Suite (`phpunit-integration-woo.xml.dist`, `tests/integration-woo/`), keine `tools/qa/stubs/woocommerce.php`, kein CI-Job `integration-woo`, keine `CourseCaptainPro`- oder `IntegrationWoo`-Einträge in `composer.json`, `phpcs.xml.dist`, `phpstan.neon.dist`. Free-Guard G-9 0 Befunde.

## 3. Tests (`@group R3-02`, `@group E-462`)

`tests/integration/SourceSeatGroupsTest.php` mit der Testquelle `tests/support/LifecycleSource.php` (Quelle `lifecycle`; neu schaltbar `reactivate_after`/`reactivate_reason`, Quellobjekte mit `groups`):

| Test | Anker | Inhalt |
|---|---|---|
| SSG-001 `selective_reactivation` | E-462, E-29, R0-09 §2.3 | `reactivate` nur nach gelistetem Grund (`source_withdrawn` → neue Revision mit `reactivate_reason`), `expired` nicht gelistet → `ignored`; manueller Widerruf bleibt; ohne `reactivate_after` wie E-482 |
| SSG-002 `group_created_once` | R0-40 §2.2, R0-09 §4 | Gruppe beim ersten `active` (Besitzer, Plätze, Name, Audit `group.created`), erneuter Abgleich ohne Duplikat; `suspended`, 0 Plätze, unbekannter Kurs, unbekannter Status legen nichts an |
| SSG-003 `seat_reduction` | R0-09 §4.4 | 4 Plätze, 3 Mitglieder + 1 Einladung → 2 Plätze: Einladung zuerst, dann zuletzt Beigetretene; mehr Plätze holen niemanden zurück; Audit `group.seats_changed` mit Grund |
| SSG-004 `status_and_reinstatement` | R0-09 §4.5/§4.8, E-29 | `suspended`/`active`/`revoked` an die Seat-Grants; kein zweites Ende; ohne `reactivate` keine Wiedereinsetzung, mit → Revision 2, Zugang zurück, Audit `group.reinstated` |
| SSG-005 `owner_change` | E-117 | unbekannter Nutzer ignoriert; Besitzerwechsel mit Audit `source_subject_changed`, Kontext pseudonymisiert |
| SSG-006 `rights_and_guards` | R0-19 §5.8 | Nutzer-Akteur → 403; `manual`, ungültiger Typ, leerer/zu langer Schlüssel → 422; unbekannter Status → `unchanged`; direkte Anlage idempotent |

Pro-Teil (in captain-pro, gegen diesen Kern): WOO-001…WOO-012 (Mapping, Checkout, HPOS) und WOO-101…WOO-112 (Refunds, Disputes, Reihenfolge, Recovery, Sicherheit) mit WooCommerce 11.3.1, HPOS an und aus; dort u. a. WOO-005/WOO-106 für Gruppenprodukte und WOO-103 für `refund_reversed` über diesen Kernvertrag.

## 4. Ergebnisse

Siehe `docs/r3/R3-04-nachweis.md` §5 (gemeinsamer Lauf des Branches `local/core`).

## 5. Querschnitt

- **Lizenz (R0-39):** keine Lizenz- oder Pro-Prüfung im Kern; die Erweiterung ist ein neutraler Vertrag für jede Grant-Quelle (FG-05).
- **Nebenläufigkeit:** Reconciler unter der Quellsperre (R0-09 R-04), Gruppenänderungen unter `group-seats:<id>`, CAS auf `row_version`; Eindeutigkeit der Quell-Gruppe über `UNIQUE (source_type, source_id)`.
- **Datenschutz:** keine neuen Daten; Audit-Kontext mit pseudonymisierten Personenreferenzen (`AuditIdentity`).

## 6. Bewusst nicht umgesetzt / offen

| Thema | Grund / Folgeaufgabe |
|---|---|
| WooCommerce-Quelle, Mapping, Checkout, Refund-/Dispute-Regeln, Woo-Suite und CI | Pro-Teil in captain-pro (`addons/course-captain-pro`) |
| Dispute-Webhooks, Zustimmungs-Gate (E-33), Auto-Produkte (E-34), Mitgliederrabatt (E-25a), Gast-Claim-Token | Pro-Folgeaufgaben (R3-03-Rest u. a.) |

# R3-05 · Voucher Captain R3.2 – Konflikt-/Race-Tests – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/core` (gemeinsam mit R3-04)
**DoD (TODO R3-05):** Parallelität, Doppelgrant, Rückabwicklung, Woo+Voucher-Kombination.
**Voraussetzung:** R3-04 (`docs/r3/R3-04-nachweis.md`).
**Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur in `hastla007/captain-pro` (`addons/course-captain-pro`). **Kern-Teil hier, Pro-Teil in captain-pro `addons/course-captain-pro`:** die Race-Tests prüfen den Voucher-Connector (Pro) und liegen deshalb mit ihm in captain-pro; hier bleiben die Kern-Garantien, auf die sie sich stützen.
**Quellen:** R0-36 §3.3 Nr. 9 und C10, R0-40 §3.3 (Lock-Reihenfolge L1 → LV → L2), §6 FIN-012/FIN-055/FIN-073, FIN-INV-02/05; R0-09 §6 (R-01…R-13), R0-21 §5 (Paralleltests „P“, `RaceRunner`); CORE-04; E-35, E-500…E-506.

## 1. Ergebnis in einem Satz

Parallele und verschränkte Einlösungen erzeugen nie einen zweiten Grant, nie einen Zugang ohne endgültige Einlösung und widerrufen nie einen Grant einer anderen Quelle – der Kern sichert das über den Idempotenzschlüssel der Route, Inbox-Dedupe (`duplicate`/`stale`), die Objektsperre der Connector-Befehle und die `grant_source`-Eindeutigkeit; die Szenarien gegen den Voucher-Connector laufen im Pro-Teil.

## 2. Kern-Teil (hier)

| Garantie | Ort | Test |
|---|---|---|
| ein Idempotenzschlüssel der Route = eine Wirkung; anderer Inhalt → 409; offene Anfrage → `ccap_request_in_progress` | `src/Learner/CodeRedeemRoutes.php` (`ccap_request_idempotency`, `INSERT IGNORE`) | CRD-003 |
| gleicher Befehlsschlüssel → `duplicate`, ältere `object_version` → `stale`, Objektsperre je Quellobjekt | `src/Connector/CommandProcessor.php` (R3-01, unverändert) | CONN-Tests (R3-01) |
| ein Grant je `grant_source`, Widerruf einer Quelle lässt andere Quellen unberührt (CORE-04) | `src/Access/GrantService.php` (unverändert) | AccessTest, CORE-Tests |
| Reconciler unter der Quellsperre, `source_seq` gegen veraltete Revisionen | `src/Access/GrantReconciler.php` | SDG-003, CRD-007 |

Kein neues `FOR UPDATE` (CON-009 in `tests/integration/ConcurrencyGaps2Test.php` unverändert).

## 3. Pro-Teil in captain-pro

`VoucherRaceTest` VRC-001…VRC-006 als deterministische Verschränkungen (Retry-Job gegen Anfrage, zwei Lernende ein Code, verlorene Reservierung, parallele Saga-Schritte, Storno-Signal vor Commit-Antwort, Woo+Voucher FIN-055/FIN-073) und VRC-007…VRC-009 als Mehrprozess-Tests mit `RaceRunner` (Doppelklick, N Lernende ein Code, parallele Retry-Jobs; mit PHP 8.5 + pcntl ausgeführt, ohne pcntl übersprungen), Fake-Partner `FakeVoucherCaptain` mit Test-Naht; wiedereintrittsfähige Named Locks und Merker `voucher_voided` im Pro-Paket.

## 4. Ergebnisse

Kern: siehe `docs/r3/R3-04-nachweis.md` §5. Pro-Teil: im ursprünglichen Lauf vor dem Umzug 9/9 grün (mit pcntl), VRC-007…009 dreimal mit `CCAP_RACE_N=10` grün, 0 Deadlocks; Wiederholung in captain-pro gegen diesen Kern.

## 5. Bewusst nicht umgesetzt / offen

| Thema | Grund / Folgeaufgabe |
|---|---|
| VRC-006 gegen den echten Woo-Connector | Pro-Teil, R3-06 |
| E2E mit echtem Voucher Captain (FIN-052) | R3-19/R3-06 |
| Lastschwellen für große N | R3-06 |

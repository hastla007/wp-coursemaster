# R3-04 · Voucher Captain R3.2 – Reserve/Grant/Commit – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/core` (auf `local/pr-r301`, R3-01; mit R3-20- und R3-02-Kern)
**DoD (TODO R3-04):** Code-Claim, eindeutiger Einlöseweg, Fehlerkompensation, Dedupe.
**Voraussetzung:** R3-03 laut TODO; nach **E-396** parallel zu R3-02/R3-03 begonnen.
**Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur im privaten Repository `hastla007/captain-pro` als Add-on `addons/course-captain-pro`, nie in diesem Repository. **Kern-Teil hier, Pro-Teil in captain-pro `addons/course-captain-pro`:**

| Teil | Ort | Inhalt |
|---|---|---|
| **Kern** (dieser Nachweis) | `wp-coursemaster`, `src/` | Connector-Fähigkeit `code_redeemer` (Interface `CodeRedeemer`), einziger Einlöseweg für Lernende R0-19 **R-52 `POST /me/codes/redeem`** (nur solange ein Redeemer registriert ist), übersetzte Fehlertexte der Codes aus R0-19 §3.4, Reconciler-Ziel `failed` (E-500, E-503) |
| **Pro-Teil in captain-pro** | `captain-pro`, `addons/course-captain-pro` | Connector `voucher-captain` (Quelle `voucher`, `source_reference` = `redemption_key`): Port auf `vcap()->redemptions`, Saga S0–S6 mit eigener Tabelle `ccap_source_saga`, Grants zustandsbasiert über `source.sync`, Kompensation (`release`, `revoked`/`failed`), Retry-Job, Zieltypen A/B, Fehlerabbildung R0-40 §3.5 (E-501, E-502, E-504…E-506); Tests VCH-001…VCH-012 mit Fake-Partner, `VoucherSourceTest` |

**Quellen:** R0-19 R-52, §2.1 (Rate-Limits), §3.2/§3.4 (Fehlercodes), §5.7/§5.8; R0-40 §3 (Saga, für den Pro-Teil); R0-09 G-06/G-13; R0-39 (FG-04/05/08, G-9); Beschlüsse E-30, E-46, E-53, E-279, E-430…E-434, E-480; neu **E-500…E-506** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-04/R3-05“, mit Vermerk, welche Festlegungen in captain-pro liegen). Clean Room (E-01): neu entworfen, ohne LB-Vorbild und ohne Voucher-Captain-Code.

## 1. Ergebnis in einem Satz

Lernende lösen Codes ausschließlich in Course Captain ein: der Kern stellt dafür einen neutralen Einstieg bereit (`POST /me/codes/redeem` mit Anmeldung, Pflicht-Idempotenzschlüssel und fail-closed Rate-Limit), den nur ein registrierter, kompatibler und freigegebener Connector mit der Fähigkeit `code_redeemer` bedient, und der Reconciler kann einen ausstehenden Grant als `failed` beenden; das Partnerprotokoll (Voucher Captain, Saga, Kompensation) ist Pro und liegt in captain-pro.

## 2. Kern-Dateien

| Datei | Inhalt |
|---|---|
| `src/Connector/CodeRedeemer.php` | neu: `CodeRedeemer extends GrantSourceConnector`, `redeem_code( int $user_id, string $code, array $context )` |
| `src/Connector/ConnectorRegistry.php` | `CAPABILITIES` + `code_redeemer`; Registrierung verlangt Interface **und** `grant_source` (sonst `invalid_capabilities`) |
| `src/Connector/Connector.php` | Doku der Fähigkeiten |
| `src/Learner/CodeRedeemRoutes.php` | neu: R-52 (Anmeldung, `Idempotency-Key` UUID Pflicht → sonst 428, `ccap_request_idempotency` 7 Tage, nur `redeemed` gespeichert; Rate-Limit `code_redeem` 10/Konto und 30/IP je Stunde, fail-closed `503 limiter_unavailable`; Redeemer nur kompatibel und freigegeben, sonst `404 ccap_feature_unavailable`; Aufruf isoliert über `ConnectorRegistry::guard()`; Fehlercodes außerhalb `ccap_*` → `ccap_partner_error`; nur `reason`, `retry_after`, `partner_code`, `bucket` werden weitergegeben; der Code wird nie gespeichert) |
| `src/Learner/LearnerRoutes.php` | ruft `CodeRedeemRoutes::routes()` |
| `src/Rest/RestContract.php` | Titel/Texte für `ccap_code_*`, `ccap_feature_unavailable`, `ccap_partner_error` (neutral, kein Existenzorakel K-14) |
| `src/Access/GrantReconciler.php`, `src/Access/SourceStatusMapper.php` | Soll-Ziel `failed` (E-503, additiv, zusammengeführt mit E-462/E-482) |
| `languages/*` | `.pot` neu, 18 neue Texte in `de_DE` (du) und `de_DE_formal` (Sie), `.mo` neu |
| `docs/API.md`, `docs/API-CHANGELOG.md` | Vertrag „Code-Einlösung“, Soll-Ziel `failed`, Changelog |

Routen-Snapshot `docs/api/routes.v1.json` unverändert: R-52 ist nur registriert, wenn ein Redeemer registriert ist (`ApiContractTest` grün). Kein Schemawechsel (bleibt 1.2.0), kein neuer Hook, kein neues `FOR UPDATE` (CON-009 unverändert). Kein Ordner `pro/`, kein `CourseCaptainPro\` in diesem Repository (Free-Guard G-9 0 Befunde).

## 3. Tests (`@group R3-04`, `@group E-500`)

`tests/integration/CodeRedeemTest.php` mit dem Test-Redeemer `tests/support/FakeCodeRedeemer.php` (Fähigkeiten `grant_source` + `code_redeemer`, Quelle `fake`; Codes konfigurierbar als Grant über den eigenen `ConnectorClient`, `pending`, Ausnahme, kaputte Antwort oder `WP_Error`) und `tests/support/LifecycleSource.php` (neu `waiting` → `pending`, `aborted` → `failed`):

| Test | Anker | Inhalt |
|---|---|---|
| CRD-001 `route_only_with_a_redeemer` | E-500, E-433 | ohne Redeemer (auch mit reiner Grant-Quelle) keine Route; registriert ohne Freigabe → `404 ccap_feature_unavailable`, kein Redeemer-Aufruf; Freigabe → 200, Abschalten → 404, Zugang bleibt; `code_redeemer` ohne `grant_source` oder ohne Interface → `invalid_capabilities` |
| CRD-002 `login_and_idempotency_key` | R0-19 §2.3 | 401 ohne Anmeldung; ohne bzw. ungültiger `Idempotency-Key` → 428 `ccap_idempotency_key_required`; unbekannter Kurs → 404; direkter Aufruf anonym → `ccap_auth_required` |
| CRD-003 `redeem_and_idempotency` | E-500, R0-19 R-52 | Erfolg über die eigene Grant-Quelle (`redeemed/created`, `grant_uids`, `course_uid`, Kontext mit Kurs und Correlation-ID); gleicher Schlüssel → gespeicherte Antwort `duplicate` ohne zweiten Aufruf; anderer Inhalt → 409 `ccap_idempotency_conflict`; ohne Kurs → Ziel des Redeemers; `pending` gibt den Schlüssel frei; Code nie gespeichert |
| CRD-004 `error_mapping_and_isolation` | E-500, K-14 | `ccap_code_invalid` 422 mit `reason`, `ccap_code_already_used` 409 nur mit erlaubten Details; fremder Code → `ccap_partner_error` 502; Ausnahme oder kaputte Antwort → 503 `ccap_temporarily_unavailable` ohne Ausnahmetext; abgelehnte Anfrage gibt den Schlüssel frei |
| CRD-005 `rate_limit_is_fail_closed` | E-46 | 11. Versuch → 429 `ccap_rate_limited` (`details.bucket = code_redeem`, `retry_after`); defekter Zählerspeicher → 503 `limiter_unavailable`; gesperrte Anfragen erreichen den Redeemer nie |
| CRD-006 `rights` | RBAC, E-431 | Freigabe durch Lernende → `ccap_forbidden`; der Redeemer kann keine fremde Quelle schreiben (`ccap_source_not_allowed`); Grants nur mit eigener Quelle |
| CRD-007 `reconciler_target_failed` | E-503, G-06 | `failed` legt nie einen Grant an; `pending_confirmation` → `failed` (Grund der Quelle); `revoked` danach ändert und protokolliert nichts; kein Zugang |

Pro-Teil (in captain-pro, gegen diesen Kern): VCH-001…VCH-012 (FIN-003/004/012/014/016/019/040/044/076: Saga, Dedupe, Replay, Out-of-order, Partnerausfall, Kompensation, Frist, Freigabe, Rechte und Fehlerabbildung, Produktziel, Rate-Limit, Paketierung) mit Fake-Partner `FakeVoucherCaptain`, Unit `VoucherSourceTest`.

## 4. DoD-Abdeckung

| DoD | Kern-Teil hier | Pro-Teil in captain-pro |
|---|---|---|
| Code-Claim | R-52 mit Konto (E-30), Kontext mit Kurs | Partner-Vorprüfung, Reservierung, Kontobindung, Zieltypen A/B |
| eindeutiger Einlöseweg | einziger Weg über Course (E-279): R-52 → `CodeRedeemer`; Route nur mit registriertem Redeemer, Einlösung nur bei Freigabe (CRD-001) | Saga; `vcap_voucher_redeemed` erzeugt nie einen Grant |
| Fehlerkompensation | Isolation von Ausnahmen, Reconciler-Ziel `failed` (CRD-004, CRD-007) | `release`, Grants `revoked`/`failed`, Retry mit demselben Schlüssel, G-13 |
| Dedupe | Idempotenzschlüssel der Route (CRD-003), Inbox-Dedupe und `grant_source`-Eindeutigkeit (R3-01) | Einlöseschlüssel, `UNIQUE` der Saga |

## 5. Ergebnisse

Lauf 30.11.2026 im Worktree `local/core` (R3-20-Kern, R3-02-Kern und R3-04-Kern zusammen), Datenbank `ccap_test_core`:

Integration **813 Tests / 48 451 Assertions**, grün (62 übersprungen wie zuvor: Multisite-/Gruppenausschlüsse; neu `SourceSeatGroupsTest` 6, `CodeRedeemTest` 7 Tests; `SourceDesiredGrantsTest`, R3-01-Contract-, Reconciler-, Gruppen- und `ApiContractTest`-Snapshots unverändert grün) · Unit **195 / 3 587** (2 übersprungen, vorbestehend `DistributionTest`: `build-zip.php` kann im Container `proc_open` nicht starten; der neue `.woo/`-Negativfall läuft dort mit) · phpcs 0 · PHPStan 0 · Free-Guard 0 Befunde · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie, je 3 327 Übersetzungen, 0 offen) · `.pot` neu (+19 Texte) · CON-009 unverändert (kein neues `FOR UPDATE`).

## 6. Querschnitt

- **Finanzen (R0-40 §1):** der Kern bucht nichts und kennt keinen Partner; kein Betrag in Route, Inbox oder Events.
- **Datenschutz:** der Code wird nie gespeichert (nur als Hash im Idempotenzvergleich); Fehlerantworten ohne Partnerinterna und Ausnahmetexte.
- **Sicherheit:** Anmeldung, Nonce, Idempotenzschlüssel, fail-closed Rate-Limit, neutrale Fehler ohne Existenzorakel (K-14), eigene Quelle erzwungen, Freigabe nur `ccap_manage_integrations`.
- **Lizenz (E-93):** keine Lizenzprüfung im Kern; das Pro-Add-on dockt nur über `course_captain_register_connectors_v1` an.

## 7. Bewusst nicht umgesetzt / offen

| Thema | Grund / Folgeaufgabe |
|---|---|
| Voucher-Connector, Saga, Saga-Tabelle, Partner-Port, Retry-Job | Pro-Teil in captain-pro (`addons/course-captain-pro`) |
| Betreiberaktion „Gutscheinwert zurückgeben“ (E-283) | R3-19 (Pro) |
| `active_incompatible` aus der Partnerversion (FIN-044), `degraded` bei Partnerfehlern (FIN-016) | brauchen eine Erweiterung von `ConnectorRegistry` (Partner-Mindestversion, Fehlerzähler); R3-16/R3-19 |
| Einlöse-Oberfläche im Lernbereich | UX R3-13; R-52 ist die API dafür |
| Zieltyp A als echtes `AccessOffer` | Kern hat noch kein Zugangsangebot (E-504) |

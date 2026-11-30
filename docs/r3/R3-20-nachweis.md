# R3-20 · Membership-Adapter – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r320-core` (auf `local/pr-r301`, R3-01)
**DoD (TODO R3-20):** Mitgliedschaft als Grant-Quelle über den GrantSourceAdapter (Pro), Statusabbildung nach R0-40, Tests FIN-080/081.
**Voraussetzung:** R3-01 (Connector-Vertrag v1).
**Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur im privaten Repository `hastla007/captain-pro` als Add-on `addons/course-captain-pro` (Produktschlüssel = Ordner = Textdomain = `course-captain-pro`), nie in diesem Repository. R3-20 ist deshalb in zwei Teile geteilt:

| Teil | Ort | Inhalt |
|---|---|---|
| **Kern** (dieser Nachweis) | `wp-coursemaster`, Branch `local/r320-core` | neutrale, additive Erweiterung des Soll-Grant-Vertrags (E-482): Reconciler-Ziel `expired`, optionale Schlüssel `reactivate`/`sync_valid_until`, `GrantService::source_validity()`, kein erneutes Beenden |
| **Pro-Teil in captain-pro** | `captain-pro`, Branch `local/course-pro`, `addons/course-captain-pro` | Funktion `course.membership` (Namensraum `CourseCaptainPro\Membership`: `MembershipProvider`, `MembershipStatus`, `PlanCourseMap`, `MembershipSource`, `MembershipConnector`, `MembershipClaims`), Statusabbildung nach R0-40 §2.4, Planwechsel, FIN-081; Tests MBR-001…MBR-010 gegen diesen Kern; Beschreibung `captain-pro/docs/COURSE-PRO.md` |

**Quellen:** R0-40 §2.4 (`membership`), §5 FR-17…FR-21, §6.9 FIN-080/081; R0-19 §5.8 (GrantSourceAdapter/Reconciler); R0-39 §1 (FG-04/FG-05/FG-08, G-9); R0-09 G-14/G-15; Beschlüsse E-29, E-203, E-301, E-430…E-434; R3-20-Abschnitt in `docs/r0/ENTSCHEIDUNGEN.md` (E-480 ersetzt, E-481/E-483/E-484 nach captain-pro verschoben, E-482 Kernvertrag). Clean Room (E-01): neu entworfen, ohne LB-Vorbild und ohne Code eines bestimmten Mitgliedschafts-Plugins.

## 1. Ergebnis in einem Satz

Der Kern kann jetzt Grant-Quellen bedienen, die Ende und Wiederaufnahme selbst führen (Mitgliedschaften, Abos): ein Soll-Grant darf `expired` sein, mit `reactivate` nach einem Ende eine neue Quellrevision anlegen und mit `sync_valid_until` das Laufzeitende der Quelle übernehmen – neutral, opt-in und ohne Verhaltensänderung für bestehende Mapper; die Mitgliedschaftsquelle selbst ist Pro und liegt in captain-pro.

## 2. Soll-Grant-Vertrag (E-482)

| Schlüssel / Ziel | Wirkung | ohne den Schlüssel |
|---|---|---|
| `target_status: expired` | `active`/`suspended` → `expired` (Grund der Quelle, Outbox `grant.expired`); als Erstzustand nichts | – (neu) |
| `reactivate: true` | `active` auf einem `expired`/`revoked` Grant → neue Quellrevision über `GrantService::reactivate()` (Grund `reactivated`, E-29, R0-40 §2.4); `valid_until` des Soll-Grants wird übernommen | `ignored` wie bisher (E-29: kein automatisches `revoked → active`) |
| `sync_valid_until: true` | `valid_until` (auch `null`) der Quelle wird auf `active`/`suspended` übernommen: `GrantService::source_validity()` (CAS, Event `extended`, Outbox `grant.extended`, `access.changed` nur bei Wechsel); auch direkt nach einem Statuswechsel im selben Abgleich; nie bei `valid_until_locked` (manuelle Verlängerung, G-14) | Ende bestehender Grants unverändert (nur bei Neuanlage gesetzt) |
| `expired`/`revoked` auf einem beendeten Grant | ändert und protokolliert nichts | bisher Grant-Ereignis `ignored` (einzige Verhaltensänderung, in `docs/API-CHANGELOG.md` vermerkt) |

Dateien: `src/Access/GrantReconciler.php`, `src/Access/GrantService.php` (neu `source_validity()`), `src/Access/SourceStatusMapper.php` (Vertragstext), `docs/API.md` („Soll-Grants“), `docs/API-CHANGELOG.md`. Kein Schemawechsel, keine REST-Route, kein Hook, keine übersetzbaren Texte (`.pot` unverändert).

Nicht in diesem Repository (Owner-Entscheidung): kein Ordner `pro/`, kein `CourseCaptainPro` in `composer.json` (`autoload-dev`), `phpcs.xml.dist`, `phpstan.neon.dist`, `.gitattributes`, `tools/release/check-zip.php` oder `DistributionTest`. Die J-17-Negativliste bleibt wie in R3-01; der Free-Guard G-9 verbietet weiterhin jeden Bezug von `src/` auf `CourseCaptainPro\`.

## 3. Tests (`@group R3-20`, `@group E-482`)

`tests/integration/SourceDesiredGrantsTest.php` mit der Testquelle `tests/support/LifecycleSource.php` (Adapter und Mapper in einem, Quelle `lifecycle`, neutrale Status `running`/`ending`/`paused`/`lapsed`/`withdrawn`; Schlüssel `reactivate`/`sync_valid_until` je Instanz schaltbar):

| Test | Anker | Inhalt |
|---|---|---|
| SDG-001 `target_expired_without_opt_in_keys` | E-482, E-29 | Ziel `expired` beendet (Outbox `grant.expired`, kein Zugang); `active` danach ohne `reactivate` → `ignored`; Ende bestehender Grants ohne `sync_valid_until` unverändert; Erstzustände `paused`/`lapsed`/`withdrawn` legen nichts an; Ereignisfolge |
| SDG-002 `no_second_end` | E-482 | `withdrawn`/`lapsed` auf `expired` bzw. `lapsed` auf `revoked`: keine Änderung, kein Ereignis (kein `ignored`-Rauschen); `revocation_reason` bleibt |
| SDG-003 `reactivate_as_new_revision` | E-29, G-15 | `expired@1` → `active@2` (Grund `reactivated`), `revoked@2` → `active@3` mit übernommenem Ende; `source_seq` = Revision; veraltete Revision → `stale`, keine Reaktivierung |
| SDG-004 `source_owned_end_date` | G-14 | Ende setzen, gleiches Ende = nichts, Rücknahme → offen, `suspended` → `active` mit Ende in einem Abgleich, Event-/Outbox-Folge; manuell verlängertes (gesperrtes) Ende gewinnt |
| SDG-005 `source_validity_guards_and_unknown_status` | K-02 | `source_validity()` nur für `active`/`suspended` und ungesperrt, meldet Wechsel; unbekannter Grant/beendeter Grant → `false`; unbekannter Quellstatus → `no_change` ohne Ereignis |

Gegenprobe: dieselben Tests ohne die Kernänderung → 4 Fehlschläge, 1 Fehler.

Pro-Teil (in captain-pro, gegen diesen Kern gelaufen): MBR-001 FIN-080 (Lebenszyklus mit Reaktivierung), MBR-002 Statusmatrix, MBR-003 Replay, MBR-004 Out-of-order, MBR-005 abgeschalteter Connector, MBR-006 Rechte, MBR-007 Planwechsel, MBR-008 FIN-081, MBR-009 Partnerausfall, MBR-010 Konfiguration und „Kern nennt das Add-on nicht“; dazu Mapper- und Lizenztests (`captain-pro/docs/COURSE-PRO.md`).

## 4. Ergebnisse

Lauf 30.11.2026 im Worktree `local/r320-core`, Datenbank `ccap_test_r320core`:

Integration **800 Tests / 29 500 Assertions**, grün (62 übersprungen wie zuvor: Multisite-/Gruppenausschlüsse; neu `SourceDesiredGrantsTest` 5 Tests; alle R3-01-Contract-Tests und die Reconciler-Tests CORE-07/OUTBOX unverändert grün) · Unit **195 / 3 585** (2 übersprungen, vorbestehend `DistributionTest` ohne git im Container) · phpcs 0 · PHPStan 0 · Free-Guard 0 Befunde · Textdomain-Lint 0 · `.pot` unverändert.

captain-pro (`local/course-pro`) gegen diesen Kern: `tests/Course` 31 Tests grün, Unit-Suite 2 244 Tests grün.

## 5. Querschnitt

- **Lizenz (R0-39):** keine Lizenz- oder Pro-Prüfung im Kern; die Erweiterung ist ein neutraler Vertrag für jede Grant-Quelle. Das Pro-Add-on dockt nur über `course_captain_register_connectors_v1` an (FG-05).
- **Nebenläufigkeit:** `source_validity()` mit CAS und Wiederholung wie `transition()`; der Reconciler arbeitet weiter unter der Quellsperre (R0-09 R-04).
- **Datenschutz:** keine neuen Daten; Events und Outbox wie bisher ohne Personenbezug.

## 6. Bewusst nicht umgesetzt / offen

| Thema | Grund / Folgeaufgabe |
|---|---|
| Mitgliedschaftsquelle, Statusabbildung, Planwechsel, FIN-081 | Pro-Teil in captain-pro (`addons/course-captain-pro`) |
| CI von captain-pro gegen `main` | braucht R3-01 und E-482 in `main` dieses Repositorys (Job `course-core` dort) |
| Einstellungsbrücke für Felder von Add-ons (S1) | Kern zeigt/speichert heute keine Add-on-Felder (nur Hinweiszeilen und Registerdefinitionen); eigene Aufgabe |
| Abfrage `grants` je Anbieter derselben Quelle eingrenzen | R3-01-Nachpflege in `QueryService` |

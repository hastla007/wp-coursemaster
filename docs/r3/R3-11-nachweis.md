# R3-11 · Vertrags- und Upgrade-Kompatibilität – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r311` (auf PR #10: Schema 1.2.0, Connector-Vertrag R3-01, Kern-Erweiterungen, R3-10)
**DoD (TODO R3-11):** WP/Woo/Partner-/Pro-Versionen, Deaktivierung, Rollback, Downgrade und Mischversionsfälle getestet.
**Umfang:** Inhaberentscheidung 30.11.2026 – Pro-Code nur in captain-pro. Dieser Nachweis deckt den **Free-Kern-Teil**: Upgrade-Pfade des Kernschemas, Restore, Deaktivierung, Downgrade nach E-90, Versionshandshake des Connector-Vertrags und das Verhalten des Kerns gegenüber Add-on-Builds verschiedenen Alters – alles mit Test-Doubles (`FakeConnector`, `FakeProAddon`), ohne Pro-Code. **WooCommerce-Versionsmatrix** (11.2.2+, HPOS an/aus, gepinnte Woo-Suite 11.3.1, CI-Job dort) und die Matrix **echter Pro-Versionen** (LIC-006/-022/-032/-069, `requires_core`) liegen in **captain-pro** (R3-02, R3-18).
**Voraussetzungen:** R3-06 und R3-09 sind formal **offen** (gemeinsames Integrations-Gate und Abnahmematrix mit echten Connectoren, captain-pro). Der Kern-Teil hängt nur am Vertrag R3-01 und am Schema-Upgrade R1-40 und ist ohne sie vollständig prüfbar; die Wiederholung mit echten Connectoren folgt mit R3-06/R3-09.
**Quellen:** R0-37 §3.4 (K-1/K-2), §4.4, §6.2 (E-90), MIG-016/019/021/024/026; R0-16 R-B/R-C, REC-018/023/025; R0-19 §1.5/§1.6, §5.4, §6 (Übergänge, W15), CT-08/CT-09; R0-20 §1.2 (WP-Regel), R0-18 §1.3 (Matrix, MINVER-1, J-17b); R0-39 §2.2 (Handshake), §3.3, T-10, E-274, FG-05; R0-34 IA-07, E-258; E-90, E-430…E-434, E-541, E-570 (Abkündigung zwei MINOR + sechs Monate, R-3.7). Neue Festlegungen **E-620…E-625** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-11“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Jeder veröffentlichte Schemastand (1.0.0, 1.1.0, 1.2.0) wird mit Daten (Grants, Events, Zustellungen, Inbox-Zeilen, Notizen, Integrationszeilen) über jeden Auslöser verlustfrei auf den aktuellen Stand gehoben, ein älteres Backup lässt sich zurückspielen und erneut heben, Deaktivierung mit offener Arbeit verliert nichts und stellt einmal zu, ein neueres Schema wird nie angefasst (mit E-90-Deckung läuft der Betrieb normal, ohne wird geschrieben nur mit 503), und Connector- bzw. Add-on-Builds älterer, aktueller und neuerer Vertragsstände werden allein über den Vertragsbereich zugelassen oder ohne Fatal angehalten, ohne dass sich das Free-Verhalten ändert – dabei wurden zwei Produktfehler gefunden und behoben (§5).

## 2. Matrix (Fall → Test → CI-Zeile)

CI-Zeilen nach `.github/workflows/ci.yml` und R0-18 §1.3: **J-12** Integration in **M-Z** (PHP 8.5, WP 7.1.4, MariaDB 12.3), **M-U** (PHP 8.5, WP 7.0.8, MariaDB 12.3), **M-M** (MySQL 8.4), **M-M9** (MySQL 9.7); **J-12 M-MS** (Multisite, eigener Job mit derselben Suite); **J-11** Unit (PHP 8.5, 8.6 experimentell); **J-17** Build-ZIP mit Artefakttest; **J-17b** alte Laufzeit. „J-12 (alle)“ = M-Z, M-U, M-M, M-M9 und M-MS.

| # | Fall | Test | CI-Zeile |
|---|---|---|---|
| 1 | Upgrade-Pfad 1.0.0 → 1.1.0 → 1.2.0 mit Daten (Grants, Events, Zustellungen, Legacy-Inbox, Notizen, Integrationszeilen), K-2-Lesen auf jeder Stufe, Wiederholungslauf ohne Wirkung | `UpgradeCompatibilityTest::test_UPG_001_release_path_keeps_data` | J-12 (alle) |
| 2 | Übersprungenes Release 1.0.0 → aktuell über jeden Auslöser (Aktivierung T-1, Admin T-3, Cron T-5, CLI; Frontend plant nur) und veraltete Versionsmarke bei schon aktuellen Tabellen | `…::test_UPG_002_skipped_release_every_trigger` | J-12 (alle) |
| 3 | Restore eines Backups von 1.1.0 in eine Site mit aktuellem Code und neueren Daten, danach Upgrade; Connector-Freigabe fail-closed, Partner-Replay heilt verlorenen Grant | `…::test_UPG_003_restore_older_backup_then_upgrade` | J-12 (alle) |
| 4 | Deaktivieren/Reaktivieren mit offenen Zustellungen (intern + Connector) und hängendem Inbox-Befehl | `…::test_UPG_004_deactivate_reactivate_with_pending_outbox_and_inbox` | J-12 (alle); ZIP-Ebene zusätzlich J-17 `artifact-test.sh` |
| 5 | Rollback der Dateien ohne E-90-Deckung (Contract-Schritt, zwei Minor): keine DDL, CLI Exit 1, Site Health kritisch, Schreiben 503, keine Zustellung, Daten unverändert | `…::test_UPG_005_newer_schema_without_e90_cover_is_never_touched` | J-12 (alle) |
| 6 | WordPress-Untergrenze 7.0 und aktuelle Linie 7.1 (Anforderung, Kopfzeile, CI-Zeilen) | `…::test_UPG_006_wordpress_floor_and_current_line` | **M-U** (7.0.8) und **M-Z** (7.1.4) führen die ganze R3-11-Suite aus |
| 7 | Downgrade um eine Minor, nur Expand (E-90 a): normaler Betrieb, Info statt Fehler, keine Migration, Marken und unbekannte Schritte unberührt | `DowngradeE90Test::test_E90_001_one_minor_expand_only_runs_normally` | J-12 (alle) – **`@group E-90`**, grün seit dem E-90-Merge in `local/next` (§6) |
| 8 | Downgrade abgelehnt (Contract, zwei Minor, fehlende/ungültige Marke): 503 mit `details.reason = schema_newer` | `DowngradeE90Test::test_E90_002_refusal_names_schema_newer` | J-12 (alle) – `@group E-90` |
| 9 | Downgrade, dann Re-Upgrade: keine Datenschritte doppelt, Zeilen der alten Version bleiben | `DowngradeE90Test::test_E90_003_reupgrade_after_downgrade` | J-12 (alle) – `@group E-90` |
| 10 | Handshake-Matrix: Connector mit aktuellem, älterem, neuerem und ungültigem Vertragsbereich | `ContractCompatibilityTest::test_CC_001_handshake_matrix` | J-12 (alle) |
| 11 | Simulierte Vertragssprünge des Kerns (0.1.0 → 0.1.1/0.2.0/1.0.0/1.1.0/2.0.0) für dieselben Bereiche; Regeln PATCH/MINOR/MAJOR | `tests/unit/ContractBumpMatrixTest` CB-001…CB-003 | J-11 |
| 12 | Mischversion über Requests: Connector-Update braucht neueren Kern → `active_incompatible`, Zustellungen pausiert, zurück → einmal zugestellt, Freigabe bleibt | `ContractCompatibilityTest::test_CC_002_connector_update_needing_newer_core_pauses_deliveries` | J-12 (alle) |
| 13 | Partner-Versionen: Update, deaktiviert, entfernt; Grants bleiben, Zustellungen pausiert | `…::test_CC_003_partner_update_deactivation_and_removal` | J-12 (alle) |
| 14 | Pro fehlt / älter / neuer (Build für aktuelle und vorige Minor, älterer und neuerer Vertrag, fehlendes Merkmal, neuerer Build ohne eigene Prüfung) – Free-Verhalten identisch (FG-05) | `…::test_CC_004_addon_absent_older_newer` | J-12 (alle) |
| 15 | Pro deaktiviert mit freigegebenem Connector und offenen Zustellungen; Betreiber-Abschaltung überspringt weiterhin | `…::test_CC_005_addon_deactivated_with_open_deliveries` | J-12 (alle) |
| 16 | Pausierte Zustellungen enden nach der Aufbewahrung (E-258) als Dead-Letter `retention` | `…::test_CC_006_paused_deliveries_end_at_retention` | J-12 (alle) |
| 17 | Abkündigungsfenster (zwei MINOR + sechs Monate, E-570/R-3.7) und Handshake-Funktionen dokumentiert | `…::test_CC_007_deprecation_window_documented` | J-12 (alle) |
| 18 | Upgrade-Matrix wächst mit dem Schema (neue Version ohne Eintrag → rot) | `ContractBumpMatrixTest::test_UM_001_schema_history_matches_code` | J-11 |
| 19 | Unter der Mindestlaufzeit (PHP 8.4 / WP 6.9): Installation ohne Fatal, Aktivierung abgelehnt ohne Schreiben, Hinweis | `tools/release/old-runtime-test.sh` (bestehend, RC-047) | J-17b |
| 20 | Bestehende Bausteine, auf denen die Matrix aufsetzt | `UpgradeProbeTest` (REC-023, REC-018), `MigrationResumeTest` (MIG-001…026), `RecoveryTest`, `NotesTest::NOTE-010/011`, `ConnectorContractTest::CONN-002/003/013/014`, `R2AcceptanceTest::R2-06-M1`, `tests/unit/ContractRangeTest` | J-12 / J-11 |

**WordPress 7.0 ↔ 7.1:** Der Code verzweigt nicht nach WordPress-Version (nur `function_exists` für Core-APIs, die es in beiden Linien gibt); deshalb ist die Abdeckung die Ausführung der ganzen Integrationssuite in **M-U (7.0.8)** und **M-Z (7.1.4)** (R0-20 §1.2: aktuelle und vorige Hauptversion). Untergrenze darunter: J-17b. UPG-006 prüft, dass Anforderung, Plugin-Kopf und CI-Zeilen zusammenpassen.

## 3. Dateien

| Datei | Inhalt |
|---|---|
| `tests/integration/UpgradeCompatibilityTest.php` | **neu:** UPG-001…UPG-006 |
| `tests/integration/DowngradeE90Test.php` | **neu:** E90-001…E90-003 (`@group E-90`) |
| `tests/integration/ContractCompatibilityTest.php` | **neu:** CC-001…CC-007 |
| `tests/integration/CompatFixture.php` | **neu:** gemeinsames Fixture (Kurs, Lernende, Grant/Notiz/Inbox-Helfer, DDL-Zähler, „neueres Schema“) |
| `tests/unit/ContractBumpMatrixTest.php` | **neu:** CB-001…CB-003, UM-001 |
| `tests/support/SchemaHistory.php` | **neu:** veröffentlichte Schemastände mit ihren Deltas (aus der Historie von `Schema.php`), Zurückdrehen/Anwenden/Marke (E-622) |
| `tests/support/ContractMatrix.php` | **neu:** gemeinsame Tabelle der Vertragsbereiche × simulierte Kernversionen (E-621) |
| `tests/support/FakeProAddon.php` | **neu:** Add-on-Double, das nur den öffentlichen Vertrag nutzt (Handshake nach R0-39 §2.2) |
| `tests/support/FakeConnector.php` | additiv: einstellbare Partnerversion |
| `src/Connector/ConnectorRegistry.php` | **Fix 1:** `halted_subscribers()` hält auch freigegebene, aber gerade nicht austauschfähige Connectoren an (E-620) |
| `src/Event/OutboxDispatcher.php` | nur Kommentar (E-620) |
| `src/Learning/NoteRoutes.php` | **Fix 2:** `StorageException` → `503 ccap_temporarily_unavailable` statt 500 (K-2, E-624) |
| `docs/r0/ENTSCHEIDUNGEN.md` | E-620…E-625 |
| `docs/r3/R3-11-nachweis.md` | dieser Nachweis |

Schema unverändert **1.2.0**; keine neuen Hooks, Routen, Optionen oder Texte für Übersetzer (der 503-Text der Notiz-Route läuft wie alle Fehlercodes über die übersetzte Code-Tabelle von `RestContract`).

## 4. Vorgehen bei der Simulation

- **Ältere Releases** werden nicht mit altem Code nachgebaut (der lässt sich im selben Prozess nicht laden), sondern als *Struktur* emuliert: aktuelle Definition minus die Deltas der neueren Releases (`SchemaHistory::RELEASES`, aus `git log -G"VERSION = " -- src/Storage/Schema.php`: 1.1.0 = `ccap_note` in a176d6c, 1.2.0 = `ccap_integration` und fünf Spalten/zwei Schlüssel in `ccap_inbox_event` in 625a9c6), dazu Versionsmarke, Kompatibilitätsmarke und fremder Fingerprint des Releases. Was das alte Release geschrieben hätte, schreiben die Tests direkt in die alten Spalten (Legacy-Inbox-Zeilen, Notizen von 1.1.0). UM-001 erzwingt, dass jede neue Schemaversion hier einen Eintrag bekommt (E-622).
- **„Neueres Schema“** (Downgrade): eine zusätzliche Tabelle mit Eigentümerkommentar, eine zusätzliche nullable Spalte in `ccap_note`, ein unbekannter laufender Backfill-Schritt, Versionsmarke 1.3.0 bzw. 1.4.0, Kompatibilitätsmarke je Fall.
- **Backup/Restore:** Zeilen aller eigenen Tabellen (ohne generierte Spalten) und alle eigenen Optionen roh; Restore dreht die Struktur auf den Backup-Stand zurück und spielt Zeilen und Optionen exakt ein.
- **Vertragssprung des Kerns:** `COURSE_CAPTAIN_CONTRACT_VERSION` ist eine Build-Konstante ohne Filter (E-621). Der Handshake ist ausschließlich `ContractRange::satisfies( Bereich, laufender Vertrag )` (Registry und Add-on-Handshake); CC-001 zeigt das für den laufenden Vertrag, CB-001 wertet dieselben Bereiche gegen simulierte Kernversionen aus.
- **Pro-Versionen:** `FakeProAddon` prüft wie R0-39 §2.2 `course_captain_contract_version()` gegen den eigenen Bereich und `course_captain_supports()` je benötigtem Merkmal und registriert erst dann seinen Connector; ohne eigene Prüfung muss der Kern-Handshake ihn stoppen.

## 5. Gefundene Fehler (Produktcode)

| # | Fehler | Wirkung | Fix | Test |
|---|---|---|---|---|
| F-1 | Offene Zustellungen eines **freigegebenen** Connectors, der in einem Request nicht austauschen kann (Add-on deaktiviert oder gerade im Update, Partner deaktiviert/entfernt, nach Partner-Update `active_incompatible`), wurden vom Dispatcher als `skipped/disabled` abgeschlossen – als hätte der Betreiber abgeschaltet. Widerspricht R0-19 §6 („Wechsel nach `active_incompatible` pausiert nur die betroffenen Zustellungen“, R0-32 W15) und R0-34 IA-07 (nur die Abschaltung überspringt). | Events gingen für den Partner bei jeder Mischversions- oder Deaktivierungsphase still verloren (Replay erst R3-12) | `ConnectorRegistry::halted_subscribers()` nimmt Connectoren mit gespeicherter Freigabe (`ccap_integration.opt_in = 1`), die nicht austauschfähig sind, in die Anhalteliste des Claims auf; sie bleiben `pending` bis zur Rückkehr bzw. höchstens bis E-258 (30 Tage → Dead-Letter `retention`) | CC-002, CC-003, CC-005, CC-006 |
| F-2 | `GET`/`POST` der Notiz-Routen warfen auf einem Schema ohne `ccap_note` (neuer Code vor der Migration von 1.0.0, W1) eine ungefangene `StorageException` → HTTP 500. Verstößt gegen K-2/MIG-016 (Lesen: 200 oder 503, nie 500); NOTE-011 prüfte nur Lektionsseite und „Meine Notizen“. | 500 im Update-Fenster für Lernende mit geöffneter Lektion | `NoteRoutes::run()` fängt `StorageException` → `503 ccap_temporarily_unavailable` (`retryable`), wie die Lektionsseite | UPG-001 |

Beobachtung ohne Fix: Die gespeicherten Versionen in `ccap_integration` (`connector_version`, `contract_range`, `partner_version`) werden ohne Zustandswechsel höchstens alle 5 Minuten aufgefrischt (Schreibdrossel); Status, Diagnose und Handshake nutzen immer die Live-Werte. CC-003 dokumentiert das.

## 6. Ergebnisse

Lauf 30.11.2026 im Worktree `local/r311`, Datenbank `ccap_test_r311`:

phpcs 0 Fehler (`src`, `tests/support`, `tests/unit`, neue Integrationstests) · PHPStan 0 (`--memory-limit=1G`) · Free-Guard 0 Befunde (Selbsttest OK) · Unit **276 / 3 708** grün (2 übersprungen, vorbestehend: `DistributionTest` braucht git/ZipArchive im Container; neu `ContractBumpMatrixTest` 81 Fälle) · Integration **841 / 24 066**, 62 übersprungen (vorbestehende Multisite-/Gruppenausschlüsse), **3 Fehlschläge = E90-001…E90-003** (Meldung „E-90 not merged?“), sonst grün · Multisite (`phpunit-integration-multisite.xml.dist`) **856 / 37 842**, 62 übersprungen, dieselben 3 E-90-Fehlschläge, sonst grün · **Gegenprobe:** `DowngradeE90Test` gegen den Arbeitsstand des parallelen E-90-Auftrags (Kopie im Scratch-Verzeichnis) **3 / 39 grün**.

**Integrationslauf `local/next` (30.11.2026, nach dem Merge von `local/e90`, `local/r311`, `local/r312`, `local/r313`; Datenbank `ccap_test_next`, PHP 8.5):** Unit **284 / 3 815** (2 übersprungen, vorbestehend) · Integration **878 / 42 131**, 62 übersprungen, grün (11:40 min lokal) · Multisite **893 / 44 633**, 62 übersprungen, grün (≈ 13 min) · phpcs 0 · PHPStan 0 · Free-Guard 0 · Textdomain-Lint 0. E90-001…E90-003 grün. Beim Multisite-Lauf korrigiert: PST-003 (`ProviderStatusTest`) erlaubt zusätzlich die WordPress-Netzwerktabellen (`sitemeta`, `site`, `blogs`, `blogmeta`), die der Kern auf Multisite für Rechteprüfungen liest (`site_admins`); Partner-Tabellen bleiben verboten.

## 7. Bewusst nicht hier / offen

| Thema | Wo |
|---|---|
| WooCommerce-Versionsmatrix (11.2.2+, HPOS an/aus, Classic/Block-Checkout), Woo-Suite | captain-pro (R3-02/R3-03, gepinnt 11.3.1, eigener CI-Job) |
| Echte Pro-Versionen gegen Free-Minor (E-274 `requires_core`, LIC-006/-022/-023/-032/-069) | captain-pro (R3-18, Pro-Matrix in `pro-release.yml`) |
| Partner-Mindestversion → `active_incompatible` (Registry kennt nur Erkennung, keinen Partner-Versionsbereich) | R3-19 (mit echtem Voucher Captain) |
| Upgrade mit echtem Alt-Release-ZIP (altes ZIP installieren, neues darüber) | Release-Spur/R3-09; der Kernpfad ist hier mit emulierten Ständen und in J-17 mit dem aktuellen ZIP geprüft |
| Replay verlorener Events nach Restore/Abschaltung | R3-12 (IA-03); bis dahin heilt der Partner über `source.sync` bzw. Befehls-Replay (UPG-003) oder Reconcile (E-543) |
| E-90-Kompatibilitätsmodus selbst | eigener Auftrag (E-520), in `local/next` zusammengeführt; E90-001…003 dort grün (§6, Integrationslauf) |

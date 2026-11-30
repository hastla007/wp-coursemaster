# R2-05 · R2-Abnahme und Free-/Pro-Check – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r205` (auf `local/r2` mit R2-01, R2-03, R2-04; R2-02 als R1-46 vorgezogen, E-168)
**DoD (TODO R2-05):** P0-Neuheiten getestet, keine Regression oder vorgezogene Suite-Abhängigkeit.
**Quellen:** R0-12 Gate D-2 (eigener Katalog je R2-Feature: positiv, negativ, Rechte, Export/Eraser, Migration; erfüllt R2-06; UX-Nachtest E-170); R0-11 (Stufen F2, ER-1 „einmal Free, immer Free“, BS-05, BS-07, BS-24, BS-29, Zeile „Kursvorlagen, Demokurse, Duplikation“, A-19/L-22 für Aufgaben F1 nach E-168); R0-39 §1.2 (Free-Guard G-1…G-15); Nachweise R2-01, R2-03, R2-04, R1-46. Datenschutz- und Rechteteil: `docs/r2/R2-06-nachweis.md`. Clean Room (E-01): keine Fremdvorlage.

## 1. Free-/Pro-Check (R0-11)

| R2-Funktion | Matrix R0-11 | Stufe | Befund im Code | Test |
|---|---|---|---|---|
| Private Lernnotizen (R2-01) | BS-07 „Lernnotizen (R2-01)“ | **F2** | keine Lizenz-/Rechteprüfung, keine Mengen-„Testphase“; Grenzen (10 000 Zeichen, 50 je Lektion, 2 000 je Person, Rate-Limit) sind Schutzgrenzen, keine Editionsgrenzen (ER-1) | `R2FreeBoundaryTest`, `NotesTest` |
| Text-/Dateiaufgaben (R2-02 → R1-46) | BS-07 Abgabe-Workflow, A-19, L-22 | **F1** (E-168) | Bewertung durch Trainer/Autor/Kursmanager Free (E-288); Gradebook/Raster bleiben Pro und sind nicht im Code | `R2FreeBoundaryTest`, `AssignmentTest` |
| Kurs duplizieren, Starter-Vorlagen (R2-03) | „Kursvorlagen, Demokurse, Duplikation“, BS-24, BS-29 | **F2** | keine Pro-Abfrage; Vorlagen über den Free-Importer | `R2FreeBoundaryTest`, `CourseTemplatesTest` |
| Builder-Komfort (R2-04) | BS-05 | **F2** | keine Pro-Abfrage; Erklärungsfeld (G-12, Pro) nicht berührt | `R2FreeBoundaryTest`, `BuilderWorkflowTest` |

**Ergebnis:** Nichts Neues ist versehentlich Pro-gesperrt; kein Pro-Code ist in den Free-Kern gelangt. `tests/unit/R2FreeBoundaryTest.php` prüft die 14 R2-Dateien statisch auf Lizenz-/Entitlement-Begriffe, Pro-Namensraum oder „Pro“-Text, WooCommerce, Gutschein, Connector/Webhook, Kaufquellen-Logik (`PurchaseSources`, `GrantSourceAdapter`), Rechte-Schlüssel des Lizenzkatalogs (`'course.<feature>'`) und Upsell-Texte; zusätzlich darf der Free-Guard in diesen Dateien weder Befunde noch Allowlist-Einträge haben. Free-Guard über den ganzen Baum: 0 Befunde.

## 2. Keine vorgezogene Suite-Abhängigkeit

- Die R2-Dateien binden nur Kernklassen ein (`Access\ContentGate`, `Policy\*`, `Storage\*`, `Import\*`, `Question\*`, `Event\AuditLog`/`Outbox`); keine Klasse aus Commerce, Connectoren (R3-01) oder Pro (`R2FreeBoundaryTest::test_r2_code_has_no_suite_dependency`).
- Keine neuen Filter/Actions für Erweiterungen, keine `class_exists`-Sonden auf Woo/Voucher/Pro (einzige Sonde: `ZipArchive` für Office-Dateien in `AssignmentFiles`).
- Alle R2-Tests laufen ohne Woo, Voucher, Pro oder Lizenz (Testumgebung hat keine Erweiterungen).

## 3. Gate D-2 je Feature (R0-12)

| Kategorie | R2-01 Notizen | R2-02/R1-46 Aufgaben | R2-03 Duplikat/Vorlagen | R2-04 Builder |
|---|---|---|---|---|
| positiv | NOTE-001, -005, -006, -007 | `test_GM_195_state_machine`, `test_rest_routes`, `test_completion_rules` | `test_duplicate_is_a_fresh_deep_copy`, `test_templates_import_as_own_draft_courses` | alle 8 Tests in `BuilderWorkflowTest` (Positivteil) |
| negativ | NOTE-002, -005 | `test_MED_033_034_limits_and_scanner`, `test_GM_196_files_rights_and_privacy` | `test_foreign_content_is_not_duplicated`, `test_templates_are_neutral_and_translated` | Negativspalte §3 R2-04-Nachweis (veraltetes Formular, gefälschte Nonce, Positionen) |
| Rechte | NOTE-003, -004 | `test_GM_196…`, `test_rest_routes`, **neu** `R2AcceptanceTest::test_assignment_rights_across_users_courses_and_trainers` | `test_duplicate_rights_and_http`, `test_template_rights_rest_and_screen`, **neu** `test_duplicate_admin_post_requires_its_nonce` | Abonnent-Fälle in `BuilderWorkflowTest`, **neu** `test_builder_rights_across_authors` |
| Export/Eraser | NOTE-008 | `test_GM_196…`, **neu** `test_export_and_erasure_of_notes_and_assignments` | **neu** `test_duplicates_and_templates_carry_no_personal_data` | keine eigenen Personendaten (Frage-Autor `author_user_id` → `null` beim Löschen, PRIV-001); Duplikat/Restore schreibt nur Audit (pseudonymisiert) |
| Migration | NOTE-010, NOTE-011, **neu** `test_schema_1_1_0_expand_only_and_downgrade_rules` | Δ-8-Spalten seit R1 (Schema 1.0.0, `SchemaTest`, `UpgradeProbeTest`) | keine Schemaänderung (Importpfad: bestehende Import-Tests) | keine Schemaänderung (Transient für Einmal-Token, läuft nach 1 Tag ab) |
| UX-Nachtest E-170 | NOTE-006/007 (A11y-DOM) | R1-46: Oberfläche offen (siehe Rest) | offen (R2-03 O-3) | erledigt durch KI-Agenten (E-393), Menschen-Runde E-394 offen |

Die in R2-06 gefundenen Lücken sind mit `tests/integration/R2AcceptanceTest.php` geschlossen (Matrix in `R2-06-nachweis.md`).

## 4. Regression

| Lauf (30.11.2026, PHP 8.5, MariaDB, DB `ccap_test_r205`) | Ergebnis |
|---|---|
| Unit `phpunit.xml.dist` | **177 Tests / 3 508 Zusicherungen grün** (2 übersprungen, vorbestehend) |
| Integration `phpunit-integration.xml.dist` | **773 Tests / 28 688 Zusicherungen grün** (62 übersprungen, umgebungsbedingt wie bisher) |
| Multisite `phpunit-integration-multisite.xml.dist` | **788 Tests / 20 612 Zusicherungen**, 3 Fehlschläge MS-005/014/015 (Option `course_captain_installation_uuid`, vorbestehend seit `d1a9773`, wird parallel behoben), sonst grün inkl. `R2AcceptanceTest::test_multisite_isolation_and_network_erasure` |
| phpcs | 0 Fehler |
| PHPStan | 0 Fehler |
| Free-Guard | 277 Dateien, 0 Befunde |
| Textdomain-Lint / `check-address` | 0 / 0 (du/Sie) |

Neu gegenüber R2-04: `R2AcceptanceTest` (10 Tests Single-Site, 11 Multisite) und `R2FreeBoundaryTest` (2 Unit-Tests). Keine bestehende Zusicherung musste geändert werden; die Korrekturen aus R2-06 (B-1…B-4) brechen keinen vorhandenen Test.

## 5. Rest

- UX-Nachtest E-170 für Notizen-Oberfläche und Vorlagen mit Menschen (E-394) sowie Produktivitätsmessung → R1-29/R2-07.
- R2-04 R-1 (Kurs-Export ohne feste Lektionsfragen) wird parallel im Export-Fix (`PackageExporter`) bearbeitet, nicht hier.

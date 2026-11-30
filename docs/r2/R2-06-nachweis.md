# R2-06 · Zusätzliche Funktionen auf Lizenz- und Datenschutzgrenzen prüfen – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r205`
**DoD (TODO R2-06):** Notizen/Abgaben/Vorlagen mit Export, Eraser, Rechte- und Datenmigrations-Tests abgeschlossen.
**Quellen:** R0-17 §5 (Export/Eraser, Datenminimierung), PRIV-001 (`PrivacyService::PERSON_COLUMNS`); R0-31 §2.1 (RT-36, RT-45, RT-46); R0-07 (fremd = 404, M-06/M-07/M-10a); R0-25 MS-R-07, MS-R-14, MS-018; R0-37 §6.2 (E-90, Downgrade), MIG-016/MIG-019; R0-16 §2.5 (Uninstall); E-168, E-289, E-397, E-410, E-411. Lizenzteil: `docs/r2/R2-05-nachweis.md`. Keine neue Inhaberentscheidung nötig (keine E-440 ff.).

## 1. Befunde und Korrekturen

| Nr. | Befund | Schwere | Korrektur (Commit) | Test |
|---|---|---|---|---|
| B-1 | **Netzweite Kontolöschung (Multisite) löschte nur auf der aktuellen Site.** `wpmu_delete_user()` löst weder `delete_user` noch `deleted_user` je Site aus; Notizen, Abgaben mit Dateien und alle übrigen Lerndaten blieben auf den anderen Sites (MS-018 war spezifiziert, aber nicht umgesetzt; betrifft auch R1-Daten). | hoch (Löschpflicht) | `PrivacyService::on_network_delete_user()` an `wpmu_delete_user`: Eraser und Einladungsbereinigung auf jeder Site mit gespeicherter Schemaversion (auch bei deaktiviertem Plugin), `switch_to_blog` nur hier (MS-R-07), Fehler einer Site werden protokolliert und blockieren die Löschung nicht (`0301075`) | `R2AcceptanceTest::test_multisite_isolation_and_network_erasure` (ohne Fix rot) |
| B-2 | **Deinstallation mit Datenlöschung ließ hochgeladene Aufgaben-Dateien und Selbstauskunfts-Exportdateien liegen** (Tabellen weg, Dateien im privaten Ordner blieben – personenbezogen). | hoch | `Uninstaller::delete_personal_files()` → `AssignmentService::purge_all()` und `DataExport::purge_files()` vor dem Tabellen-Drop; restlicher Ordner-Schritt R0-16 §2.5 Nr. 7 bleibt R1-23 O-5 (`a71f1cd`) | `test_uninstall_removes_r2_data_and_files` (ohne Fix rot) |
| B-3 | **Verwaiste Notizen nach Downgrade (E-90):** Der R1-Code (1.0.0) kennt `ccap_note` nicht; löscht er in dieser Zeit ein Konto, blieben dessen Notizen ohne Frist (RT-46) für immer. Ebenso bei Kontolöschung auf einer Site mit inaktivem Plugin. | mittel | Retention-Schritt `RT-46_orphan_notes`: Notizen nicht mehr existierender Konten werden entfernt; Notizen bestehender Konten nie (`eb0d6a9`); R0-31 RT-46 ergänzt | `test_orphaned_notes_are_removed_by_retention` (ohne Fix rot), NOTE-009 weiter grün |
| B-4 | **Datenschutztext-Vorschlag nannte Aufgaben-Abgaben nicht** (Text, Dateien, Bewertung; wer sie sieht; Frist RT-45). | mittel | Absatz in `PrivacyService::policy_html()` mit Frist aus `raw_answers_years_after_course_end` (`0301075`), de_DE/de_DE_formal (`3afeddf`) | `test_privacy_text_names_notes_and_assignments` (ohne Fix rot) |
| B-5 | R0-31 §1 Nr. 3 nannte die Frist RT-45 noch „offen“ (durch E-289 entschieden). | Doku | Text korrigiert | – |

## 2. Matrix Funktion × Prüfung → Test

`R2A` = `tests/integration/R2AcceptanceTest.php`, `NT` = `NotesTest`, `AT` = `AssignmentTest`, `CT` = `CourseTemplatesTest`, `BW` = `BuilderWorkflowTest`.

| Prüfung | Notizen (R2-01) | Aufgaben inkl. Dateien (R1-46/R2-02) | Duplikat und Vorlagen (R2-03) | Builder (R2-04) |
|---|---|---|---|---|
| WP-Exporter | NT `test_NOTE_008_export_and_erasure`; R2A `test_export_and_erasure_of_notes_and_assignments` | AT `test_GM_196_files_rights_and_privacy`; R2A `test_export_and_erasure_of_notes_and_assignments` (Text, Dateimetadaten, Bewertung mit Rückmeldung; nie Bewerter-ID/-Mail, nie Speicherpfad) | keine Personendaten: R2A `test_duplicates_and_templates_carry_no_personal_data` (keine Zeile in einer Personen-Tabelle, nur erlaubte Meta, Autor = handelnde Person) | Fragen: `author_user_id` (PRIV-001 `null`) |
| Selbstauskunft (Exportdatei) | R2A `test_export_and_erasure_of_notes_and_assignments` | dto. | – | – |
| Eraser / Kontolöschung | NT NOTE-008 | AT GM-196; R2A `…notes_and_assignments` (Datei gelöscht; Bewerter-Löschung behält Bewertung mit `graded_by = 0`) | Quelle-Notiz bleibt bei ihrer Person, Kopie hat keine | – |
| Netzweite Kontolöschung (Multisite) | R2A `test_multisite_isolation_and_network_erasure` | dto. (Abgabe und Datei auf Site 2 gelöscht) | – | – |
| Rechte: fremde Person (IDOR) | NT NOTE-003 | AT `test_rest_routes`; R2A `test_assignment_rights_across_users_courses_and_trainers` (Detail, Abgeben, Datei hinzufügen/entfernen, Entwurf mit fremder UID, Bewerten, Dateiauslieferung → 404/403) | CT `test_duplicate_rights_and_http` | R2A `test_builder_rights_across_authors` |
| Rechte: anderer Kurs | NT NOTE-002 (Lektion anderer Kurs 404) | R2A (Lektion unter fremdem Kurs → 404/409 nur lesend, keine Kette; ohne Zugang 403) | CT `test_duplicate_rights_and_http` | R2A (Autor B: Frage an Lektion von A, Frage von A verwenden, Module von A umsortieren, Frage von A duplizieren → abgelehnt) |
| Rechte: Trainer/Autor eines anderen Kurses | NT NOTE-003 (Trainerin sieht nichts) | R2A (Trainer/Autor C-B: Detail, Bewertung, Datei 404, Warteschlange leer) | CT (Autor fremder Kurs 403/404) | R2A |
| Rechte: Site-übergreifend (Multisite) | R2A `test_multisite_isolation_and_network_erasure` | dto. (Abgabe-UID und Datei der Hauptsite auf Site 2 → 404) | CT `test_multisite_isolation` | (Beiträge sind je Site; WP-Kern) |
| Nonce fehlt/falsch (REST) | R2A `test_new_rest_write_routes_without_nonce` (alle 9 neuen Schreibrouten 401 ohne Nonce, falsche Nonce 403), NT NOTE-006/007 (Formulare) | dto. | dto. (`/duplicate`, `/course-templates/{key}`) | – |
| Nonce fehlt/falsch (admin-post/Formular) | NT NOTE-006/007 | – (REST mit Idempotenzschlüssel, AT `test_rest_routes`) | R2A `test_duplicate_admin_post_requires_its_nonce`; CT `test_template_rights_rest_and_screen` | BW (gefälschte Nonce), R2A (Nonce einer anderen Lektion) |
| Falsche Fähigkeit | NT NOTE-004 (ohne Grant) | AT GM-196 (ohne Grant 403) | CT (Abonnent, Autor ohne Importrecht) | BW (Abonnent) |
| Migration 1.0.0 → 1.1.0 | NT NOTE-010, NOTE-011 (MIG-016) | seit 1.0.0 (`UpgradeProbeTest`) | keine Schemaänderung | keine Schemaänderung |
| Downgrade-Kompatibilität (`COMPAT_MIN`, E-90) | R2A `test_schema_1_1_0_expand_only_and_downgrade_rules`: `COMPAT_MIN` = 1.0.0, nur Expand (kein Fremdschlüssel von/zu `ccap_note`), neueres Schema mit Marke über dem Code → `newer` (Wartung, 503 `schema_newer`), keine DDL, Daten bleiben; mit Marke ≤ Code `newer_compatible` und normaler Betrieb (R2A `test_MIG_019_b_…`, `test_MIG_019_c_…`, Unit `SchemaExpandOnlyTest`, nachgezogen 30.11.2026 für O-1); Wiederholung ab gespeichertem 1.0.0 mit vorhandener Tabelle behält Notizen; verwaiste Notizen R2A `test_orphaned_notes_are_removed_by_retention` | – | – | – |
| Deinstallation | NT NOTE-009; R2A `test_uninstall_removes_r2_data_and_files` | R2A (Tabellen und hochgeladene Dateien) | Kurs-Beiträge über `delete_own_posts` (bestehend) | Transient läuft ab (1 Tag) |
| Aufbewahrung | RT-46: NT NOTE-009, R2A Waisen | RT-45: AT `test_RT_45_retention` | – | – |
| Datenschutztext | NT NOTE-012; R2A `test_privacy_text_names_notes_and_assignments` | R2A dto. | – (keine neuen Personendaten) | – |

## 3. Aufbewahrung (R0-31) – Konsistenz

| RT | Daten | Regel | Umsetzung |
|---|---|---|---|
| RT-36 | Exportdateien der Selbstauskunft | Download-Frist | `DataExport::purge_files()`; jetzt auch bei Deinstallation |
| RT-45 | Aufgaben-Abgaben mit Dateien | 2 J. nach Kursende (E-289), wie RT-04 | `AssignmentService::expire_retention()` im Schritt `RT-45_assignments`; Datenschutztext nennt die Frist |
| RT-46 | Lernnotizen | bis Löschung durch Person/Eraser/Kontolöschung | kein Fristschritt; neu: `RT-46_orphan_notes` für Konten, die nicht mehr existieren |

## 4. Datenminimierung der Vorlagen und Duplikate

Duplikat (E-410) und Vorlagen (E-411) kopieren nur Inhalte: Allowlist der Meta (`CourseDuplicator::COURSE_META`, `ITEM_META`, Activity-Definition, `_ccap_copied_from_uid`), Autor = handelnde Person, keine Grants, kein Fortschritt, keine Staff-Zuweisung, keine Notizen, keine Abgaben (R2A prüft alle Personen-Tabellen aus `Schema::personal_data_tables()` vor/nach). Einzige personenbezogene Spur ist der Audit-Eintrag (Akteur pseudonymisiert, D12).

## 5. Ergebnisse

Siehe `R2-05-nachweis.md` §4 (gemeinsamer Lauf). `R2AcceptanceTest`: 10 Tests im Single-Site-Lauf, 11 im Multisite-Lauf (inkl. `ms-required`), alle grün; jeder der vier Korrekturen ist durch einen Test belegt, der ohne die Korrektur fehlschlägt.

## 6. Rest (nicht in R2-06)

| Nr. | Punkt | Ziel |
|---|---|---|
| O-1 | ~~E-90 „Betrieb normal“ bei neuerem Schema mit `code ≥ course_captain_schema_compat_min` ist nicht umgesetzt~~ **Erledigt 30.11.2026 (E-520, R0-37 §6.2 „Umsetzung“):** neueres Schema mit Code ≥ Marke → Zustand `newer_compatible`, Betrieb normal ohne DDL und ohne Options-/Schrittänderung, Info in Site Health/Betriebsübersicht/Admin; Code < Marke (oder Marke fehlt) → `newer`, Schreibzugriffe `503` (`details.reason = schema_newer`), Site Health `critical`, Admin-Fehler „Wartungsmodus“. `COMPAT_MIN` bleibt 1.0.0, weil 1.1.0 und 1.2.0 nur Expand sind (`SchemaExpandOnlyTest`). Tests R2A `test_MIG_019_b_newer_compatible_schema_runs_normally`, `test_MIG_019_c_incompatible_code_keeps_maintenance_and_reupgrade`. **Rest:** Der bereits veröffentlichte 1.0.0-Code hat den Modus nicht (Downgrade auf 1.0.0 bleibt im Wartungszustand bis zum erneuten Upgrade, Daten unverändert); Verify-`reopen` beim Re-Upgrade (MIG-019) und REC-025 mit Contract erst mit dem ersten Backfill auf neuen Spalten bzw. dem ersten Contract-Schritt | R1-40/R1-23 O-6 (Migration) |
| O-2 | Ordner-Schritt der Deinstallation (R0-16 §2.5 Nr. 7: `protected-<geheim>`, `packages-<geheim>`, Medien) außer den hier gelöschten personenbezogenen Dateien | R1-23 O-5 |
| O-3 | WP-Export enthält bei Aufgaben nur Dateimetadaten, nicht die Dateien selbst (Lernende laden sie über die geschützte Route) – Festlegung aus R1-46, ggf. juristisch bestätigen (AG-07) | Betreiber |
| O-4 | Kurzlebige Formular-Transients je Person (`ccap_lq_tokens_<id>` aus R2-04, ebenso ältere `ccap_editor_error_<id>` u. a.) stehen nicht im Uninstall-Manifest; sie laufen nach ≤ 1 Tag ab (bestehende Praxis) | bei Bedarf Manifest-Präfix |

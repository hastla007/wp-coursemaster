# R3-08 · Gradebook/Notenbuch und Tutorbewertung – Nachweis (Free-Kern-Anteil, Teilstand)

**Stand:** 01.12.2026 · **Branch:** `r11-c` (auf `origin/main` c3012be)
**TODO-Einträge:** Z. 663 „Gradebook/Notenbuch“, Z. 664 „Tutorbewertung“ (beide R0-24: R3-08, R0-11 §1 Pro); Sammelpunkt Z. 757 bleibt offen (RT-4).
**DoD (TODO R3-08):** Funktionsmatrix, Gradebook/Zertifikatsdesigner nach Freigabe; Lizenzablauf ohne Verlust historischer Nachweise.
**Freigabe:** E-396 (R3 startet). **Umfang:** nur der Free-Kern. Pro-Code liegt nach der Inhaberentscheidung vom 30.11.2026 (E-480) ausschließlich in `captain-pro/addons/course-captain-pro`.


> **Nachtrag 08.12.2026 (Merge mit main):** Der Andockpunkt `course_captain_admin_menu_built_v1` ist jetzt die Umsetzung von main (E-832: Priorität 100, feuert nur, wenn das Menü für die Person einen zugänglichen Eintrag hat; Test `AdminMenuSeamTest`, Merkmal `admin.menu_built.v1`). Die eigene Fassung in `EditorScreens` aus diesem Branch ist entfernt. `GradebookBoundaryTest` behält nur, was main's Test nicht prüft: `test_admin_menu_extension_position` (gewünschte Position, eigenes Menü unverändert) und `test_core_has_no_pro_grading_routes`. Ebenso gilt für SET-CC-08 (Nummernschema) main's Umsetzung (E-820…E-824).

## 1. Zuordnung (vor der Umsetzung geprüft)

| Funktion | Edition | Quelle |
|---|---|---|
| Gradebook (kursweite Notenübersicht über Quiz, Prüfungen, Aufgaben), manuelle Noten, CSV-Export, Nachbewertungs-UI | **Pro** (P3, Schlüssel `course.gradebook`, K-05) | R0-11 §1 BS-08 „Gradebook P3“, BS-06 „Nachbewertung: Oberfläche PK“, A-18 „Pro-Screens: Gradebook, Tutor-Bewertungen“; R0-39 K-05; E-288 („Gradebook, Bewertungsraster und Tutor-Workflows bleiben Pro“); E-74, E-99; R0-08 §2.5, §4 („Kursnote/Gradebook … Pro, keine zweite Ergebniswahrheit“); R0-05 Z. 373 |
| Bewertungsraster (Kriterien mit Punkten), Kommentare je Kriterium, Tutor-Warteschlange/-Workflows, Tutorbewertung von Prüfungsversuchen (`submitted`), R-47 | **Pro** (PK/P3, `course.advanced_assessment`, K-04) | R0-11 BS-06 „Rubrik-/Tutorbewertung PK“, BS-08; R0-39 K-04; Konzept Kap. 3.3/27.2 (`konzept.md:97`); R0-19 R-47 „Pro“; E-288, E-99 |
| Bewertung von Text-/Dateiaufgaben durch Trainer, Autor und Kursmanager des Kurses (Note/bestanden, Feedback, Rückgabe), Wiedereinreichung mit Fassungskette, Audit, Benachrichtigung der Lernenden, Bewertungshinweis `rubric_text` | **Free** (F1) | E-168, E-288; R0-08 §2.4/§2.5; R0-11 BS-03; umgesetzt mit R1-46 |
| Datenvertrag der Nachbewertung (`evaluation_no`, Revision mit Audit) | **Free-Kern** | E-74; R0-39 K-05 Spalte „Free-Basis“ |
| Andockpunkt für Pro-Screens im Admin-Menü | **Free-Kern** (R1, stabil) | R0-19 §4.2 `course_captain_admin_menu_built_v1`; R0-11 ER-5; R0-30 „Pro-Slot“; R0-39 FG-05 |
| Free-Guard | – | `tests/guards/free-guard.php` G-15 verbietet `course.gradebook`/`course.advanced_assessment` im Kern; ER-5/E-100: kein Pro-Schalter, kein gesperrtes Feld in Free |

Folge: Beide TODO-Einträge sind im Kern **nicht** als Funktion zu bauen. Die vom Auftrag skizzierte Gradebook-Ansicht mit CSV-Export und die Raster-/Kriterienbewertung wären Pro-Funktionen im Free-Plugin (Verstoß gegen E-288, R0-11 BS-06/BS-08, ER-5) und wurden deshalb hier nicht umgesetzt.

## 2. Was der Kern schon hatte (keine Doppelung)

| Bedarf aus Z. 663/664 | Vorhanden in | Test |
|---|---|---|
| Wiedereinreichungen mit Historie | `src/Assignment/AssignmentService.php` (Fassungskette `submission_no`; `returned` → Fassung n+1 mit kopiertem Inhalt) | `AssignmentTest::test_GM_195_state_machine` |
| Nachvollziehbarkeit | append-only `ccap_assignment_grade` (`evaluation_no`, Grund bei Neubewertung), `AuditLog` für Rückgabe, Bewertung, Neubewertung, fremden Dateiabruf (R1-46 A-12) | `AssignmentTest::test_GM_195_state_machine`, `::test_REV_047_frozen_settings`, `::test_REV_048_removed_task` |
| Benachrichtigungen | N-14…N-16 (`NotificationService`) | `AssignmentTest::test_NTF_035_036_037_notifications` |
| Bewertungsrecht E-288 | `PolicyService` M-10a | `AssignmentTest::test_GM_196_files_rights_and_privacy` |
| Bewertungsoberfläche Free | `src/Admin/GradingArea.php` (Bereich in „Quizzes & Prüfungen“, R0-30) | `docs/r1/R1-46-nachweis.md` |
| Nachbewertung von Prüfungen (Datenvertrag) | `ExamSessions::reevaluate()` (neue `evaluation_no`, Audit, `exam.reevaluated`) | `ExamTest::test_E74_regrade` |
| Warteschlange R-46 | `GET /grading/queue` (Typ `assignment`) | `AssignmentTest::test_rest_routes` |

## 3. Neu in diesem Branch

| Datei | Änderung |
|---|---|
| `src/Admin/EditorScreens.php` | Action `course_captain_admin_menu_built_v1( string $parent_slug )` (R0-19 §4.2, stabil, Phase R1 – bisher nicht umgesetzt). Feuert einmal je Menüaufbau auf `admin_menu` mit Priorität 100 (eigene Untermenüs liegen bei ≤ 21) mit `course-captain`. Der Kern hängt selbst nichts ein; das Pro-Add-on kann Gradebook und Tutor-Warteschlange (A-18) dort mit `add_submenu_page( …, $position )` einhängen |
| `tests/integration/GradebookBoundaryTest.php` | `test_admin_menu_built_docking_point` (einmal je Aufbau, nach allen eigenen Einträgen, Parent-Slug, Position wird beachtet, eigenes Menü unverändert, ohne Abnehmer nichts hinzugefügt); `test_core_has_no_pro_grading_routes` (keine Gradebook-, Raster- oder R-47-Route im Kern; `/grading/queue` bleibt) |
| `docs/api/hooks.v1.json`, `docs/API.md`, `docs/API-CHANGELOG.md` | neuer Hook im Snapshot, in der Hook-Tabelle mit Vertragsbeschreibung und im Changelog |

Keine neuen Tabellen, keine REST-Routen, keine Einstellungen, keine neuen Texte (POT unverändert).

## 4. Abweichungen und offene Fragen

| Nr. | Punkt | Umgang |
|---|---|---|
| A-1 | R0-19 §4.2 nennt Priorität 20 („nach eigenem Menü“); eigene Screens registrieren sich bis Priorität 21 | Priorität 100, damit die Zusage „nach eigenem Menü“ gilt |
| F-1 | R0-30 nennt den Menü-Slot `course_captain_admin_menu_items`, R0-19 §4.2 die Action `course_captain_admin_menu_built_v1` | umgesetzt nach R0-19 (API-Vertrag); R0-30 bei Gelegenheit angleichen (Inhaberin) |
| F-2 | R0-19 R-46: „mit Pro-Gradebook zusätzlich `{type: exam_answer, …}`“; R0-11 L-14 „Tutor-Feedback“ als Pro-Erweiterung der Lernendenansicht | dafür nennt die Spezifikation keinen konkreten Hook; vorgesehen sind die Slots von `course_captain_register_extensions` (`responseFields` u. a., R0-19 §4.2, R0-39 FG-05), die der Kern bisher nicht hat. Eigener Task nötig, nicht in diesem Branch gebaut |
| F-3 | Raster-Daten (Kriterien, Punkte, Kommentare je Kriterium) | Speicherort ist Sache von Pro (eigene Tabellen im Add-on). Die Kernbewertung bleibt Gesamtnote plus Feedback; ein Kern-Feld für Kriterienpunkte sieht R0-08 §2.4 nicht vor |

## 5. Pro-Anteil (captain-pro)

Gradebook je Kurs mit Gruppen-Scope (liest nur `ccap_attempt`/`ccap_exam_session`/`ccap_assignment_submission`/`ccap_assignment_grade`, keine zweite Ergebniswahrheit, R0-08 §4), manuelle Noten, CSV des letzten Stands mit Injektionsschutz, Nachbewertungs-UI und R-47, Bewertungsraster mit Kriterienpunkten und Kommentaren, Tutor-Warteschlange einschließlich `exam_answer`, Lizenzverhalten nach R0-11 §1.5/R0-39 §3.3 (Gradebook lesend, offene Bewertungen abschließbar, E-93), Tests LIC-0xx mit Ziel R3-08.

## 6. Gates

Siehe Commit-Bericht (phpcs, PHPStan, Unit, Integration, Multisite auf `ccap_test_c`, Free-Guard, Textdomain-Lint, `settings-doc.php --check`, `check-address.php`, ApiContractTest).

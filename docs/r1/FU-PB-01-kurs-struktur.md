# FU-PB-01 · Gruppe „Kurs/Struktur“ (R0-22 §1.4 „Kurs“ und „Modul, Lektion, Activity“)

**Stand:** 09.12.2026 · **Bezug:** TODO FU-PB-01 (aus PB-RV2-07), R0-22 §1.4, R1-26 A-3 · **Code:** `src/Publish/CourseValidator.php` (neue private Methoden, Aufruf aus `course()` und `structure()`) · **Tests:** `tests/integration/CourseValidatorFuPb01StructureTest.php`

| ID | Status | Ort/Test | Begründung |
|---|---|---|---|
| VAL-005 | verschoben | – | Es gibt kein Feld „Einschreibemodus“ und keinen Zugangs-Hinweistext. „Nur manuell“ müsste aus `enrollment.self_enrollment = false` und fehlenden Kauf-Zuordnungen abgeleitet werden. Ob die Kursbeschreibung als Hinweis zählt, ist offen. **Frage an die Inhaberin:** Reicht „Selbsteinschreibung aus, kein Kaufweg, Katalog öffentlich, Kursbeschreibung ohne Zugangshinweis“ als Bedingung, oder soll es ein eigenes Feld „So bekommst du Zugang“ geben? |
| VAL-007 | umgesetzt | `CourseValidator::trial_scope()`; `test_VAL_007_partial_access_covers_whole_module` | Hinweis je Modul, wenn das Teilumfang-Limit (`free_limited`, E-332; größter Wert aus Kurs- und Modulregel wie im Gate) ≥ Zahl der veröffentlichten Lektionen bzw. auslieferbaren Poolfragen ist. Varianten und Dateien sind Kursgrößen, keine Abschnitte, und werden nicht geprüft. |
| VAL-009 | verschoben | – | Braucht einen CAS-Wert im Veröffentlichungsweg (`expected_hash`, PUB-046, `ccap_validation_stale`). Den hat `AuthoringService::publish()` noch nicht. Der Validator allein kennt den Stand nicht, auf dem der Autor geprüft hat. Gehört zu R1-42 (Parallelität beim Veröffentlichen) und ist eine API-Erweiterung, keine Validatorregel. |
| VAL-010 | verschoben | – | Für die Reaktivierungsbegründung gibt es weder ein API-Feld noch eine Oberfläche. Ein Blocker ohne Eingabeweg würde archivierte Kurse dauerhaft sperren. **Frage an die Inhaberin:** Wo wird die Begründung erfasst (Veröffentlichen-Dialog, eigener Schritt „Reaktivieren“), und gilt E-372 (mindestens 10 Zeichen)? |
| VAL-011 | verschoben | – | Das Datenmodell hat keine Kurs-Lernziele (`objective_uid`). AU-T01 „kein Lernziele-Feld“ ist offen (`docs/r1/SET-CC-gate-klaerungen.md`). Die Regel folgt mit den Lernzielen. |
| VAL-012 | umgesetzt | `CourseValidator::mixed_languages()`; `test_VAL_012_mixed_languages_warn` | Warnung je Kurs mit der Liste der Sprachen. Geprüft werden die eigenen Sprachen (`_ccap_language`) von Modulen und veröffentlichten Lektionen sowie `ccap_question.language` der Poolfragen. Verglichen wird die Primärsprache (`de-AT` im `de-DE`-Kurs ergibt keinen Befund). Nicht gekennzeichnete Inhalte werden nicht erkannt (OP-22-4). Der Schalter „Mehrsprachiger Kurs“ (E-323) fehlt noch; bis dahin muss die Warnung bei jeder Veröffentlichung bestätigt werden. |
| VAL-019 | verschoben | – | Keine Regel: „VAL-019“ ist nur das Ende des Nummernblocks „Kurs (VAL-001 … VAL-019)“ in R0-22 §1.4. Im Katalog steht keine Zeile dazu. **Vorschlag:** In der FU-PB-01-Liste streichen. |
| VAL-022 | verschoben | – | Diese Bedingung kann nicht eintreten. Lektionen haben kein eigenes Pflicht-Flag; `CoursePublisher::build_structure()` setzt `required = true` fest (`src/Course/CoursePublisher.php:281`). Die Regel folgt, wenn es optionale Lektionen gibt. |
| VAL-028 | umgesetzt | `CourseValidator::file_present()`; `test_VAL_028_file_missing` | Blocker, wenn das Medium der Datei-Lektion unbekannt oder nicht `active` ist oder die Anhangsdatei im Speicher fehlt. Fehlt `media_uid` ganz, greift wie bisher VAL-025 (Pflichtfeld im Schema). |
| VAL-030 | umgesetzt | `CourseValidator::activity_rules()`; `test_VAL_030_completion_rule_does_not_fit` | Blocker bei einer Regel, die der Provider nicht kennt (z. B. `downloaded` bei `lesson`, `submitted`/`graded` außerhalb `assignment`), bei `passed` für ein unbewertetes Quiz und bei Parametern außerhalb des Bereichs (`ratio`/`position_ratio` ∉ (0, 1], `min_seconds` < 0). `define()` normalisiert neue Regeln schon. Die Regel fängt gespeicherte Altdaten und Importe ab. |
| VAL-031 | umgesetzt | `CourseValidator::activity_rules()`; `test_VAL_031_video_position_ratio_notice` | Hinweis bei Video mit Abschlussregel `position_ratio`. |
| VAL-032 | umgesetzt | `CourseValidator::activity_rules()`; `test_VAL_032_unscored_quiz_as_evidence` | Blocker bei Quiz mit `counts_as_evidence = true` ohne `scored = true`. |
| VAL-034 | umgesetzt | `CourseValidator::revision_rules()`; `test_VAL_034_type_change_after_publication` | Blocker, wenn der Typ einer Lektion vom Typ in der veröffentlichten Revision abweicht. Über die Oberfläche verhindert das schon `ActivityService::define()` (`ccap_activity_type_locked`, `src/Activity/ActivityService.php:71`). Die Regel deckt direkte Meta-Änderungen und Importe ab. |
| VAL-035 | umgesetzt | `CourseValidator::revision_rules()`; `test_VAL_035_removed_lesson_with_progress` | Warnung je Lektion eines Pflichtmoduls der veröffentlichten Revision, die im Kandidaten fehlt (gelöscht, nicht mehr veröffentlicht, Modul entfernt) und auf der Lernende Fortschritt haben (`ccap_activity_progress` des Kurses). Der Parameter `learners` nennt die Zahl. |
| VAL-036 | verschoben | – | `recompletion_required` (R0-23, E-105) wird nirgends gespeichert. Es gibt weder ein Feld an der Activity noch eine Wirkung beim Vorwärtsrollen. Die Regel folgt mit dem Feld. |
| VAL-037 | umgesetzt | `CourseValidator::assignment_rules()`; `test_VAL_037_assignment_without_instructions` (PUB-057) | Blocker bei leerer Aufgabenstellung (auch nur leere Tags) oder fehlendem `submission_type`. |
| VAL-038 | umgesetzt | `CourseValidator::assignment_rules()`; `test_VAL_038_assignment_grading_and_files` (PUB-058) | Ein Blocker je Problem: `max_points` keine Ganzzahl ≥ 1; `passing_points` > `max_points`; Abschluss `passed` ohne `passing_points`; Dateitypen außerhalb der Website-Allowlist (`learning.assignment_file_types`, dazu nie erlaubte Typen wie svg/html/js/php); keine erlaubte Dateiart übrig; `max_bytes` über dem Website-Limit (Einstellung bzw. PHP/WP-Upload-Limit). **Abweichung:** Ohne eigene Allowlist gilt die Website-Allowlist (`AssignmentFiles::rules()`, E-289). Ein Befund entsteht nur, wenn keine Dateiart übrig bleibt. Die wörtliche Lesart „Dateiabgabe ohne Allowlist“ würde jede Dateiaufgabe mit Standardregeln blockieren. Die Korrekturhilfe (quick_fix `graded`) fehlt wie bei allen Regeln (R1-26 A-4). |
| VAL-039 | umgesetzt | `CourseValidator::assignment_staff()`; `test_VAL_039_assignment_without_trainer` (PUB-059) | Hinweis je Kurs, wenn der Kandidat eine Aufgabe enthält und `ccap_course_staff` keinen Eintrag mit Rolle `trainer` hat. Veröffentlichen geht ohne Bestätigung. |

## Vorschläge für ENTSCHEIDUNGEN (nicht eingetragen)

- **VAL-038 Allowlist:** Eine Dateiaufgabe ohne eigene Allowlist erbt die Website-Allowlist. Blockiert wird nur eine leere wirksame Liste.
- **VAL-012 Vergleich:** VAL-012 vergleicht nur die Primärsprache. Regionalvarianten (`de-AT` im `de-DE`-Kurs) gelten nicht als gemischt.
- **VAL-019:** Die Nummer ist reserviert, eine Regel gibt es dazu nicht.

## Gates

| Gate | Ergebnis |
|---|---|
| phpcs | ohne Befund |
| PHPStan | ohne Fehler |
| Unit (`phpunit.xml.dist`) | 310 Tests, OK |
| free-guard, textdomain-lint, settings-doc `--check`, check-address | OK |
| Integration | 1066 Tests, 1 Fehler `GoldenMasterMediaTest::test_GM_118_package_path_and_counts` (fehlende Upload-Datei, reihenfolgeabhängig; einzeln wiederholt: 3/3 OK, ohne Bezug zum Validator); neue Datei 11/11 OK |
| Multisite | 1082 Tests, OK (3 übersprungen) |
| POT/PO (`pocheck`) | 0 fehlend, 0 leer (de_DE, de_DE_formal) |

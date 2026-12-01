# SET-CC – Slice „loesungsmedien“ (Nachweis)

Stand 01.12.2026, Branch `r10-d` (WIP `r8-d` auf main c3012be gemergt). Umsetzung der Inhaberentscheidung **E-376** (MED-005, R0-10 §6): Medienrolle `solution`, Auslieferung erst nach Freigabe der Rückmeldung. Haken setzt der Koordinator.

Tests: `tests/integration/SolutionMediaTest.php` (Gruppen `R1-14`, `MED-005`, 5 Tests).

## E-376 / MED-005 · Lösungsmedien

- **Rolle:** `MediaLibrary::ROLES` um `solution` erweitert; `attach()` nimmt die Rolle nur für `question_revision` an (sonst `400 ccap_invalid_param`). Gespeichert in `ccap_content_media.role` (keine Schemaänderung; der Unique-Schlüssel enthält die Rolle, dieselbe Datei kann also Bild **und** Lösung derselben Revision sein).
- **Dienst** `CourseCaptain\Question\SolutionMedia` (keine doppelte Logik, nutzt die vorhandenen Regeln):
  - `of_revisions()` – Lösungsmedien je Revision als `{uid, name, mime_type, url}`; nur aktive, geschützte Medien, ohne Medien, die der `RightsGate` zurückhält (R0-10 §2.2);
  - `released( user, revisions )` – Freigabe nach den bestehenden Regeln:
    - **Übung:** eigene Antwort (`ccap_attempt`) auf die Revision **und** `AnswerService::show_correct_answers()` (`learning.feedback.visibility ≠ never` und `show_correct_answers`, R0-08 §4.5, SET-064) – dieselbe Bedingung wie für `correct_ids`;
    - **Prüfung:** ein ausgewerteter eigener Versuch mit der Revision, dessen Ergebnis `ExamSessions::learner_result()` → `ExamFeedback` mit `solutions_visible = true` liefert (`feedback_visibility`, `show_correct_answers`, `show_correct_answers_when` aus dem Snapshot; E-20/E-147/E-229);
    - **nie während eines eigenen laufenden Prüfungsversuchs**, der die Frage enthält (auch wenn sie vorher geübt wurde; GM-028);
  - `assert_released()` – Sperre der Dateiauslieferung, `sync()` / `attachments()` – Editor.
- **Auslieferung** (`ProtectedFiles::prepare()`): nach Kursrecht (M-20/E-27) und Rechtesperre (`RightsGate`, weiter 404 für zurückgehaltene Fremdmedien) prüft `SolutionMedia::assert_released()`. Vor der Freigabe `403 ccap_content_locked` (vorhandener Fehler, `data.reason = solution_not_released`), ohne Pfad. Ohne Kurszugang greift wie bisher zuerst die Kursregel. Kursbearbeitende (`RightsGate::exempt`, bzw. `ccap_edit_courses` bei Fragen ohne Kurs) sind ausgenommen.
- **Payload:** Der Fragen-Payload (`QuestionPresenter`, `QuestionTypes::deliver`) und die laufende Prüfungsansicht (`ExamSessions::view()`) enthalten nie Lösungsmedien (unverändert, per Test gesichert). Nach der Freigabe:
  - Übungsantwort (`AnswerService::answer()`): optional `solution_media`, nur zusammen mit der Freigabe der richtigen Antworten;
  - Prüfungsergebnis (`ExamFeedback::filter()`, neuer optionaler Parameter): je Frage `solution_media` nur bei `solutions_visible`; bei `feedback_visibility = never` bleibt es bei `{released: false}`.
- **Lernoberflächen:** Quiz (`QuizView`), Trainer (`TrainerView`) und Prüfungsergebnis (`ExamRoom`) zeigen freigegebene Lösungsmedien als Linkliste „Solution material“ (`SolutionMedia::html()`).
- **Editor** (`QuestionsScreen`): Fieldset „Solution media (optional)“ mit beschrifteter Mehrfachauswahl (`solution_media[]`, Marker `solution_field`, Hilfetext per `aria-describedby`) aus der Mediathek (erlaubte MIME-Typen, `MediaLibrary::allowed_mime_types()`). Beim Speichern: jede Datei wird Kursmedium mit `access = protected` und in den geschützten Ordner verschoben (`ProtectedStorage::protect_attachment`); Bilder übernehmen den Alt-Text der Mediathek, falls keiner gesetzt ist (VAL-140). Eine neue Revision ohne das Feld übernimmt die Lösungsmedien der vorherigen; ändert sich an einer veröffentlichten Revision nur die Auswahl, entsteht eine neue Entwurfsrevision (veröffentlichte Revisionen bleiben unverändert). DOM-Prüfung mit `A11yDom::fragment_problems()`.
- **Vorschau:** Kursvorschau (`PreviewScreen`) und Fragenvorschau im Editor zeigen unter der Frage einen Hinweis „Solution media: learners get them only after the feedback for this question is released.“ mit Links (`PreviewScreen::solution_notice()`).
- **Abfragebudget (R0-14 OP-04/OP-07):** autoloaded Option `course_captain_solution_media` (`'1'`, gesetzt beim ersten Schreiben einer Lösungsverknüpfung im Editor oder Import, im `UninstallManifest`). Solange sie fehlt, kosten Übungsantwort, Prüfungsabgabe und Dateiauslieferung keine zusätzliche `ccap_*`-Abfrage; sonst eine Abfrage je Antwort/Ergebnis. `PerformanceTest` bleibt in den Obergrenzen.
- **Datenschutz:** keine neuen personenbezogenen Daten; die Freigabe liest nur vorhandene Versuche/Prüfungsversuche. Keine neue Tabelle.

## Paketformat (Import/Export)

Main hatte beim Merge schon den Kurs-Export mit Medien (E-382/IMP-030, Schema 1.1). Dessen Bausteine werden genutzt, nicht dupliziert:

- **Export:** `PackageExporter::collect()` schreibt `media[] {media, role, sort}` an Fragen; `PackageExporter::package_role()` gibt für `solution` (keine 1.0-Rolle) die gespeicherte Rolle aus, `PackageExporter::schema_minor()` hebt das Paket dann auf `1.1.0` (sonst bleibt `1.0.0`). Ältere Websites lehnen solche Pakete mit `V5_minor` ab, statt die Lösung als offenen Anhang zu zeigen. Zurückgehaltene Medien schließt der Export wie bisher über den `RightsGate` aus.
- **Import:** `ImportMedia::role()` übernimmt gespeicherte Rollen aus `MediaLibrary::ROLES` unverändert; `solution` steht jetzt in `MediaLibrary::ROLES`. `PackageValidator::SCHEMA_MINOR = 1` (von main) deckt die Rolle ab.
- Die WIP-eigenen Hilfen `ImportMedia::package_role()`, `ImportMedia::uses_solution()` und `ImportMedia::PACKAGE_ROLES` sind beim Merge entfallen (doppelt zu main).
- **Prüfregel** `solution_media` (Code IMP-V6.01, Meldung und Vorschlag in `ImportReport`): Objektfehler, wenn eine Lektion oder Karteikarte die Rolle nutzt oder eine Frage ein im Paket öffentliches Medium (`access = public`) als Lösung verknüpft. Zusätzlich verknüpft `ImportMedia::link()` eine Lösung nie an andere Objekte oder an nicht geschützte Medien.
- **Rechte:** importierte Lösungsmedien unterliegen dem `RightsGate` (zurückgehaltene erscheinen weder im Ergebnis noch über den Endpunkt).

## Tests (`SolutionMediaTest`)

| Test | prüft |
|---|---|
| `test_MED_005_practice_before_and_after_answer` | vor der Antwort 403; Payload ohne UID/„solution“; nach falscher Antwort `solution_media` (Name, URL) und 200; andere Frage gibt nichts frei; `show_correct_answers = false` → kein `solution_media`, 403 (auch für vorher Freigegebene); ohne Grant 403; Admin 200; Kursvorschau mit Hinweis und Link |
| `test_MED_005_exam_visibility_settings` | je Einstellung (Standard nicht bestanden/bestanden/letzter Versuch, `after_submit`, `show_correct_answers = false`, `never`): laufende Ansicht ohne UID, vor Abgabe 403, nach Abgabe 200 + `solution_media` nur an der betroffenen Frage bzw. 403 und kein Feld; `view()` zeigt dasselbe Ergebnis; geübt + laufender Versuch → 403, nach Abbruch 200 |
| `test_role_rules` | Rolle in `ROLES`, nicht an Lektionen; Datei im geschützten Ordner; Medium zusätzlich als Modul-Download → Modulregel gilt |
| `test_question_editor_solution_field` | Anlegen mit Lösung, Übernahme in neue Revision, nur Auswahl geändert → neue Entwurfsrevision, leere Auswahl entfernt; Feld beschriftet, A11y-DOM ohne Befund |
| `test_import_round_trip_and_validator` | Rollenabbildung `ImportMedia::role()`/`PackageExporter::package_role()`; Paket `1.1.0`; Import → `role = solution`, auslieferbar; Reimport alles `unchanged`; echter Kurs-Export (`collect()` → `write()`): Rolle `solution`, Medium `protected`, `1.1.0`, Import unter anderem Quellsystem → wieder `role = solution`; Lektion bzw. öffentliches Medium → `solution_media`; Paket ohne Rolle bleibt `1.0.0` |

## Offen / Fragen

- **Typwechsel** (`QuestionsScreen::change_type()`, von main): die neue Revision übernimmt wie bei Fragebildern keine Medien, also auch keine Lösungsmedien. Duplizieren und Wiederherstellen (`QuestionRepository::copy_media()`) übernehmen alle Rollen. Soll der Typwechsel Medien mitnehmen?
- **Export importierter Inhalte:** Ein importierter Kurs gilt als fremd und wird nur mit „fremde Inhalte einschließen“ exportiert (Verhalten von main); der Test nutzt diese Option.
- **Gemischte Nutzung:** Ist dieselbe Datei zusätzlich anders verknüpft (z. B. Fragebild oder Lektionsdatei), gilt für die Datei die Regel dieser Verknüpfung; die Sperre greift nur für reine Lösungsmedien. Im Ergebnis-Payload erscheint sie trotzdem erst nach der Freigabe.
- **Übungsfreigabe** liest wie `correct_ids` die websiteweite Einstellung `learning.feedback`; eine Kursebene dafür gibt es im Code bisher nicht.
- Kein REST-Endpunkt zum Setzen von Lösungsmedien (nur Editor/Import), keine neuen Hooks.

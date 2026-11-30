# R2-04 · Verbesserter Builder-Workflow – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r204` (Basis d1a9773) · **Test-DB:** `ccap_test_r204`
**DoD (TODO R2-04):** Direkte Fragenanlage, Preview, Duplikation, Revisionen, Keyboard-UX.
**Gate:** D-2 (`docs/r0/R0-12-tests-gates-backlog.md` §3.4: eigener Katalog positiv/negativ/Rechte/Export/Eraser/Migration, UX-Nachtest nach E-170); Usability zuerst durch KI-Agenten (E-393: Heuristik, axe/WCAG 2.2 AA, Tastatur-Durchgänge); R2 freigegeben (E-396).
**Abgrenzung:** Kurs duplizieren gehört zu R2-03 (paralleler Auftrag) und ist hier **nicht** gebaut. Notizen R2-01 ebenfalls nicht.
**Quellen:** TODO Z. 656 (R1-Paritätsteil), `docs/r1/R1-05-nachweis.md` (Duplizieren Modul/Lektion), `docs/r1/R1-05-ui-nachtrag-h10.md` (Fragenbank, Vorschau), `docs/r1/SET-CC-autor-ui-2.md` (Schlagwörter, Sammelbearbeitung), R1-06 (Revisionsmodell Fragen), R1-19 (A11y), R0-11 Flow 1, R0-15 (A11Y), R0-30 (M-1…M-7, T-5). Clean Room (E-01/E-327): nur `docs/r0`, `docs/r1`, Konzept, TODO und vorhandener Code.

## 1. Lückenanalyse (Stand vor R2-04)

Geprüft: Kurs-Editor (`EditorScreens`: Module, Revision veröffentlichen), Lektions-Editor (Aktivität), Modul-Editor, Fragenbank (`QuestionsScreen`), Prüfungs-Editor (`ExamsScreen`), Vorschau (`PreviewScreen`), Zeilenaktionen, `assets/js/*`, `blocks/*`, E2E unter `tools/qa/e2e`.

| DoD-Punkt | Stand R1 | Lücke | Ergebnis R2-04 |
|---|---|---|---|
| Direkte Fragenanlage | Fragenbank mit Zwei-Schritt-Editor für alle 9 Typen; Modul vorwählbar. **Feste Fragen einer Quiz-/Karteikarten-Lektion (`ccap_activity_question`) waren nur per Import setzbar** – kein Editor, kein Dienst (`live-setup.php quiz` schrieb direkt in die Tabelle) | L-1 keine Fragen aus dem Lektions-Editor; L-2 aus dem Prüfungs-Editor kein Weg „Frage für dieses Modul anlegen“; L-3 nach dem Anlegen kein Rückweg zum Editor | **erledigt**: Panel „Fragen dieser Lektion“ (Schnellanlage im Editor ohne Seitenwechsel, vorhandene Frage hinzufügen, Reihenfolge, entfernen); „Andere Fragetypen …: vollständigen Frageneditor öffnen“ verknüpft die neue Frage mit der Lektion; „Frage hinzufügen“ je Modul im Prüfungs-Editor und „Frage zu diesem Modul hinzufügen“ im Modul-Editor; Rückweg „Zurück zum Editor, aus dem du gekommen bist“ |
| Preview | „Vorschau als Lernende“ für Kurse (Zeilenaktion, Meta-Box, Veröffentlichen-Box); Lernenden-Vorschau je Frage | L-4 kein Vorschau-Link aus Lektions-, Modul- und Prüfungs-Editor; L-5 Vorschau zeigte die festen Fragen einer Quiz-Lektion nicht; keine Sprungmarke je Lektion | **erledigt**: Seitenpanel „Vorschau und Werkzeuge“ (Lektion, Modul) mit Link je Kurs, der das Objekt enthält, Sprung zur Lektion/zum Modul; Prüfungs-Editor → Vorschau `#ccap-pv-exams`; Vorschau listet feste Lektionsfragen als deaktivierte Formulare ohne Lösungsdaten (Rechte-Sperren als Hinweis), Pool-Quiz nennt die Ziehung |
| Duplikation | Modul/Lektion als Entwurf (Zeilenaktion); Prüfung „Neue Version“ | L-6 Frage nicht duplizierbar; L-7 Duplikat einer Quiz-Lektion verlor ihre festen Fragen; L-8 Duplizieren nur aus der Liste, nicht aus dem Editor | **erledigt**: „Frage duplizieren“ (Entwurf, gleicher Inhalt inkl. Schlagwörter, Rechte- und Gültigkeitsspalten, Bild-Verknüpfung; in dieselben Modulpools, soweit bearbeitbar); Lektions-Duplikat übernimmt die festen Fragen (Verknüpfung, gleiche Reihenfolge); „Diese Lektion/dieses Modul duplizieren“ im Editor |
| Revisionen | Fragen: Versionsliste (nur Anzeige); Kurs: Nummer der veröffentlichten Revision; Lektion/Modul/Kurs: WordPress-Revisionen (Kern) ohne Hinweis | L-9 Fragenversionen weder vergleich- noch wiederherstellbar; L-10 Kurs: keine Revisionsliste, nicht sichtbar, was der Entwurf gegenüber der veröffentlichten Revision ändert; L-11 kein Weg zu den WP-Textversionen aus dem Panel | **erledigt**: Fragen „Version n mit der neuesten Version vergleichen“ (Tabelle je Teil: Typ, Text, Antworten, weitere Einstellungen, Rückmeldungen, Schlagwörter; „gleich“/„geändert“ in Worten, Zählung `role=status`) und „Version n als Entwurf wiederherstellen“ (offener Entwurf nur mit Bestätigung, Veröffentlichtes nie geändert); Kurs: „Veröffentlichte Revisionen“ (Nr., Datum, Art, Hinweis) und „Unveröffentlichte Änderungen seit der veröffentlichten Revision“ (Module/Lektionen hinzugefügt, entfernt, verschoben/geändert); Link „Frühere Textversionen vergleichen oder wiederherstellen“ |
| Keyboard-UX | Reihenfolge der Module über Zahlenfelder (ohne JS), Formulare ohne JS; kein Drag-and-drop (gut für 2.5.7); Lektionsreihenfolge nur einzeln je Lektion (Seitenattribut „Reihenfolge“) | L-12 Umsortieren nur durch Umrechnen von Zahlen; keine Ansage; L-13 Lektionen eines Moduls nicht gemeinsam sortierbar; L-14 axe `target-size` (WCAG 2.5.8) bei zwei untereinanderstehenden Kontrollkästchen im Frageneditor | **erledigt**: „Nach oben“/„Nach unten“ je Zeile (Modul im Kurs, Lektion im Modul, Frage in der Lektion), Fokus bleibt auf der Schaltfläche, Ansage in `role=status`/`aria-live=polite` („„X“ steht jetzt an Position 2 von 4 …“, Randfall „bereits an erster Stelle“), Zahlenfelder bleiben die No-JS-Variante; Panel „Lektionen dieses Moduls“; Kontrollkästchen je Absatz. **Keine eigenen Tastenkürzel** (Lesart LA-1) |

Bereits in R1 vorhanden und unverändert genutzt: Entwurfssicherung UX-012 (`localStorage`), Fehlerzusammenfassung mit Sprungmarken (T-5), Stale-Form-Schutz der Meta-Boxen (UI-F6), Revisionsmodell der Fragen (R1-06).

## 2. Umsetzung

| Datei | Inhalt |
|---|---|
| `src/Admin/LessonQuestions.php` (neu) | Panel „Fragen dieser Lektion“ (Meta-Box Lektion) und Dienst: `rows()`, `attach()` (M-06 Lektion **und** M-07 Frage, archivierte Fragen nicht), `update()` (Reihenfolge, entfernen – die Frage bleibt in der Bank), `quick_create()` (Einfach-/Mehrfachauswahl mit „*“ für richtige Antworten, Wahr/Falsch, Freitext mit Musterantwort, Karteikarte; veröffentlicht sofort, wenn vollständig und gewünscht; sonst Entwurf + Hinweis mit den Meldungen des Frageneditors; optional zusätzlich in den Modulpool), `save()`; Einmal-Token gegen doppeltes Anlegen beim erneuten Speichern ohne Neuladen; Listenversion gegen veraltete Formulare; Audit `lesson_questions_changed`, `question_saved`, `question_published`, `question_pool_changed`; Cache `bump_content` + `StructureCache::invalidate` |
| `src/Admin/ModuleLessons.php` (neu) | Panel „Lektionen dieses Moduls“: Lektionen mit Aktivitätsart, Status, Position (Zahl + Schaltflächen), Links „Lektion zu diesem Modul hinzufügen“ (Modul vorgewählt), „Fragen dieses Moduls“, „Frage zu diesem Modul hinzufügen“; Speichern setzt `menu_order` (nur geänderte, nur mit `edit_post` je Lektion, M-06 am Modul), Audit `module_lessons_reordered` |
| `src/Admin/BuilderUi.php` (neu) | Schaltflächen „Nach oben/Nach unten“ (sichtbarer Text zuerst im zugänglichen Namen, WCAG 2.5.3), Live-Region, Listenversion, Vorschau- und Duplizier-Links, Skript-Einbindung mit übersetzten Ansagen |
| `assets/js/builder-reorder.js` (neu) | Progressive Verbesserung ohne Build (ES5, Event-Delegation, funktioniert nach dem Neuaufbau der Panels): Zeile verschieben, Zahlenfelder neu nummerieren (Schritt je Liste), Fokus halten, Ansage |
| `src/Admin/CourseHistory.php` (neu) | Revisionsliste und Entwurfs-Diff (Vergleich `build_structure()` gegen die eingefrorene Struktur der veröffentlichten Revision; Lektion „geändert“ = Inhalts-Hash, Aktivitätsart/-einstellungen oder Position) |
| `src/Admin/EditorScreens.php` | Meta-Boxen registriert; Kursmodule mit Schaltflächen; Seitenpanel „Vorschau und Werkzeuge“ (Vorschau je Kurs mit Sprungmarke, duplizieren, weitere Lektion, WP-Textversionen); `save_module`; Meldungen der Panels als Editor-Hinweis; neue Lektion übernimmt `?ccap_module=`; `fresh_boxes()` liefert die neuen Panels nach Hintergrund-Speichern (UI-F6) |
| `src/Admin/QuestionsScreen.php` | Ops `duplicate`, `restore`; Vergleichsansicht `&compare=`; Versionstabelle mit Aktionen; neue Frage mit `lesson` (Rechte vor dem Anlegen geprüft) und Rückweg `return` (nur lokale Admin-URLs, `wp_validate_redirect`); `new_url()`; Kontrollkästchen des Bildbereichs je Absatz (axe `target-size`) |
| `src/Question/QuestionRepository.php` | `revision_data()`, `restore()` (offener, nicht referenzierter Entwurf wird überschrieben, sonst neue Entwurfsrevision; veröffentlichte/referenzierte Revisionen unverändert), `duplicate()`, Medienverknüpfungen mitnehmen |
| `src/Admin/AuthoringService.php` | Lektions-Duplikat übernimmt `ccap_activity_question` |
| `src/Admin/PreviewScreen.php` | Lektions-Anker `ccap-pv-lesson-<id>`, feste Lektionsfragen, Pool-Hinweis |
| `src/Admin/ExamsScreen.php` | „Frage hinzufügen“ je Modul (mit Rückweg), Vorschau-Link, `rule_url()` |
| `src/Ops/AuditView.php` | Beschriftungen der vier neuen Audit-Aktionen (GM-139) |
| `tools/qa/e2e/builder-a11y.{sh,js}` (neu), `tools/qa/e2e/live-setup.php` (`builder`) | Tastatur-Durchgang + axe (Abschnitt 4) |
| `tools/qa/e2e/lib-site.sh` | WP-CLI mit `wp-cli-autoload-isolation.php` (B-07): in einem Worktree mit verlinktem `vendor/` aktivierte WP-CLI sonst den Code einer anderen Arbeitskopie (fehlende Tabelle `ccap_audit_identity` auf der Testseite) |
| `languages/*` | POT neu erzeugt, 85 neue Texte in `de_DE` (du) und `de_DE_formal` (Sie), `.mo` neu |

Keine Schemaänderung, keine neue REST-Route, keine neuen Hooks/Filter (API-Snapshots unverändert); alle Schreibwege über `admin-post`/Meta-Box-Speichern mit Nonce je Panel und Objekt.

## 3. Testkatalog D-2 (`tests/integration/BuilderWorkflowTest.php`, `@group R2-04`)

| Test | Positiv | Negativ / Rechte |
|---|---|---|
| `test_lesson_questions_panel_creates_and_links_questions` | Schnellanlage Einfachauswahl → veröffentlicht, sofort an Lernende auslieferbar (`inline_questions`), Antwortschlüssel A…C, „*“ = richtig; Karteikarte, Freitext; unvollständiges Wahr/Falsch → Entwurf + Meldung, optional im Modulpool; vorhandene Frage hinzufügen (Auswahl zeigt sie); Audit | erneut gesendetes Formular legt nichts doppelt an (Token); unbekannter Typ → nichts angelegt, Meldung; gefälschter Nonce ignoriert; Abonnent: Anlegen/Verknüpfen → 404 ohne Existenzhinweis, nichts angelegt; Modul statt Lektion → 404; archivierte Frage nicht verknüpfbar; alle Felder beschriftet |
| `test_lesson_questions_reorder_and_remove` | Reihenfolge über Zahlenfelder, Entfernen (Frage bleibt in der Bank); Schaltflächen mit zugänglichem Namen, Live-Region | veraltetes Formular → nichts geändert, Meldung; negative Position → nichts geändert; Abonnent → 404 |
| `test_module_lessons_panel_and_tools` | Lektionsreihenfolge gespeichert, Audit; „Lektion hinzufügen“ wählt das Modul vor; Werkzeuge: Vorschau mit `#ccap-pv-lesson-…`/`#ccap-pv-module-…`, duplizieren, weitere Lektion; Lektions-Duplikat behält feste Fragen | veraltetes Formular; „x“ als Position; gefälschter Nonce; Abonnent („darf nicht ändern“); Modul ohne Kurs → Hinweis statt Link; ohne Bearbeitungsrecht keine Vorschau-Links |
| `test_course_structure_keyboard_and_history` | Kursmodule mit Schaltflächen und Live-Region; Revisionsliste mit Hinweis; Diff „1 lesson added“, „1 lesson changed“, „2 modules moved“; nach dem Veröffentlichen „keine unveröffentlichten Änderungen“ | Kurs ohne veröffentlichte Revision → kein Panelteil |
| `test_question_duplicate_compare_restore` | Duplikat als Entwurf mit gleichem Inhalt im selben Modul, Audit, Hinweistext; Vergleich nennt geänderte Teile; Wiederherstellen überschreibt den offenen Entwurf (nach Bestätigung), veröffentlichte Version bleibt aktuell; nach Veröffentlichen entsteht Version 3; neueste Version → „unverändert“ | Abonnent → `ccap_forbidden`; falscher Nonce; Version einer anderen Frage → `ccap_not_found` (auch im Vergleich „gibt es nicht“); Wiederherstellen ohne Bestätigung → `ccap_confirmation_required` |
| `test_full_editor_from_lesson_and_exam` | Schritt 1/Editor tragen Lektion und Rückweg; Zahl-Frage aus dem vollen Editor → veröffentlicht und in der Lektion; Prüfungs-Editor: „Frage hinzufügen“ je Modul mit Rückweg, Vorschau-Link | externe URL und `javascript:` als Rückweg verworfen; Abonnent; Autor ohne Recht auf die Lektion → 404, nichts angelegt |
| `test_preview_shows_lesson_questions` | Anker je Lektion, feste Fragen als deaktivierte Formulare, Pool-Quiz nennt die Ziehung | keine Lösungsdaten im HTML |
| `test_fresh_boxes_cover_builder_panels` | neue Panels werden nach Hintergrund-Speichern neu aufgebaut | ohne Recht leer |

**Export/Eraser:** Der Builder legt keine personenbezogenen Daten an außer Audit-Einträgen (Pseudonymisierung D12/RT-23 unverändert, Beschriftung GM-139 geprüft durch `PrivacyOpsTest::test_GM_138_139_audit_view`). Fragen und Verknüpfungen sind Inhalte (`ccap_activity_question` = `content` in `PrivacyService`). **Kurs-Export:** siehe Rest R-1. **Migration:** keine Schemaänderung; nutzt die bestehende Tabelle `ccap_activity_question` (Import schreibt sie seit R1 genauso). Multisite: keine standortübergreifenden Daten.

## 4. UX-Nachtest (E-170) durch KI-Agenten (E-393)

`tools/qa/e2e/builder-a11y.sh ccap_test_r204` – frische WordPress-Seite, Fixture `cc-fixture-neutral-v1`, Kursverwaltung `cc_e2e_author`, Chromium, Desktop; **nur Tastatur** (Tab, Enter, Leertaste, Tippen, Enter auf „Speichern“), kein Zeiger, kein Ziehen:

1. Kurs-Editor: Tab vom Positionsfeld zu „Nach oben“ → Enter → Ansage „bereits an erster Stelle“; Tab → „Nach unten“ → Enter → Zeilen getauscht, Fokus bleibt, Ansage „… moved to position 2 of 3“; Speichern; nach Neuladen bleibt die Reihenfolge.
2. Lektions-Editor: zwei Fragen durch Tippen angelegt (Text → Tab → Antworten mit „*“), Speichern; Panel neu aufgebaut, Fragen „veröffentlicht“; zweite Frage per Tastatur nach oben, Ansage, gespeichert.
3. Modul-Editor: Lektion per Tastatur verschoben, Ansage mit Titel und Position.
4. Fragenbank: Text ergänzt, „Speichern und veröffentlichen“ per Enter, „Version 1 mit der neuesten Version vergleichen“ per Enter, „1 part changed“; „Frage duplizieren“ per Leertaste → Editor der Kopie.
5. Vorschau aus dem Werkzeug-Panel per Enter → Sprung `#ccap-pv-lesson-…`, „2 questions in this lesson“.

Je Panel/Seite: DOM-Prüfungen (Überschriften, Namen, IDs), Feldprüfungen (Label, `aria-describedby`, kein positiver `tabindex`), Fokusdurchlauf (sichtbarer Fokus, DOM-Reihenfolge; Panels 7–30 Stopps, Seiten 11–28) und **axe-core 4.10.2** (Tags wcag2a/aa, wcag21a/aa, wcag22aa; lokal per `AXE_PATH`, nicht im Repo). Ergebnis **OK, 0 Befunde**; dabei gefunden und behoben: `target-size` (WCAG 2.5.8) bei zwei Kontrollkästchen im Schnellformular und – vorbestehend – im Bildbereich des Frageneditors.

Heuristik-Review (KI): Wege verkürzt – Frage für eine Lektion: vorher Fragenbank (2 Seiten) + Import/DB, jetzt 1 Speichern im Lektions-Editor; Modulreihenfolge ohne Zahlen-Umrechnen; Lektionsreihenfolge aus einem Panel statt je Lektion; Rückweg nach dem vollen Frageneditor; Vergleichen statt Erinnern. Rückmeldungen in Worten (keine Symbole), Fehler bleiben Editor-Hinweise (F1.4).

## 5. Kommandos und Ergebnisse (30.11.2026)

| Kommando | Ergebnis |
|---|---|
| `WP_TESTS_DB_NAME=ccap_test_r204 php8.5 vendor/bin/phpunit -c phpunit-integration.xml.dist --filter BuilderWorkflowTest` | 8 Tests, 162 Zusicherungen, OK |
| `WP_TESTS_DB_NAME=ccap_test_r204 php8.5 vendor/bin/phpunit -c phpunit-integration.xml.dist` | 745 Tests, 35 188 Zusicherungen, 62 übersprungen (pcntl/Multisite), OK – davon angepasst: `AuthoringTest::test_publish_box_does_not_republish_and_panels_refresh` erwartet die zwei neuen Panels in `fresh_boxes()` |
| `php8.5 vendor/bin/phpunit -c phpunit.xml.dist` | 175 Tests, 3313 Zusicherungen, 2 übersprungen, OK |
| `php8.5 vendor/bin/phpcs -q` | 0 Fehler; 1 vorbestehende Warnung `src/Settings/Settings.php:437` (nicht Teil dieser Änderung) |
| `php8.5 vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | 0 Fehler |
| `php8.5 tests/guards/free-guard.php` / `textdomain-lint.php` | 271 Dateien 0 Befunde / 259 Dateien 0 Probleme |
| `php8.5 tools/qa/gm-coverage.php` | 210 IDs, 207 getestet, 3 Ausnahmen, 0 fehlend |
| `AXE_PATH=…/axe.min.js tools/qa/e2e/builder-a11y.sh ccap_test_r204` | 6 Schritte OK, 0 Befunde (Abschnitt 4) |

## 6. Lesarten (keine Inhaberentscheidung nötig)

- **LA-1 Tastenkürzel:** keine eigenen Kürzel. Der Block-Editor und Screenreader belegen viele Kombinationen; Schaltflächen + Zahlenfelder erfüllen 2.1.1/2.5.7 ohne Konflikt (WCAG 2.1.4 entfällt damit).
- **LA-2 Lektions-Duplikat:** verknüpft dieselben Fragen (keine Kopien), wie der Modulpool beim Modul-Duplikat; eigene Varianten über „Frage duplizieren“.
- **LA-3 Wiederherstellen:** erzeugt immer einen Entwurf; ein offener Entwurf wird nur nach Bestätigung überschrieben; veröffentlichte und von Versuchen referenzierte Revisionen bleiben unverändert (R1-06).
- **LA-4 Kursrevisionen:** veröffentlichte Revisionen sind unveränderliche Schnappschüsse für Lernende; sie werden nicht als Ganzes „zurückgespielt“. Texte von Kurs/Modul/Lektion stellt die WordPress-Revision wieder her (verlinkt), die Struktur ist im Entwurf direkt änderbar, der Diff zeigt die Abweichung.
- **LA-5 Lebende Lektionsfragen:** feste Fragen einer Lektion wirken wie bisher (Import) sofort und sind nicht Teil der eingefrorenen Kursrevision; das Panel sagt bei Entwürfen „Lernende sehen sie noch nicht“.
- **LA-6 Schnellanlage:** fünf Typen; die übrigen vier (Zahl, Zuordnung, Reihenfolge, Lückentext), Bild und Rückmeldungen über den vollen Editor mit Rückweg.

## 7. Rest / nicht in R2-04

- **R-1 Kurs-Export ohne feste Lektionsfragen (vorbestehend seit R1):** `PackageExporter::collect()` schreibt nur Modulpool-Fragen und kein `quiz[]` je Lektion, obwohl der Import `quiz[]` liest. Mit dem neuen Panel betrifft das mehr Kurse. Gehört zu Export/Import (R2-03 Vorlagen/Duplikation bzw. R2-06) – nicht hier geändert, um Konflikte mit dem parallelen R2-03 zu vermeiden. **Nachgezogen:** der Export schreibt `quiz[] {question, sort}` und nimmt die verknüpften Fragen/Karten ins Paket auf (`LessonQuizExportTest`, API-Changelog).
- **R-2 Menschen-Runde und Screenreader-Prüfung** (NVDA/VoiceOver) nach E-393/E-394 – offen, wartet auf die Inhaberin (R1-29).
- **R-3 Messung der Autorenproduktivität** (Referenzflows, Fehlerquoten) – Aufgabe R2-07.
- **R-4 Firefox/WebKit-Lauf** von `builder-a11y.sh` nicht ausgeführt (nur Chromium vorinstalliert; `CCAP_E2E_BROWSER` wird unterstützt).
- Kurs duplizieren: R2-03.

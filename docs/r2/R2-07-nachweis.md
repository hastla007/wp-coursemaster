# R2-07 · Kursänderungs- und Autorenproduktivität messen – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r129` (Basis `788c1f5`, enthält R2-01, R2-03, R2-04) · **Test-DB:** `ccap_test_r129`, E2E `ccap_e2e_r129_test`
**DoD (TODO R2-07):** Vorlage, Duplikation und Fragenbearbeitung mit messbaren Autoren-Referenzflows, Fehlerquoten und Regression abgenommen.
**Rahmen:** E-393 (Usability zuerst durch KI-Agenten: Heuristik-Review, axe/WCAG 2.2 AA, Tastatur-Durchgänge, skriptierte Aufgaben mit Screenshots), E-394 (Runde mit Menschen und Screenreader-Prüfung NVDA/VoiceOver bleiben offen), E-396 (R2 gestartet).
**Quellen:** R0-11 Flow 1 (Autor), R1-18 Praxis-Benchmark (`docs/r1/R1-18-gm-nachtrag-h5.md` §3, Lauf h5-run3), R1-29-Testkit (`docs/r1/R1-29/schwellen.csv` S-06), `docs/r2/R2-01-nachweis.md`, `docs/r2/R2-03-nachweis.md`, `docs/r2/R2-04-nachweis.md` (R-3 „Messung der Autorenproduktivität“). Clean Room (E-01).

## 1. Reproduzierbarer Aufruf

```sh
# axe-core 4.10.2 (nicht im Repository): AXE_PATH auf axe.min.js setzen
AXE_PATH=<pfad>/axe.min.js CCAP_E2E_SHOTS=<verzeichnis> CCAP_E2E_OUT=<ergebnisse> \
  tools/qa/e2e/author-productivity.sh ccap_e2e_r129_test     # Datenbankname muss "test" enthalten
# oder: composer qa:author-productivity -- <db>
```

Der Runner legt eine frische WordPress-Site (Präfix `ccapprod_`, PHP ≥ 8.5 über `php -S`, Fixture `cc-fixture-neutral-v1`) an, misst zuerst die **R1-Basis** (`flow-author.js` unverändert, jede Aktion über `action-meter.js` gezählt; `CCAP_E2E_BASELINE=0` überspringt sie), danach **`CCAP_E2E_RUNS` (Standard 3) Läufe** der R2-Flows, schreibt `productivity.md`/`productivity.json` und prüft die Schwellen (`author-productivity-thresholds.json`). Exit ≠ 0 bei Schwellenüberschreitung, fehlgeschlagenem Lauf, unerwarteter Meldung, Zeigeraktion, A11y-Befund, PHP-Meldung im Server-Log oder Skriptfehler des Plugins. Die Site wird danach entfernt.

| Datei | Inhalt |
|---|---|
| `tools/qa/e2e/author-productivity.sh` | Runner (Site, Basis, Läufe, Bericht, Server-Log) |
| `tools/qa/e2e/author-productivity.js` | Flows F1–F4 + Referenz, nur Tastatur, Beobachtung der Meldungen, DOM-/Feld-Prüfungen + axe je Bildschirm, Screenshots |
| `tools/qa/e2e/action-meter.js` | Zählung: Aktivierungen (≙ Klicks: Zeiger-Klicks und Enter/Leertaste auf Schaltfläche/Link/Checkbox), Tasten (davon Tab), getippte Zeichen, Zeigeraktionen, Direktaufrufe, Seitenaufrufe; als `node -r` vorladbar (R1-Basis) |
| `tools/qa/e2e/author-productivity-report.js` | Median je Flow und Schritt, Vergleich mit R1, Schwellenprüfung |
| `tools/qa/e2e/author-productivity-thresholds.json` | Regressionsgrenzen (§5) |
| `docs/r2/R2-07/productivity.md` | Bericht des Abnahmelaufs (§2) |
| `docs/r2/R2-07/*.png` | 6 Screenshots des ersten Laufs (Viewport 1280 × 860, je ≤ 135 KB) |
| `tests/integration/AuthorProductivityTest.php` | Tests der behobenen Befunde D-1…D-5 (`@group R2-07`) |

## 2. Referenzflows und Ergebnisse (Abnahmelauf 30.11.2026, 3 Läufe, Chromium Desktop, axe-core 4.10.2)

Alle Flows werden **nur mit der Tastatur** ausgeführt (Tab/Umschalt+Tab bis zum Bedienelement, Enter/Leertaste, Tippen, Strg+A/Strg+S im Block-Editor). Direktaufruf = eine Adresse, die eine Person über Menü oder Lesezeichen öffnet (je Flow 1). Zeiten von `php -S` (4 Worker) im Entwicklungs-Container ohne Denkzeit: Vergleichswerte zwischen Läufen, keine Aussage über Menschen (UX-090/S-06 bleiben bei R1-29).

| Flow | Ablauf | erfolgreich | Zeit (s) | Seiten | Aktivierungen | Tasten (davon Tab) | getippt | Zeiger | Fehlgriff erkannt | unerwartete Meldungen | nur Tastatur |
|---|---|---|---:|---:|---:|---:|---:|---:|---|---:|---|
| **F1 Vorlage** | Kursvorlagen → „Kurs anlegen“ (Strukturkurs) → Kurs umbenennen, Strg+S → Modul-Link → Lektion → Titel und Platzhaltertext ersetzen, Strg+S → „Kurs bearbeiten“ → Veröffentlichen (Revision 1) | 3/3 | 16,6 | 5 | 7 | 304 (203) | 87 | 0 | – | 0 | ja |
| **F2 Duplikat + Kursänderung** | Kursliste → Zeilenaktion „Duplizieren“ (F1-Kurs) → Lektion der Kopie ändern → Kopie veröffentlichen (Rev. 1) → Lektion erneut ändern → „Beim Speichern eine neue Revision veröffentlichen“ + Speichern (Rev. 2) | 3/3 | 26,9 | 8 | 12 | 609 (486) | 103 | 0 | – | 0 | ja |
| **F3 Fragen in der Lektion** | Schnellanlage ohne markierte Antwort (**Fehlgriff**) → Meldung → im vollen Editor vervollständigen, „Speichern und veröffentlichen“, zurück → zweite Frage per Schnellanlage → mit „Nach oben“ verschieben, speichern → Frage 2 bearbeiten (Version 2) → Version 1 vergleichen → als Entwurf wiederherstellen → veröffentlichen → Frage duplizieren | 3/3 | 21,3 | 10 | 14 | 782 (525) | 240 | 0 | 3/3 | 0 | ja |
| F3-Referenz (R1-Weg) | Fragenbank → neue Frage (Typ, Modul) → Text, zwei Antworten, richtig markieren → „Speichern und veröffentlichen“ (ohne Lektionsbezug) | 3/3 | 3,4 | 3 | 4 | 241 (125) | 112 | 0 | – | 0 | ja |
| **F4 Notizen (Lernende)** | „Notiz hinzufügen“ mit leerem Feld (**Fehlgriff**) → Notiz → nächste Lektion, zweite Notiz → „Alle meine Notizen“ → Suche → „Diese Notiz löschen“ → „Notiz löschen“ | 3/3 | 3,3 | 8 | 7 | 190 (59) | 123 | 0 | 3/3 | 0 | ja |
| R1-Basis `flow-author.js` | Kurs von Grund auf: 3 Module, Kurs, zu frühes Veröffentlichen (Validator), 10 Lektionen über Metaboxen, Veröffentlichen (Rev. 1); Fragenbank/Prüfungsregel über Dienste | 1/1 | 78,6 | 35 | 137 | 1 172 (0) | 1 160 | 137 | – | – | nein (Zeiger) |

**Vergleich mit R1:**

- **Vorlage statt Neuaufbau (F1 gegen R1-Flow 1, bis „Revision 1 veröffentlicht“):** Zeit −79 % (16,6 s gegen 78,6 s; im dokumentierten R1-Lauf h5-run3 68,0 s), Aktivierungen −95 % (7 gegen 137), Seitenaufrufe −86 % (5 gegen 35). Der Vorlagenkurs hat weniger Inhalt (3 Module/5 Lektionen mit Platzhaltern statt 10 ausformulierter Lektionen); gemessen wird der Weg zu einem veröffentlichbaren Kursgerüst.
- **Kursänderung (F2):** Duplikat bis zur veröffentlichten Kopie 14,7 s / 7 Aktivierungen (Schritte 1–3); eine Lektionskorrektur als neue Revision eines veröffentlichten Kurses 12,6 s / 5 Aktivierungen / 311 Tasten (Schritt 4). R1 hatte kein Kursduplikat; der Ersatz war der Neuaufbau (R1-Flow 1).
- **Frage in der Lektion (F3 Schnellanlage gegen vollen Editor):** 166 gegen 241 Tasten, 1 gegen 4 Aktivierungen, 2,6 gegen 3,4 s – und die Schnellanlage hängt die Frage zugleich an die Lektion, was im R1-Weg nicht ging (dort nur per Import/Dienst, `live-setup.php quiz`).

**Fehlerquoten:** 15/15 Flow-Läufe erfolgreich (Erfolgsquote 100 %), 0 unerwartete Validierungs- oder Fehlermeldungen. Absichtliche Fehlgriffe: 6/6 erkannt und mit der Meldung behoben (F3 „…ist noch nicht vollständig: … Öffne die Frage …“, F4 „Die Notiz ist leer …“); Wiederherstellung je 1 zusätzlicher Schritt. Validierungsmeldungen je Lauf: F1 0, F2 0 (Veröffentlichungsprüfung 0 Blocker), F3 1 (erwartet), F4 1 (erwartet). Die R1-Basis enthält ihren eigenen Fehlgriff (zu frühes Veröffentlichen → VAL-020-Blocker) und eine abgelehnte Einstellung.

**Schritte (Median, Auszug):** F1 Vorlage anlegen 3,0 s/30 Tasten/1 Aktivierung · Lektion ändern 5,6 s/109/2 · zurück + veröffentlichen 5,5 s/125/4. F2 Duplizieren 3,3 s/52/1. F3 Vergleichen/Wiederherstellen/Veröffentlichen 6,0 s/244/5 · Duplizieren 1,2 s/57/1. F4 Löschen 0,3 s/11/2. Vollständige Tabellen: `docs/r2/R2-07/productivity.md`.

## 3. Barrierefreiheit (axe, Tastatur)

14 Bildschirme je Lauf, DOM-Prüfung (Überschriften, Namen, eindeutige IDs), Feldprüfung (Labels, `aria-describedby`, kein positiver `tabindex`) und **axe-core 4.10.2** mit WCAG 2.0/2.1/2.2 A+AA: Kursvorlagen, Kurs-Editor (Module, Veröffentlichen, Entwurfsänderungen/Revisionen), Modul-Editor (Lektionen), Lektions-Editor (Werkzeuge, Fragen leer/zwei Fragen), Kursliste mit „Duplizieren“, Frageneditor, Versionen + Vergleich, Lektionsseite mit Notizen (leer/eine Notiz), Meine Notizen mit Suchergebnis. **Ergebnis: 0 Befunde** (nach Behebung von D-2b, s. u.). Jeder Tab-Halt auf einem Plugin-Bedienelement wurde auf sichtbaren Fokus geprüft: 0 Befunde. Alle fünf Flows ohne Zeigeraktion abgeschlossen (WCAG 2.1.1, 2.5.7). Der Erstlauf fand mit axe `link-in-text-block` an den neuen Modul-Links (D-2) – behoben (Unterstreichung), seitdem 0.

Screenshots (`docs/r2/R2-07/`): `f1-templates.png` (Vorlagenseite), `f1-editor-after-template.png` (Editor mit Erfolgsmeldung D-1 und verlinkten Modulen D-2), `f2-course-change-panel.png` (Entwurfsänderungen gegenüber Revision 1), `f3-lesson-questions.png` (Fragen dieser Lektion nach dem Verschieben), `f3-question-compare.png` (Versionsvergleich), `f4-my-notes-search.png` (Suche mit Löschschritt D-4).

## 4. Heuristik-Review (Nielsen) der neuen R2-Oberflächen

Schweregrad nach Nielsen: 1 kosmetisch, 2 gering, 3 erheblich, 4 Katastrophe. Grundlage: die Flows oben, Screenshots, Code der Bildschirme.

### Behoben (mit Test, `tests/integration/AuthorProductivityTest.php`)

| Nr. | Heuristik | Sev. | Befund | Behebung | Test |
|---|---|---:|---|---|---|
| D-1 | H1 Sichtbarkeit des Systemstatus | 3 | Nach „Kurs anlegen“ (Vorlage) und „Duplizieren“ landet die Person im Block-Editor; die Erfolgsmeldung war eine klassische Admin-Meldung, die der Block-Editor ausblendet (Höhe 0). Original und Kopie sind nur am Titelzusatz „(copy)“ unterscheidbar | `EditorScreens::success_message()`; `editor-notices.js` zeigt sie als Editor-Hinweis (`createSuccessNotice`) | `test_d1_success_message_reaches_the_block_editor`; E2E wartet in F1/F2 auf den Hinweis |
| D-2 | H7 Effizienz, H4 Konsistenz | 2 | Modulnamen im Kurs-Panel „Module“ waren reiner Text (im Modul-Panel sind Lektionen verlinkt); der Weg zur Lektion führte über die Modulliste, in der Vorlagen/Kopien gleichnamige Module erzeugen | Modultitel verlinkt (nur mit Bearbeitungsrecht); **D-2b:** axe `link-in-text-block` → Unterstreichung | `test_d2_course_structure_links_the_modules`; axe im E2E |
| D-3 | H3 Kontrolle und Freiheit | 2 | Aus Lektions-/Modul-Editor gab es keinen Weg zurück zum Kurs (nur Vorschau); zum Veröffentlichen musste die Person den Kurs in der Liste suchen – nach einem Duplikat gleichnamig | Panel „Vorschau und Werkzeuge“: „Modul „…“ bearbeiten“ (Lektion) und „Kurs „…“ bearbeiten“ je bearbeitbarem Kurs (`BuilderUi::parent_links()`) | `test_d3_tools_panel_links_back_to_module_and_course` |
| D-4 | H5 Fehlervermeidung, H3 | 2 | „Meine Notizen“ löschte eine Notiz mit einem Tastendruck, ohne Hinweis, dass es endgültig ist (Lektionsseite: hinter `details`, aber ebenfalls ohne Hinweis) | „Diese Notiz löschen“ als `details` vor der Schaltfläche (wie auf der Lektionsseite); an beiden Stellen „Das Löschen einer Notiz kann nicht rückgängig gemacht werden.“, per `aria-describedby` mit der Schaltfläche gelesen | `test_d4_note_delete_is_one_deliberate_step_and_says_it_is_final` |
| D-5 | H9 Fehler erkennen und beheben, H2 | 2 | Schnellanlage ohne „*“: Meldung im Wortlaut des vollen Editors („Markiere genau eine Antwort als richtig“), ohne Weg zur Behebung – das Schnellformular kann eine angelegte Frage nicht ändern | Meldung nennt den Weg (Frage in „Fragen dieser Lektion“ öffnen, vervollständigen, veröffentlichen) und das Sternchen der Schnellanlage | `test_d5_incomplete_quick_question_says_how_to_recover`; E2E F3 folgt genau diesem Weg |

Neue Texte in `de_DE` (du) und `de_DE_formal` (Sie) übersetzt, `.pot` neu erzeugt, `.mo` neu, `check-address` 0 Befunde.

### Offen (Vorschläge, nicht in R2-07 geändert)

| Nr. | Heuristik | Sev. | Befund | Vorschlag |
|---|---|---:|---|---|
| O-1 | H1, H4 | 2 | Kursänderung veröffentlichen = Checkbox „Beim Speichern eine neue Revision veröffentlichen“ am Ende der Seitenleiste **plus** „Speichern“ oben im Editor. Zwei entfernte Bedienelemente, leicht zu vergessen (dann bleibt die Änderung Entwurf); teuerster Schritt der Messung (F2 Schritt 4: 311 Tasten, davon der Großteil Tab) | Eigene Schaltfläche „Revision jetzt veröffentlichen“ im Panel (Meta-Box-Speichern + Veröffentlichen in einem) oder Hinweis am „Speichern“; Produktentscheid in R2-05 |
| O-2 | H6 Wiedererkennen | 2 | Vorlagen und Duplikate erzeugen gleichnamige Module/Lektionen („Introduction“, „Main part“); die Auswahl „Modul hinzufügen“ und die Listen Module/Lektionen zeigen keinen Kursbezug | Kursname in Optionstext und Listenspalte; D-2/D-3 entschärfen den Editorweg bereits |
| O-3 | H8/H7 | 1 | Hohe Tab-Distanzen im Block-Editor (203–525 Tab je Flow), Fokus bleibt nach dem Veröffentlichen im Post-Publish-Panel (WordPress-Kern) | Kern-Verhalten; Sprungziele über D-2/D-3; ggf. Sprunglink zu den Kurs-Panels prüfen |
| O-4 | H2 | 1 | Panel „Einstellungen für diesen Kurs“ zeigt Maschinenwerte (`public_catalog`, `required_modules`, `smarttrainer.v1`) – R1-Oberfläche, außerhalb R2 | Beschriftete Werte |
| O-5 | H4 | 1 | Prüfsumme „Check: 0 blockers, 0 warnings, 1 notes“ ohne Pluralformen | `_n()` je Zahl; R1-Flows prüfen den Text (`flow-author.js`) und sind mitzuändern |
| O-6 | – | – | **Runde mit Menschen und Screenreader-Prüfung (NVDA/VoiceOver)** sowie UX-090/S-06 mit Personen | offen nach E-394 (R1-29-Testkit) |
| O-7 | – | – | Firefox/WebKit-Lauf nicht ausgeführt (nur Chromium vorinstalliert; `CCAP_E2E_BROWSER` wird unterstützt) | bei der Menschen-Runde mit erledigen |

## 5. Regressionsschwellen

`tools/qa/e2e/author-productivity-thresholds.json` (Median der Läufe): **Zeit** ≤ 1,5 × gemessener Median, **Tasten und Tab** ≤ +10 %, **Aktivierungen, Seitenaufrufe, Direktaufrufe** ≤ Messwert (die Tastaturwege sind deterministisch; jede zusätzliche Aktivierung oder Seite ist eine Verschlechterung), **Zeigeraktionen 0**. Zusätzlich hart: alle Läufe erfolgreich, 0 unerwartete Meldungen, erwartete Fehlgriffe werden gemeldet, 0 axe-/DOM-/Feld-Befunde, kein Plugin-Bedienelement ohne sichtbaren Fokus, keine PHP-Meldung im Server-Log.

| Flow | Zeit (ms) | Seiten | Direkt | Aktivierungen | Tasten | Tab | Zeiger |
|---|---:|---:|---:|---:|---:|---:|---:|
| F1-template | 25 000 | 5 | 1 | 7 | 335 | 225 | 0 |
| F2-duplicate | 41 000 | 8 | 1 | 12 | 670 | 535 | 0 |
| F3-questions | 32 000 | 10 | 1 | 14 | 860 | 580 | 0 |
| F3-reference-full-editor | 6 000 | 3 | 1 | 4 | 265 | 140 | 0 |
| F4-notes | 6 000 | 8 | 1 | 7 | 210 | 65 | 0 |

Eine gewollte UI-Änderung, die Wege verkürzt, senkt die Werte; dann die Schwellen im selben Commit nachziehen und hier begründen.

## 6. Suiten (30.11.2026)

Unit **175 / 3 353** (2 übersprungen, vorbestehend) · Integration **768 / 67 031**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie zuvor; neu `AuthorProductivityTest` 5 Tests) · phpcs 0 · PHPStan 0 · Textdomain-Lint 0 · Free-Guard 0 · `check-address` 0 · `.pot` neu (3 271 msgids) · `author-productivity.sh ccap_e2e_r129_test` mit `AXE_PATH`: **OK** (R1-Basis + 3 Läufe, Server-Log ohne PHP-Meldungen).

## 7. Abnahme

DoD erfüllt für den Agententeil nach E-393: drei Autoren-Referenzflows (Vorlage, Duplikation/Kursänderung, Fragenbearbeitung) plus Lernenden-Notizen, messbar und wiederholbar, mit Fehlerquoten, R1-Vergleich und Regressionsschwellen; Heuristik-Review mit behobenen Befunden. **Offen nach E-394:** Runde mit Menschen, Screenreader-Prüfung, UX-090/S-06 mit Personen (R1-29) – Voraussetzung R1-29 der TODO bleibt dafür bestehen.

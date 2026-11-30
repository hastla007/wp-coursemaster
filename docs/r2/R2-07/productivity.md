# R2-07 · Autoren-Referenzflows – Ergebnis

Läufe: 3 · Browser: chromium, desktop · axe-core: ja · Werte: Median der erfolgreichen Läufe

| Flow | erfolgreich | Zeit (s) | Seitenaufrufe | Direktaufrufe | Aktivierungen (≙ Klicks) | Tasten gesamt | davon Tab | getippte Zeichen | Zeigeraktionen | erwartete Meldungen (Fehlgriff) | unerwartete Meldungen | nur Tastatur |
|---|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|---|
| F1-template | 3/3 | 16,6 | 5 | 1 | 7 | 304 | 203 | 87 | 0 | 0 | 0 | ja |
| F2-duplicate | 3/3 | 26,9 | 8 | 1 | 12 | 609 | 486 | 103 | 0 | 0 | 0 | ja |
| F3-questions | 3/3 | 21,3 | 10 | 1 | 14 | 782 | 525 | 240 | 0 | 1 | 0 | ja |
| F3-reference-full-editor | 3/3 | 3,4 | 3 | 1 | 4 | 241 | 125 | 112 | 0 | 0 | 0 | ja |
| F4-notes | 3/3 | 3,3 | 8 | 1 | 7 | 190 | 59 | 123 | 0 | 1 | 0 | ja |
| R1-Basis: flow-author.js (Kurs von Grund auf, 3 Module/10 Lektionen) | 1/1 | 78,6 | 35 | 33 | 137 | 1172 | 0 | 1160 | 137 | – | – | nein (Zeiger) |

**Vorlage statt Neuaufbau (F1 gegen R1-Flow 1):** Zeit −79 %, Aktivierungen −95 %, Seitenaufrufe −86 % bis zum veröffentlichten Kurs (Revision 1).

**Frage in der Lektion (Schnellanlage) gegen vollen Frageneditor (R1-Weg):** 166 gegen 241 Tasten, 1 gegen 4 Aktivierungen, 2,6 gegen 3,4 s; die Schnellanlage hängt die Frage zugleich an die Lektion (im R1-Weg nicht möglich).

## Schritte (Median)

**F1-template**

| Schritt | Zeit (s) | Tasten | Aktivierungen |
|---|---:|---:|---:|
| templates page, "Create course" of "Structured course" | 3,0 | 30 | 1 |
| rename the course, save (Ctrl+S) | 2,2 | 40 | 0 |
| module link → first lesson → replace title and placeholder text, save | 5,6 | 109 | 2 |
| back to the course (tools panel link), publish (revision 1) | 5,5 | 125 | 4 |

**F2-duplicate**

| Schritt | Zeit (s) | Tasten | Aktivierungen |
|---|---:|---:|---:|
| course list, row action "Duplicate" of the F1 course | 3,3 | 52 | 1 |
| change a lesson of the copy (module → lesson), back to the course | 8,1 | 160 | 3 |
| publish the copy (revision 1) | 3,3 | 86 | 3 |
| course change: lesson again, "Publish a new revision when saving", Save (revision 2) | 12,6 | 311 | 5 |

**F3-questions**

| Schritt | Zeit (s) | Tasten | Aktivierungen |
|---|---:|---:|---:|
| lesson editor: quick question without a marked answer (slip), message | 4,3 | 173 | 1 |
| complete it in the full editor (mark the answer, Save and publish), back to the lesson | 4,0 | 97 | 4 |
| second question by typing (quick form), saved | 2,6 | 166 | 1 |
| question 2 moved up with the keyboard, saved | 2,2 | 45 | 2 |
| edit question 2 (version 2), compare version 1, restore it as draft, publish | 6,0 | 244 | 5 |
| duplicate the question | 1,2 | 57 | 1 |

Erwartete Meldungen: „The new question was saved as a draft and added to the lesson, but it is not complete yet: Mark exactly one answer as correct. Open the question from the list "Questions of this lesson" to complete and publish it; in the“

**F3-reference-full-editor**

| Schritt | Zeit (s) | Tasten | Aktivierungen |
|---|---:|---:|---:|
| question bank → new question → type, module, text, two answers, mark correct, Save and publish | 3,4 | 241 | 4 |

**F4-notes**

| Schritt | Zeit (s) | Tasten | Aktivierungen |
|---|---:|---:|---:|
| lesson 1: "Add note" with an empty field (slip), then a note | 1,4 | 80 | 2 |
| next lesson (link "Next"), second note | 0,8 | 72 | 2 |
| "All my notes and search": search, open result count | 0,9 | 27 | 1 |
| delete the found note ("Delete this note" → "Delete note") | 0,3 | 11 | 2 |

Erwartete Meldungen: „The note is empty. Please write some text.“

## Barrierefreiheit (Bildschirme)

| Bildschirm | Flow | Befunde |
|---|---|---|
| Course templates | F1-template | 0 |
| Course editor: modules panel | F1-template | 0 |
| Course editor: publish panel | F1-template | 0 |
| Module editor: lessons panel | F1-template | 0 |
| Lesson editor: tools panel | F1-template | 0 |
| Course list with "Duplicate" | F2-duplicate | 0 |
| Course editor: draft changes and revisions | F2-duplicate | 0 |
| Lesson editor: questions panel (empty) | F3-questions | 0 |
| Question editor | F3-questions | 0 |
| Lesson editor: questions panel (two questions) | F3-questions | 0 |
| Question editor: versions and compare | F3-questions | 0 |
| Lesson page: notes panel (empty) | F4-notes | 0 |
| Lesson page: notes panel (one note) | F4-notes | 0 |
| My notes: search result | F4-notes | 0 |

## Schwellen

Alle Schwellen eingehalten (author-productivity-thresholds.json), alle Flows erfolgreich, keine unerwarteten Meldungen, nur Tastatur, 0 A11y-Befunde.

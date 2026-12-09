# Autorenhandbuch

Geprüft gegen: `src/Course/*`, `src/Admin/{EditorScreens,AuthoringService,AuthoringRoutes,QuestionsScreen,ExamsScreen,GradingArea,ImportScreen,TemplatesScreen,PreviewScreen,CourseHistory,BuilderUi,LessonQuestions,ModuleLessons}.php`, `src/Activity/*`, `src/Assignment/*`, `src/Question/QuestionTypes.php`, `src/Exam/ExamRules.php`, `src/Progress/CourseProgress.php`, `src/Publish/{CourseValidator,PublishGuard}.php` (Stand 08.12.2026).

> **Oberfläche:** Kurse, Module und Lektionen bearbeiten Sie im WordPress-Editor mit den Course-Captain-Metaboxen. Fragen pflegen Sie unter Course Captain › **Question bank** (oder direkt in der Lektion), Prüfungsregeln mit Blueprint unter **Quizzes & exams**, Aufgaben bewerten Sie dort im Bereich **Grading**. Pakete importieren Sie unter **Import content**, Startvorlagen gibt es unter **Course templates**. Feste Prüfungsvarianten haben noch keinen eigenen Editor; sie entstehen über den Paketimport oder die PHP-Dienste.

## 1. Aufbau eines Kurses

```
Kurs (ccap_course, öffentlich unter /kurs/<slug>/)
 └─ Modul (ccap_module; Reihenfolge, Pflicht ja/nein, Regeln)
     ├─ Lektion (ccap_lesson) mit genau einer Activity
     └─ Fragenpool des Moduls (für Smarttrainer und Prüfungen)
```

- Jedes Objekt bekommt beim Anlegen eine feste UID, die sich nie ändert (wichtig für Import, Fortschritt und Zertifikate).
- Die Kurssprache wird beim Anlegen aus der Site-Sprache übernommen.
- Kurse, Module und Lektionen mit Historie (Revisionen, Zugänge, Fortschritt, Versuche, Zertifikate) lassen sich nicht endgültig löschen. Der Papierkorb bleibt möglich; zum Stilllegen gibt es den Status **Archiviert**.
- Kurs-FAQ und Lerntipps sind als Inhaltstypen angelegt, haben aber noch keinen Menüeintrag (geplant).

## 2. Arbeiten im Editor

**Kurs bearbeiten** (Course Captain › Courses):

- Metabox **Modules**: Tabelle der zugeordneten Module mit Positionsfeld, Kästchen *Pflicht* und *Entfernen* sowie Auswahl *Modul hinzufügen*. Ohne JavaScript bedienbar; Reihenfolge über die Positionszahlen.
- Metabox **Publish revision**: Änderungsklasse *Correction (no effect on progress)* (`patch`) oder *Content change* (`minor`), optionale Notiz, ausdrückliches Kästchen und das Prüfergebnis (§6).
- Metabox **Settings for this course**: je Einstellung „Use the default“ oder „Set for this course“ (gesperrte Werte nur lesbar) und darunter die wirksamen Einstellungen des Kurses und jeder Prüfung mit Quelle.
- Seitenbox **Course team** (Kursteam, siehe [admin.md](admin.md) §1). Neben *Publish revision* zeigt der Editor, was der Entwurf gegenüber der veröffentlichten Revision ändert, und die Liste der veröffentlichten Revisionen.

**Modul bearbeiten** (Course Captain › Modules): Metabox **Lessons of this module**.

**Lektion bearbeiten** (Course Captain › Lessons): Metabox **Activity** mit Typ, Einstellungen (JSON; bei Videos Transkript als eigene Felder) und Abschlussregel; bei Quiz- und Karteikarten-Lektionen die Metabox **Questions of this lesson** (Fragen direkt anlegen oder zuordnen). Nach der ersten Veröffentlichung lässt sich der Typ nicht mehr ändern (`ccap_activity_type_locked`). Module und Lektionen haben die Seitenbox **Preview and tools**.

**Duplizieren:** Zeilenaktion *Duplicate* bei Modulen und Lektionen erzeugt einen Entwurf „(copy)“ mit neuer UID und Verweis auf das Original. Kurse dupliziert die Zeilenaktion *Duplicate course* (oder `POST /courses/{id}/duplicate`) als neuen Entwurf mit Modulen, Lektionen, Prüfungsregeln und Varianten; Inhalte, die nicht übernommen werden, nennt der Hinweis danach.

**Vorschau:** *Preview as learner* zeigt den aktuellen Entwurf so, wie Lernende ihn sehen werden (nur lesend, Fragen ohne Lösungsdaten).

Fehler beim Speichern erscheinen gebündelt in einem Hinweiskasten (Fehler zuerst). Reihenfolgen ändern Sie über die Positionsfelder; mit JavaScript gibt es je Zeile zusätzlich *Move up*/*Move down* (bewusst ohne Ziehen, WCAG 2.5.7). Eine Block-Editor-Seitenleiste gibt es nicht.

## 3. Activity-Typen

| Typ | Zweck | Abschlussregeln |
|---|---|---|
| `lesson` | Text-Lektion (auch Lektionen ohne gewählten Typ) | `manual_confirm`, `view` |
| `video` | Video über eine https-Adresse, optional Untertitel (`vtt`, https) | `manual_confirm`, `position_ratio` |
| `file` | Datei-Download aus der geschützten Ablage | `downloaded`, `manual_confirm` |
| `quiz` | Lektionsquiz mit festen Fragen oder Ziehung aus dem Modulpool | `attempted`, `passed`, `all_correct_once` |
| `exam` | Verweis auf eine Prüfung | `passed`, `evaluated` |
| `flashcard` | Karteikarten (Selbsteinschätzung oder Serie); im Lernbereich noch ohne Bedienelement, nur über REST nutzbar | `all_known`, `all_streak`, `ratio` |
| `assignment` | Text- und/oder Dateiaufgabe mit Abgabe im Lernbereich und Bewertung unter Quizzes & exams › Grading (bewerten oder mit Kommentar zur Überarbeitung zurückgeben) | `graded` (Standard), `submitted`, `passed` |

Ein Video als **Platzhalter** zählt nicht für den Abschluss. Videos von fremden Hosts lädt der Lernbereich je nach Datenschutzeinstellung sofort oder erst nach Klick.

**Kursabschluss:** Ein Modul ist fertig, wenn alle Pflicht-Activities fertig sind; der Kurs, wenn alle Pflichtmodule fertig sind. Nach einer neuen Veröffentlichung werden laufende Lernende auf die neue Revision umgestellt (Vorwärtsrollen mit Besitzstand, E-103): Abgeschlossene Lektionen bleiben abgeschlossen, entfernte zählen nicht mehr, neue Pflicht-Activities erhöhen den Nenner. Ein erreichter Kursabschluss bleibt bestehen.

## 4. Fragetypen

| Typ | Beschreibung | Bewertung |
|---|---|---|
| `single_choice` | eine richtige Option | richtig/falsch |
| `true_false` | wahr/falsch (wird nie gemischt) | richtig/falsch |
| `multi_choice` | mehrere richtige Optionen | `all_or_nothing` (Standard) oder `proportional_penalty` |
| `open_text` | Freitext mit Musterantwort und Selbsteinschätzung | in Prüfungen nach Aufdecken |
| `flashcard` | Karteikarte | eigene Zustände, keine Punkte |
| `numeric_tolerance` | Zahl mit Toleranz | Festkomma-Vergleich |
| `matching` | Zuordnung (nur rechte Seite wird gemischt) | `all_or_nothing` oder `proportional_penalty` |
| `ordering` | Reihenfolge (nie in Lösungsreihenfolge ausgeliefert) | richtig/falsch |
| `cloze` | Lückentext (Normalisierung: Leerraum, Unicode, optional Groß/Klein) | `all_or_nothing` oder `proportional_penalty` |

- Eine veröffentlichte Fragenrevision wird nie geändert; jede Änderung erzeugt eine neue Revision. Laufende Prüfungen bewerten weiter gegen die eingefrorene Revision.
- Ungültige Eingaben zählen nicht als falsch; leere Eingaben gelten als unbeantwortet.
- Erklärungstexte zu Lösungen gibt es in der freien Version nicht.
- Fragen einer laufenden Prüfung sind im Lernmodus für diese Person gesperrt.

## 5. Prüfungsregeln, Blueprints und Varianten

- **Bestehensregel ist Pflicht** und hat keinen Standardwert: Quote `min_ratio` als Bruch (z. B. 7/10). Optional Teilgrenzen je Abschnitt (Modul).
- **Blueprint:** je Modul eine Anzahl Fragen und Punkte je Frage (1–100). Die Fragen werden beim Start zufällig aus dem Pool gezogen. Ist der Pool zu klein, wird die Prüfung verkürzt; eine verkürzte Prüfung ist nie nachweisfähig.
- **Feste Varianten:** vorgegebene Fragen in Positionsreihenfolge.
- **Einstellungen:** Zweck `evidence` (Nachweis) oder `practice` (Übung, nie nachweisfähig); Versuchsgrenze, Sperrfrist zwischen Versuchen, ob abgebrochene Versuche zählen (Standard ja); Zeitlimit (1 s bis 24 h); Kulanz beim Antworten 5 s nach Fristende; Toleranz für offline gepufferte Antworten 120 s; Mischen der Fragen (`none`, `within_section`, `all`) und Antworten; Feedback (Ergebnis nach Abgabe oder nie, Punkte anzeigen, Lösungen erst nach Bestehen bzw. ohne Restversuch).
- Status `draft → published → retired`. Veröffentlichte Regeln sind eingefroren (`ccap_rule_frozen`); Änderungen bedeuten eine neue Version. Jeder Versuch friert Regel, Fragen, Punkte und Zeiten in einem Snapshot ein; spätere Änderungen wirken nicht auf laufende oder gewertete Versuche.
- Versuchslimit und Sperrfrist zählen über alle Versionen der Kursprüfung: Versuche unter einer älteren Version zählen gegen das Limit der neuen, eine laufende Sperrfrist gilt weiter (E-107). Eine neue Version gibt also keine Versuche zurück.
- Nachteilsausgleich (Zeitfaktor oder unbegrenzte Zeit je Person) wird beim Prüfungsstart berücksichtigt, lässt sich aber noch über keine Oberfläche oder API anlegen.
- Bearbeiten unter Course Captain › Quizzes & exams: Version, Bestehensquote (Prozent), Teilgrenzen über Modulgruppen, Blueprint (Fragen je Modul und Punkte; die Ansicht zeigt den auslieferbaren Pool und „pool too small (n of m)“), Zeitlimit, Versuche, Mischen und Feedback, dann *Publish*.

## 6. Veröffentlichungsprüfung (Validator)

Vor jeder Veröffentlichung – im Editor, über REST (`POST /courses/{id}/publish`) und beim Statuswechsel im Block-Editor – prüft der Server den Kurs. Das Ergebnis erscheint im Kasten *Publish revision*:

- **Blocker** (`blocker`): Veröffentlichen ist unmöglich, es gibt keine Übersteuerung (`ccap_validation_failed`, 422). Ein Statuswechsel auf „Veröffentlicht“ bleibt dann Entwurf mit Hinweis.
- **Warnungen** (`warning`): müssen einzeln bestätigt werden (Kästchen je Warnung). Unbestätigt: `ccap_validation_unacknowledged` (409). Die Bestätigung gilt für genau diesen Befund (Fingerabdruck) und wird mit der Veröffentlichung protokolliert.
- **Hinweise** (`notice`): informativ.

Die Prüfung allein, ohne zu veröffentlichen: `GET /courses/{id}/validation`.

| Code | Schwere | Bedeutung | Abhilfe |
|---|---|---|---|
| VAL-000 | Blocker | Prüfung konnte nicht vollständig laufen | erneut versuchen, sonst Support mit Zeitpunkt |
| VAL-001 | Blocker | Kurs ohne Titel bzw. leerer Kurs | Titel eintragen |
| VAL-002 | Blocker | Kurssprache fehlt/ungültig | Sprache wählen |
| VAL-003 | Blocker | Kurs ohne Module | Modul hinzufügen |
| VAL-004 | Warnung | keine Pflicht-Activity, Kurs nie abschließbar | Pflicht setzen oder bestätigen |
| VAL-006 | Hinweis | keine Kursbeschreibung | Beschreibung ergänzen |
| VAL-007 | Hinweis | kostenloser Teilumfang umfasst schon alle Lektionen bzw. alle Poolfragen eines Moduls | Teilumfang verkleinern oder bestätigen |
| VAL-008 | Hinweis | nichts geändert seit der letzten Revision | – |
| VAL-012 | Warnung | Module, Lektionen oder Poolfragen sind mit einer anderen Sprache als der Kurssprache gekennzeichnet (gemischte Sprachen sind erlaubt) | prüfen und bestätigen |
| VAL-013 | Blocker | Kurs wird nur mit einer Prüfung abgeschlossen, aber kein Pflichtmodul enthält eine Prüfung | Prüfungslektion in ein Pflichtmodul aufnehmen oder Abschlussregel ändern |
| VAL-020 | Blocker | Modul ohne Lektionen **und** ohne Fragen | Inhalt ergänzen oder Modul entfernen |
| VAL-021 | Blocker | Modul ohne Titel | Titel eintragen |
| VAL-023 | Blocker | Lektion ohne Activity-Typ | Typ wählen |
| VAL-024 | Blocker | Activity-Typ nicht verfügbar | anderen Typ wählen |
| VAL-025 | Blocker | Activity-Einstellungen ungültig | Einstellungen korrigieren |
| VAL-026 | Blocker | Lektion ohne Inhalt | Text schreiben |
| VAL-027 | Blocker / Hinweis | Video ohne Quelle / Video ist Platzhalter | Video ergänzen |
| VAL-028 | Blocker | Datei einer Datei-Lektion fehlt (Medium unbekannt, inaktiv oder nicht mehr im Speicher) | Datei neu hochladen |
| VAL-029 | Blocker | Quiz ohne Fragen bzw. Modulpool ohne auslieferbare Fragen (`source: module_pool`; Hinweis, wenn der Pool kleiner als `count` ist) | Fragen zuordnen bzw. Fragen in den Modulpool aufnehmen |
| VAL-030 | Blocker | Abschlussregel passt nicht zum Typ (z. B. „bestanden“ bei unbewertetem Quiz) oder Wert außerhalb des Bereichs | andere Abschlussregel wählen |
| VAL-031 | Hinweis | Video wird über die Abspielposition abgeschlossen; der Player meldet sie selbst, kein sicherer Nachweis | – |
| VAL-032 | Blocker | unbewertetes Quiz als Nachweis markiert | Bewertung einschalten oder Nachweis aus |
| VAL-033 | Hinweis | zwei Lektionen eines Moduls mit gleichem Titel | umbenennen |
| VAL-034 | Blocker | Typ einer veröffentlichten Lektion geändert | neue Lektion anlegen, alte archivieren |
| VAL-035 | Warnung | Lektion eines Pflichtmoduls entfällt, obwohl Lernende Fortschritt darauf haben (Abschlüsse bleiben, offener Fortschritt entfällt) | prüfen und bestätigen |
| VAL-037 | Blocker | Aufgabe ohne Aufgabenstellung oder ohne Abgabeart | Aufgabe beschreiben, Text/Datei wählen |
| VAL-038 | Blocker | Aufgabe: Höchstpunkte < 1, Bestehenspunkte über den Höchstpunkten, Abschluss „bestanden“ ohne Bestehenspunkte, Dateitypen außerhalb der Website-Liste, kein Dateityp übrig oder Dateigröße über dem Website-Limit | Bewertung bzw. Dateiregeln korrigieren |
| VAL-039 | Hinweis | Kurs mit Aufgabe, aber ohne Trainer im Kursteam; Abgaben bewerten dann nur Kursmanager | Trainer eintragen |
| VAL-040…045, 053…056, 063, 066…068 | Blocker | Frage unvollständig oder widersprüchlich (typabhängig) | Frage korrigieren |
| VAL-046 | Blocker | Antwortoption ohne Text und ohne Bild | Text eintragen oder Option entfernen |
| VAL-047 | Blocker | gleiche Optionstexte, eine richtig, eine falsch | Optionen korrigieren |
| VAL-048 | Warnung | gleiche Optionstexte | prüfen |
| VAL-049 | Blocker | doppelter Optionsschlüssel | korrigieren |
| VAL-052 | Warnung | alle Optionen einer Mehrfachauswahl richtig | prüfen |
| VAL-057 | Blocker | Frage verlangt ein Bild („only be solved with the image“), es ist aber keins hinterlegt | Bild ergänzen oder Haken entfernen |
| VAL-058 | Warnung | Poolfrage ohne veröffentlichte Revision (wird nicht ausgeliefert) | Frage veröffentlichen |
| VAL-059 | Warnung / Hinweis | Gültigkeit der Frage abgelaufen (wird nicht mehr ausgeliefert) / läuft in höchstens 30 Tagen ab | Gültigkeit verlängern oder Frage ersetzen |
| VAL-061 | Hinweis | Lösung einer Frage aus einer Nachweisprüfung nach der letzten Kursrevision inhaltlich geändert; laufende Versuche behalten die alte Fassung | – |
| VAL-064 | Warnung | Zahlenfrage: Toleranz 0 bei Sollwert mit Nachkommastellen / prozentuale Toleranz bei Sollwert 0 | Abweichung zulassen / feste Abweichung verwenden |
| VAL-065 | Hinweis | Zahlenfrage ohne Einheit | Einheit eintragen |
| VAL-069 | Hinweis | Lückentext: zwei akzeptierte Antworten einer Lücke sind nach Normalisierung gleich | doppelte Antwort entfernen |
| VAL-070 | Blocker | Prüfungslektion ohne Prüfungsregel dieses Kurses | Regel in den Lektionseinstellungen wählen |
| VAL-071 | Blocker | Prüfungslektion verweist auf eine außer Kraft gesetzte Regelversion | aktuelle Version wählen |
| VAL-072 | Hinweis | Prüfungslektion verweist auf einen Regelentwurf; Lernende können die Prüfung erst nach dem Veröffentlichen der Regel ablegen | Regel veröffentlichen |
| VAL-073 / 074 | Blocker | Bestehensregel fehlt / ungültig | Quote setzen |
| VAL-075 | Blocker | Teilgrenze ungültig (ohne Modul, Quote außerhalb 0–100 %) oder auf ein Modul, aus dem die Prüfung nicht zieht | Teilgrenze korrigieren |
| VAL-077 | Hinweis | Bestehensgrenze unter 50 % | prüfen |
| VAL-078 | Blocker | Wer bei jeder Frage alle Optionen ankreuzt, besteht die Prüfung (Auswahlfragen mit nur richtigen Optionen; Befund nennt die Fragen) | Fragen korrigieren oder Bestehensgrenze erhöhen |
| VAL-079 | Blocker | Zeitlimit außerhalb 1 s – 24 h | korrigieren |
| VAL-080 | Warnung | Zeitlimit unter 10 Sekunden je gezogener Frage | Zeitlimit erhöhen oder bestätigen |
| VAL-082 | Blocker | Kulanz/Toleranz außerhalb 0–600 s | korrigieren |
| VAL-083 | Blocker | Blueprint zieht aus fremdem Modul | Modul zuordnen |
| VAL-084 | Blocker | Blueprint mit 0 Fragen | Anzahl ≥ 1 |
| VAL-085 | Blocker | Modul ohne auslieferbare Fragen | Fragen ergänzen |
| VAL-086 / 087 | Blocker / Warnung | zu wenige Fragen im Pool (Nachweis- / Übungsprüfung) | Anzahl senken oder Fragen ergänzen |
| VAL-088 | Hinweis | Pools zweier Blueprint-Module teilen sich Fragen; für das spätere Modul bleiben weniger eigene Fragen | prüfen |
| VAL-089 | Blocker | Variante mit nicht auslieferbarer Frage | Frage ersetzen |
| VAL-090 | Blocker | Variante leer oder mit Lücken | Positionen korrigieren |
| VAL-091 | Blocker | Versuche = 0 oder negative Wartezeit (nur bei alten oder importierten Regeln möglich) | Versuche auf „unbegrenzt“ oder mindestens 1 setzen |
| VAL-092 | Warnung | Fragen gehören zu keiner Teilgrenze und zählen nur für das Gesamtergebnis | Teilgrenzen ergänzen oder bestätigen |
| VAL-095 | Warnung | Nachweisprüfung wertet Selbsteinschätzungsfragen (offene Fragen) mit | offene Fragen aus dem Pool nehmen oder bestätigen |
| VAL-096 | Hinweis | Rückmeldung „immer“ wirkt in Prüfungen wie „nach Abgabe“ (nur bei alten oder importierten Regeln möglich) | – |
| VAL-099 | Warnung | Pool eines Blueprint-Moduls enthält (fast) nur Karteikarten; Karteikarten kommen nie in Prüfungen | bewertbare Fragen ergänzen |
| VAL-100 | Blocker | importierte Inhalte im Pflichtpfad mit ungeklärten Rechten (werden Lernenden nicht gezeigt) | Rechte freigeben (Import content › Rights & release) |
| VAL-101 | Warnung | wie VAL-100, aber außerhalb des Pflichtpfads; Lernende sehen „Media not available“ | Rechte freigeben oder bestätigen |
| VAL-102 | Warnung | eigenes Material als „must not be shown“ markiert, wird aber ausgeliefert | Rechtestatus prüfen |
| VAL-103 | Hinweis | Rechte eines eigenen Materials nicht dokumentiert | Rechte eintragen |
| VAL-104 | Warnung | Material noch in der Rechteprüfung | Prüfung abschließen |
| VAL-105 | Warnung | Lizenz verlangt eine Namensnennung, die fehlt | Namensnennung ergänzen |
| VAL-106 | Hinweis | Lizenz eines fremden Mediums endet in höchstens 30 Tagen | Lizenz verlängern oder Medium ersetzen |
| VAL-107 | Blocker | Datei eines Mediums fehlt oder Größe/SHA-256 stimmen nicht | Datei neu hochladen |
| VAL-108 | Blocker | Dateityp nicht erlaubt oder Endung passt nicht zum MIME-Typ | Medium entfernen oder in erlaubtem Format hochladen |
| VAL-109 | Warnung | Medium einer Lektion, eines Moduls oder einer Frage liegt öffentlich statt geschützt | geschützt speichern |
| VAL-112 | Hinweis | externes Video: im Standard „immer laden“ wird der Dienst ohne Einwilligung geladen (Hinweis je Dienst); bei „Klick zum Laden“ ohne Einwilligungs-Tool laden Lernende jedes Medium per Klick | Dienst in der Datenschutzerklärung nennen bzw. Consent-Tool verbinden |
| VAL-113 | Warnung | Abschluss nach Abspielposition bei einem eingebetteten Dienst (YouTube/Vimeo) ohne Player-Schnittstelle | Abschluss per Bestätigung |
| VAL-114 | Hinweis | „Klick zum Laden“: externes Video ohne eigenes Vorschaubild (Rolle `poster`) | Vorschaubild ergänzen |
| VAL-120 | Blocker | Voraussetzungen bilden einen Zyklus | Zyklus auflösen |
| VAL-121 / 127 | Blocker | Voraussetzung zeigt auf fehlende Activity / auf Objekt außerhalb des Kurses | Verweis korrigieren |
| VAL-122 | Blocker | Voraussetzung „Prüfung bestanden“ auf eine Prüfung, die nicht bestanden werden kann (Blocker an der Regel, Pool zu klein, nur verkürzt) | Prüfung korrigieren |
| VAL-125 | Hinweis | Modul wird per Drip früher sichtbar als ein Modul, das es voraussetzt | Drip-Tage angleichen |
| VAL-126 | Hinweis | Prüfung ist frei, ein Blueprint-Modul aber per Drip länger gesperrt | Drip-Tage angleichen |
| VAL-128 | Warnung | Freischaltkette länger als 50 Schritte oder mehr als 500 Voraussetzungen | Voraussetzungen prüfen |
| VAL-131 | Blocker | Zertifikate werden automatisch ausgestellt (`certificates.auto_issue`), aber eine Nachweisprüfung kann nur verkürzt oder gar nicht laufen | Prüfung korrigieren (Pool, Blueprint, Bestehensregel) |
| VAL-132 | Blocker | automatische Zertifikate, aber keine Pflicht-Activity: das Zertifikat käme ohne jede Leistung | Pflichtmodul mit Inhalt anlegen |
| VAL-133 | Warnung | automatische Zertifikate, aber im Pflichtpfad keine bewertete Activity (Quiz, Prüfung, Aufgabe) | bewertete Activity aufnehmen oder bestätigen |
| VAL-134 | Warnung | automatische Zertifikate; die Prüfung bescheinigt ein Lernziel (`certifies_objectives`), das keine Frage ihres Pools als Kompetenz trägt | Frage mit `competency:`-Tag ergänzen oder Lernziel entfernen |
| VAL-136 | Blocker | Gültigkeit der Kompetenz (`competency_validity_days`) außerhalb 1 Tag – 10 Jahre | Wert korrigieren oder leer lassen (unbegrenzt) |
| VAL-137 | Warnung | Zertifikat ohne Aussteller: Vorlage ohne Organisationsnamen und Website ohne Titel | Aussteller in der Zertifikatsvorlage oder Website-Titel eintragen |
| VAL-140 | Blocker | Bilder in Kurs, Modul oder Lektion ohne Alternativtext | Alternativtext eintragen (oder als dekorativ markieren) |
| VAL-141 | Blocker | Fragebild, ohne das die Frage nicht lösbar ist, ohne Beschreibung („dekorativ“ reicht nicht) | Alternativtext eintragen |
| VAL-142 | Hinweis / Blocker | Video ohne Untertitel (Blocker mit `display.require_captions`); bei Videodiensten nur Hinweis, Untertitel dort einschalten | WebVTT-Datei ergänzen |
| VAL-143 | Warnung | Untertiteldatei einer Lektion ist kein gültiges WebVTT (keine Kopfzeile `WEBVTT` oder kein Zeitstempel `-->`) | Datei im WebVTT-Format neu hochladen |
| VAL-144 | Hinweis / Blocker | Videolektion ohne Transkript (Blocker mit `display.require_transcripts`) | Transkript als Text oder Link eintragen |
| VAL-145 | Warnung | Antwortoption einer Auswahlfrage ohne Text (leer oder nur ein Bild) | Text für die Option eintragen |

Jeder Befund im Kasten *Publish revision* hat einen Link zum betroffenen Objekt („Edit …“, bei Rechtebefunden „Check rights“). Korrekturvorschläge mit Vorschau gibt es nicht.

**Nicht umgesetzt** (zurückgestellt, Gründe und Fragen in den Nachweisen `docs/r1/FU-PB-01-*.md`) sind aus R0-22 noch: VAL-005 (Katalog bei rein manuellem Zugang), VAL-009 (gleichzeitige Bearbeitung), VAL-010 (Reaktivierung mit Begründung), VAL-011 (Lernziele), VAL-022 (Pflichtmodul nur mit optionalen Lektionen), VAL-036 (erneuter Abschluss); VAL-050/051 (Optionsrollen, feste Positionen), VAL-060 (Erklärungen), VAL-062 (entfernte HTML-Inhalte); VAL-076 (leere Teile), VAL-081 (Teilzeiten), VAL-093/094 (Gültigkeit der Prüfungsregel), VAL-097 (externe Medien in Fragen), VAL-098 (Zugangsdauer); VAL-110/111 (Anbieter-Registry externer Medien), VAL-123/124 (gesperrte Voraussetzungen, Drip gegen Zugangsdauer); VAL-130 (der Kurs speichert keine eigene Nachweisart). Ein Kurs, der gegen diese Regeln verstößt, wird ohne Blocker oder Warnung veröffentlicht. VAL-019, 119, 129 und 139 sind im Katalog nicht belegt.

## 7. Veröffentlichen und Revisionen

- Veröffentlichen erzeugt eine **Kursrevision** mit eingefrorener Struktur (Module, veröffentlichte Lektionen, Activities, Prüfungsregeln, Zugangsregeln). Ist die Struktur unverändert, entsteht keine neue Revision (VAL-008).
- Die Vorgängerrevision wird `superseded`. Neue Lernende starten auf der neuen Revision; laufende Lernende werden beim nächsten Zugriff bzw. im Hintergrund nach der Veröffentlichung umgestellt (Vorwärtsrollen mit Besitzstand, §3). Laufende Prüfungsversuche bleiben bei ihrem Snapshot. Eine Staging-Stufe gibt es nicht.
- Vorschau: *Preview as learner* (Seitenbox *Preview and tools* bzw. Kurseditor) zeigt den Entwurf aus Sicht der Lernenden; dazu die WordPress-Vorschau der Lektion.
- Veröffentlichte Revisionen sind unveränderlich und werden nicht als Ganzes wiederhergestellt; den Text einzelner Lektionen, Module und des Kurses stellen Sie über die WordPress-Revisionen wieder her.

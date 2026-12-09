# Hilfe für Lernende

Diese Seite dient Betreibern als Vorlage für eigene Hilfeseiten. Geprüft gegen: `src/Learner/{LearningArea,LessonView,QuizView,AssignmentView,NotesView,TrainerView,ExamRoom,LearnerQueries,LearnerRoutes}.php`, `src/Learning/Notes.php`, `src/Privacy/{SelfService,DataExport}.php`, `src/Learning/*`, `src/Exam/{ExamSessions,ExamFeedback}.php`, `src/Certificate/CertificatePages.php`, `src/Notification/NotificationPrefs.php` (Stand 08.12.2026).

> **Stand:** Der Lernbereich zeigt „Mein Lernen“, den Kursraum, die Lektionsansicht (Text, Video, Datei, Quiz, Aufgabe mit Abgabe, Abschluss per Knopf, eigene Notizen), das Üben (Smarttrainer, Fehlertraining, fällige Wiederholungen), den Prüfungsraum, die Nachweise, die Benachrichtigungseinstellungen sowie – je nach Fall – *Meine Notizen*, *Meine Gruppen* und *Code einlösen*. Alles funktioniert ohne JavaScript. **Noch ohne Bedienelement im Lernbereich**, aber serverseitig umgesetzt und über die REST-API nutzbar: Karteikarten-Lektionen (die Lektion zeigt einen Hinweis), Favoriten und Sammlungen sowie die Freigabe des Namens auf der öffentlichen Nachweisprüfung.

## 1. Lernbereich

Adresse: `https://<ihre-site>/lernen/` (der Betreiber kann den Pfad ändern). Ohne Anmeldung werden Sie zur Anmeldung und danach zurück geleitet.

**Mein Lernen** zeigt Ihre Kurse mit Status und Fortschritt in Prozent sowie einen Knopf *Continue*, der direkt die nächste offene Lektion öffnet.

| Status | Bedeutung |
|---|---|
| aktiv | voller Zugang |
| eingeschränkt | Zugang nur zu einzelnen Modulen oder zu einer Probe-Auswahl |
| ausgesetzt | Zugang vorübergehend nicht verfügbar |
| abgelaufen | Zugangszeitraum beendet |
| ausstehend | Zugang wird gerade aktiviert |
| kein Zugang | Sie sind für diesen Kurs nicht freigeschaltet |

**Kursraum** (`/lernen/kurs/<kennung>`): Module und Lektionen mit Status. Gesperrte Inhalte nennen den Grund als Text, zum Beispiel „ab <Datum> freigeschaltet“ oder „erst nach Abschluss von Modul X“. Gründe für eine Sperre können sein: kein Zugang zum Modul, nur Probe-Auswahl (die ersten *n* Lektionen bzw. Fragen), zeitliche Freigabe, offene Voraussetzung, laufende Prüfung.

**Lektion** (`/lernen/kurs/<kennung>/lektion/<nummer>`): Titel, Text und je nach Typ Video oder Datei-Download, darunter „Your progress“ mit dem Status als Text und – wenn die Lektion durch Bestätigen abgeschlossen wird – dem Knopf *Mark as completed*. Lektionen mit Mindest-Lesezeit haben den Knopf *Mark as read*; er wirkt erst nach der angegebenen Zeit. Datei-Lektionen zählen den Download über den Knopf *Download the file*. Unten führen *Previous*/*Next* zur vorigen bzw. nächsten freigeschalteten Lektion. Eine gesperrte Lektion zeigt nur den Sperrgrund (HTTP 403). Alles funktioniert ohne JavaScript.

**Quiz-Lektionen** zeigen eine Frage nach der anderen (*Check answer*), danach die Rückmeldung und am Ende die Punktzahl (richtig von gesamt, Prozent). Bei Freitextfragen erst *Show model answer*, dann die eigene Einschätzung speichern. Zieht das Quiz aus einem Fragenpool, startet *Start a new attempt with new questions* einen neuen Durchgang mit neu gezogenen Fragen.

**Aufgaben-Lektionen** zeigen, was abzugeben ist (Text mit Zeichengrenzen und/oder Dateien mit erlaubten Typen und Größe). *Save draft* speichert einen Entwurf; *Submit* reicht ein, nachdem Sie bestätigt haben, dass Sie fertig sind. Danach ist die Abgabe nicht mehr änderbar und wartet auf die Bewertung. Wird sie mit Kommentar zurückgegeben, überarbeiten Sie sie als neue Version. Punkte, Bestanden/Nicht bestanden und Rückmeldung stehen bei jeder Version.

Barrierefreiheit: Sprunglink zum Inhalt, Statusangaben als Text, sichtbarer Fokus, Bedienelemente mindestens 44 px, einspaltig auf dem Smartphone.

**Selbst einschreiben:** Bietet ein Kurs die kostenlose Selbsteinschreibung an, steht im Kursraum der Knopf *Enroll for free*. Verlangt der Betreiber eine Bestätigung (zum Beispiel, dass Sie sofort beginnen möchten, oder ein Mindestalter), erscheint darüber ein Kästchen, das Sie vor dem Einschreiben ankreuzen müssen. Gespeichert werden Zeitpunkt und Text Ihrer Bestätigung; beides ist in Ihrem Datenexport enthalten.

**Code einlösen** (`/lernen/code-einloesen`, nur wenn der Betreiber ein Plugin für Zugangscodes angebunden und freigegeben hat, zum Beispiel Gutscheine): Link *Redeem code* in der Kopfzeile bzw. „Do you have an access code for this course?“ im Kursraum eines Kurses ohne Zugang. Code eingeben und *Redeem code* wählen. Ergebnis: eingelöst (mit Link zum Kurs), bereits eingelöst (es wird nichts doppelt eingelöst), wird bestätigt (der Zugang kommt von selbst, den Code nicht erneut eingeben) oder ein Fehlertext. Ein doppelter Klick löst nur einmal ein. Darunter stehen die mit einem Code freigeschalteten Kurse mit demselben Status wie unter *Mein Lernen*. Funktioniert auch ohne JavaScript.

**Neuigkeiten zu Ihrem Zugang:** Ändert ein angebundener Shop, ein Gutschein-Plugin oder eine gekaufte Gruppe Ihren Zugang, steht oben in *Mein Lernen* und im Kursraum ein Hinweis je Kurs – zum Beispiel „wird bestätigt“, „pausiert, weil die Zahlung geprüft wird“, „beendet, weil der Kauf erstattet wurde“ oder „wieder aktiv“. Der Hinweis passt immer zum Status des Kurses; Ihr Lernfortschritt bleibt in allen Fällen erhalten. Eine Mail gibt es nur, wenn Sie neu Zugang erhalten.

**Meine Gruppen – Plätze aus einem Kauf:** Stammen die Plätze einer Gruppe aus einem Kauf, richtet sich ihre Anzahl nach dem Kauf; die Gruppenseite zeigt die letzte Änderung (Datum, vorher/nachher) und ob der Kauf pausiert oder beendet ist.

## 2. Notizen

- Auf jeder Lektion, auf die Sie Zugang haben, gibt es den Bereich für eigene Notizen: *New note* → *Add note*; jede Notiz lässt sich bearbeiten oder löschen (Löschen lässt sich nicht rückgängig machen).
- **Nur Sie sehen Ihre Notizen.** Trainer, Kursmanager und Administratoren können sie in Course Captain weder lesen noch zählen. Sie stehen in Ihrem Datenexport.
- *Meine Notizen* (`/lernen/notizen`, Link in der Kopfzeile, sobald es eine Notiz gibt) listet alle Notizen mit Kurs und Lektion und durchsucht sie (2 bis 100 Zeichen).
- Nur Text, höchstens 10 000 Zeichen je Notiz, 50 Notizen je Lektion und 2 000 insgesamt; höchstens 300 Speichervorgänge je Stunde.
- Endet Ihr Zugang, bleiben Ihre Notizen lesbar, änderbar und löschbar; neue Notizen brauchen Zugang. Notizen bleiben gespeichert, bis Sie sie oder Ihr Konto löschen.

## 3. Fortschritt und Kursabschluss

- Lektionen werden je nach Typ durch Bestätigen, Ansehen, Download, Videoposition, Quiz oder Prüfung abgeschlossen.
- Ein Kurs ist abgeschlossen, wenn alle Pflichtmodule fertig sind. Der Prozentwert zählt nur Module, auf die Sie Zugang haben.
- Ein einmal erreichter Abschluss geht nicht verloren, auch wenn der Zugang später endet oder der Kurs überarbeitet wird.

## 4. Smarttrainer (Fragen üben)

Der Smarttrainer wählt die nächste Frage aus den Modulen, auf die Sie Zugang haben. Im Lernbereich unter `/lernen/kurs/<kennung>/ueben`: **Smart practice** (gemischt: neue Fragen, Fehler, Wiederholungen), **Practise mistakes** (zuletzt falsch beantwortete), **Practise exam mistakes** (falsche Fragen der letzten ausgewerteten Prüfung) und **Due reviews** (fällige Wiederholungen), dazu eine Übersicht Ihrer Lernstufen. Über die REST-API gibt es zusätzlich die Modi **new** (noch nie gesehene) und **favorites** (Favoriten oder eine Sammlung), optional nach Thema.

So funktioniert die Wiederholung:

- Eine falsche Antwort setzt die Frage auf „unsicher“.
- Drei richtige Antworten in Folge mit etwas Abstand (mindestens 5 Minuten oder eine andere Frage dazwischen) machen sie „sicher“; sie kommt nach 20 Stunden wieder.
- Richtig beantwortete fällige Fragen werden „gefestigt“ und kommen nach 7, 21 und dann 60 Tagen wieder.
- Mehrfaches Antworten in kurzer Folge zählt nicht für die Serie, es wird aber gezählt.
- Höchstens 60 Antworten pro Minute; darüber erscheint „bitte kurz warten“ (`ccap_rate_limited`).
- Ob nach einer Antwort die richtige Lösung angezeigt wird, legt der Betreiber fest.

## 5. Karteikarten, Favoriten, Fehlertraining

- **Karteikarten** je nach Lektion: Selbsteinschätzung (offen / üben / gewusst, jederzeit änderbar) oder Serie (dreimal hintereinander „gewusst“, ein „nicht gewusst“ setzt die Serie zurück; einmal gewusst bleibt gewusst).
- **Favoriten:** Fragen aus zugänglichen Modulen merken. **Sammlungen** je Kurs: höchstens 30, Name bis 60 Zeichen, eindeutig. Wenn Sie einen Favoriten entfernen, verschwindet er aus allen Sammlungen. Wenn Sie eine Sammlung löschen, bleiben die Favoriten erhalten.
- **Fehlertraining:** Fragen, deren letzte Lernantwort falsch war, und die falschen Fragen Ihrer ausgewerteten Prüfungen. Prüfungsantworten ändern Ihren Lernstand nicht.

## 6. Prüfungen

- **Start:** Ein Prüfungsversuch beginnt mit dem Start. Wird die Seite mit demselben Versuch neu geladen, läuft derselbe Versuch weiter. Höchstens 40 Starts pro Stunde. Versuchsgrenze und Wartezeit zwischen Versuchen legt die Prüfung fest.
- **Zeit:** Es gilt die **Serverzeit**. Die Prüfung zeigt Restzeit und Fristende. Antworten bis 5 Sekunden nach Fristende werden noch angenommen. Danach antwortet der Server mit „Zeit abgelaufen“, und der Versuch wird automatisch ausgewertet, spätestens beim nächsten Aufruf oder im Stundenlauf.
- **Fortsetzen:** Nach einem Verbindungsabbruch, Browserabsturz oder Neuladen sehen Sie Ihre gespeicherten Antworten, Markierungen und aufgedeckten Musterantworten wieder.
- **Offline:** Antworten, die ohne Verbindung gepuffert und später gesendet werden, zählen mit ihrem ursprünglichen Zeitpunkt (höchstens 120 Sekunden zurück), wenn dieser vor dem Fristende plus Kulanz lag.
- **Mehrere Tabs:** Ein älterer Stand überschreibt nie einen neueren.
- **Markieren** von Fragen zum späteren Prüfen; **Freitextfragen:** Erst die Musterantwort aufdecken, dann die eigene Einschätzung abgeben (vorher meldet der Server `ccap_exam_answer_locked`).
- **Abgeben** ist endgültig; doppeltes Abgeben ändert nichts. **Abbrechen** beendet den Versuch ohne Wertung; er zählt je nach Prüfung als Versuch.
- **Ergebnis:** je nach Prüfung sofort nach Abgabe oder gar nicht. Ob Fragen richtig oder falsch waren, wird angezeigt, wenn das Ergebnis freigegeben ist. Punkte und Lösungen hängen von der Prüfung ab. Lösungen erscheinen oft erst nach Bestehen oder wenn kein Versuch mehr übrig ist.
- Wird der Kurszugang während der Prüfung entzogen, sind keine weiteren Antworten möglich; eine Abgabe wird gewertet.
- Bei einem technischen Fehler melden Sie dem Support die angezeigte Fehlernummer bzw. Anfrage-ID. Einen Zusatzversuch kann Course Captain derzeit nicht gewähren.

## 7. Nachweise (Zertifikate)

- **Liste:** `/lernen/nachweise/`; **Ansicht und Druck:** `/lernen/nachweise/<kennung>` (Druckansicht im A4-Format mit Nachweis-Nr., Prüfcode und Prüf-Link). Ein PDF-Download ist nicht vorhanden.
- Ein Nachweis zeigt die Daten zum Ausstellungszeitpunkt. Wenn Sie Ihren Namen im Profil ändern, ändert sich der Nachweis nicht. Für eine Korrektur wenden Sie sich an den Betreiber; es entsteht dann eine neue Fassung.
- **Öffentliche Prüfung:** Dritte können den Nachweis über den Prüf-Link prüfen. Ihr Name erscheint dort nur, wenn Sie ihn freigeben (falls der Betreiber das erlaubt). E-Mail-Adresse und Punkte werden nie gezeigt. Die Freigabe gilt für alle Fassungen und lässt sich jederzeit zurücknehmen. Ein Bedienelement dafür fehlt im Lernbereich noch; heute geht das über `PUT /me/certificates/{uid}/visibility`.

## 8. Benachrichtigungen

- Seite `/lernen/benachrichtigungen/`: Häkchen je informativer Mailart (z. B. neuer Kurszugang, Kurs abgeschlossen, Zugang beendet).
- Jede informative Mail enthält einen Abmeldelink. Der Link fragt nach einer Bestätigung; erst der Knopf *Unsubscribe* meldet ab.
- Mails, die für Konto oder Teilnahme nötig sind (z. B. Gruppeneinladung, Widerruf eines Nachweises), werden immer gesendet.

## 9. Ihre Daten

Sie können beim Betreiber eine Kopie Ihrer Daten oder deren Löschung beantragen (WordPress-Datenschutzanfrage). Hat der Betreiber das Formular `[ccap_privacy_request]` auf einer Seite eingebunden, stellen Sie den Antrag dort selbst (angemeldet, nur für das eigene Konto); der Link in der Bestätigungsmail führt zu einer Seite mit einem Bestätigungsknopf. Höchstens 5 Anträge am Tag. Was gespeichert wird, steht in [datenschutz.md](datenschutz.md).

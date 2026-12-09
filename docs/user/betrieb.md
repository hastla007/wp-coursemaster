# Betriebsrezepte und Leerzustände

Geprüft gegen: `src/Admin/*Screen.php`, `src/Admin/{GradingArea,LessonQuestions,AccessRulesPanel,RightsArea,CourseHistory,CountryProfilePanel,Readiness}.php`, `src/Ops/{OpsScreen,ConnectorScreen,OpsStatus,SourceReview,HealthChecks,AuditScreen,ConnectorRecovery}.php`, `src/Learner/{TrainerView,NotesView}.php`, Übersetzungen `languages/course-captain-de_DE_formal.po` (Stand 09.12.2026).

> Ergänzt [admin.md](admin.md) (Bedienung), [integrationen.md](integrationen.md) (Zustände und Fehler der Connectoren) und [troubleshooting.md](troubleshooting.md) (Fehlercodes, Runbooks RB-SUP-1…8). Die Oberfläche ist englisch geschrieben und übersetzt; genannt werden die englische Bezeichnung und die deutsche „Sie“-Fassung.

## 1. Betriebsrezepte für Integrationen

Jedes Rezept nennt die Schritte im Admin und die passende WP-CLI. Aktionen stehen im Protokoll (*Audit log*, Bereich *ops*).

### BR-01 · Connector in Betrieb nehmen

1. Partner-Plugin und Connector (Course Captain Pro) installieren und aktivieren.
2. **System status › Integrations** öffnen: Der Connector muss „Nicht freigegeben“ (`active_compatible/not_enabled`) zeigen. „Nicht kompatibel“ → erst aktualisieren ([integrationen.md](integrationen.md) §2).
3. Spalte *Privacy class* und abonnierte Ereignisse prüfen; nur nötige Datenklassen freigeben.
4. *Connector freigeben* (`wp course-captain integrations enable <id> [--privacy-tags=…]`), danach *Verbindung testen* (`integrations test <id>`). Erwartet: „Verbunden“ (`connected/ok`).
5. Connector-Einstellungen ausfüllen, Geheimnisse als Konstante `COURSE_CAPTAIN_<ID>_<SCHLÜSSEL>` in `wp-config.php` setzen. Die *Partnerdiagnose* darf keine kritische Zeile zeigen.
6. Nach dem ersten Vorgang (z. B. einer Bestellung) steht unter *Last accepted exchange* ein Eintrag mit Correlation-ID.

### BR-02 · Partner-Plugin oder Connector aktualisieren

1. Vorher in der Zeile des Partners *Version found / required* lesen; liegt die neue Version außerhalb, erst den Connector aktualisieren.
2. Aktualisieren. Wird der Connector „Nicht kompatibel“, tauscht Course Captain nichts aus; Ereignisse warten (höchstens 30 Tage), Zugänge bleiben.
3. *Verbindung testen*. Bei Erfolg läuft die Zustellung von selbst weiter. Sonst Update zurücknehmen oder passenden Connector einspielen.

### BR-03 · Geplante Wartung beim Partner

1. *Zustellung anhalten* mit Begründung (`integrations pause <id> --reason=…`). Befehle des Connectors laufen weiter.
2. Nach der Wartung *Zustellung fortsetzen* (`integrations resume <id>`). Wartende Ereignisse folgen in ihrer Reihenfolge. Nach 7 Tagen Pause erscheint ein Admin-Hinweis, nach 30 Tagen verfallen wartende Ereignisse (Fehlerklasse `retention`).

### BR-04 · Dead Letters abarbeiten

1. Connector-Detailseite › *Failed events* („Fehlgeschlagene Ereignisse“) öffnen (`integrations failures <id>`). Angezeigt werden nur Metadaten.
2. Fehlerklasse lesen und Ursache beheben ([integrationen.md](integrationen.md) §3).
3. *Alle fehlgeschlagenen Ereignisse erneut zustellen* (`integrations retry <id>`). Klassen mit Retry „nie“ (`retention`) oder dauerhaft abgelehnte Daten verwerfen (`integrations discard <id> --reason=…`).

### BR-05 · Nach einem längeren Ausfall nachliefern

1. Ursache beheben, *Verbindung testen*.
2. Quell-Connector: *Mit der Quelle abgleichen* (`integrations reconcile <id>`, Lauf mit „Fortsetzen“, bis kein Cursor mehr kommt).
3. Ereignisabonnent: *Ereignisse erneut senden* ab dem Ausfalldatum (`integrations replay <id> --since=<datum> --reason=… --yes`). Der Connector dedupliziert auf die Ereignis-ID; bereits zugestellte Ereignisse nur mit `--include-delivered`.

### BR-06 · Connector stilllegen

1. *Connector abschalten* mit Begründung (`integrations disable <id> --reason=…`). Vorhandene Zugänge bleiben, offene Zustellungen enden als `skipped/disabled`, angenommene Übernahmen von Mails enden.
2. Connector-Plugin deaktivieren und löschen. Die gespeicherten Connector-Einstellungen (`course_captain_connector_settings`) bleiben bis zur Deinstallation von Course Captain erhalten.
3. Zugänge der Quelle bleiben; je nach Einstellung erscheinen sie in der Prüfmarkierung H-29a „Quelle liefert nicht mehr“ ([admin.md](admin.md) §3) und werden dort entschieden.

### BR-07 · Nach einem Backup-Restore, Umzug oder einer Kopie

1. `wp course-captain backup-check` (nur lesend) und Website-Zustand prüfen ([installation.md](installation.md) §3 und §6).
2. Haltemodus nach Umzug/Kopie bestätigen; bis dahin stehen Ereignisse mit Fehlerklasse `hold_mode`.
3. Jeden Connector testen; Quell-Connectoren mit *Mit der Quelle abgleichen* nachziehen (die Freigabe ist nach einem Restore bewusst vorsichtig, der Abgleich heilt).

### BR-08 · Supportfall

1. Auf der Detailseite *Supportexport herunterladen* (`wp course-captain diagnostics --integration=<id> --output=<datei>`). Die Datei enthält keine Namen, E-Mail-Adressen, Nutzer-IDs, Inhalte, Begründungen oder Geheimnisse.
2. Correlation-ID oder Fehler-ID aus *Last error* mitgeben. Ablauf und Antwortvorlagen: [troubleshooting.md](troubleshooting.md) §1 und §7.

## 2. Leerzustände der Admin-Seiten

Leere Listen sind kein Fehler. Die Tabelle nennt, was die Seite dann zeigt, was es bedeutet und den nächsten Schritt.

| Seite (Menü) | Anzeige | Bedeutung / nächster Schritt | Quelle |
|---|---|---|---|
| *Question bank* (Fragenbank) | „Noch keine Fragen. Fügen Sie eine Frage hinzu oder importieren Sie ein Paket.“ | Fragenbank leer; Frage anlegen oder Paket unter *Import content* importieren | `QuestionsScreen.php` |
| ebenda, mit Filter | „Keine Fragen passen zum Filter.“ mit Link *Reset the filter* | Bank nicht leer, nur der Filter trifft nichts | `QuestionsScreen.php` |
| Lektion bearbeiten, Bereich Fragen | „Noch keine Fragen. Legen Sie unten eine an oder fügen Sie eine aus der Fragenbank hinzu.“ | – | `LessonQuestions.php` |
| *Quizzes & exams* (Quizze & Prüfungen) | „Noch keine Prüfungen.“ / „Noch keine Prüfungsbögen.“ | Prüfungsregel bzw. Prüfungsbogen anlegen ([autoren.md](autoren.md) §5) | `ExamsScreen.php` |
| *Quizzes & exams › Grading* (Bewertung) | „Gerade gibt es nichts zu bewerten.“ | keine Abgabe wartet | `GradingArea.php` |
| *Learners* (Lernende), Kurs gewählt | „Noch hat niemand Zugang zu diesem Kurs.“ | manuellen Zugang geben, Gruppe anlegen oder Quelle (Connector) prüfen | `LearnersScreen.php` |
| *Learners*, Suche | „Zu diesem Namen, dieser Adresse oder Nummer wurde kein Konto gefunden.“ | Schreibweise prüfen; Person hat evtl. kein Konto | `LearnersScreen.php` |
| *Groups* (Gruppen) | „Noch keine Gruppen.“ | Gruppen nur mit `enrollment.groups_enabled` je Zielkurs ([admin.md](admin.md) §3) | `GroupsScreen.php` |
| *Certificates* (Zertifikate) | „Keine Zertifikate entsprechen dem Filter.“ (auch ohne Filter, wenn noch keines ausgestellt ist) | Filter zurücksetzen; Zertifikate entstehen mit dem Kursabschluss ([admin.md](admin.md) §6) | `CertificatesScreen.php` |
| *Kursteam* (aus dem Kurs) | „Noch keine weiteren Autor/innen oder Trainer/innen.“ | – | `CourseTeamScreen.php` |
| *Import content* (Inhalte importieren) | „Noch keine Importe. Ein Kurspaket ist eine ZIP-Datei mit Manifest und Datendateien im Paketformat von Course Captain.“ / „Im Serverordner liegen keine Pakete.“ | Paket hochladen oder in den Serverordner legen ([admin.md](admin.md) §7) | `ImportScreen.php` |
| *Settings › Locks and course overrides* (Sperren und Kursabweichungen) | „Kein Kurs und keine Prüfung hat einen eigenen Wert.“ | alle Kurse folgen den Website-Einstellungen | `SettingLocksScreen.php` |
| *Settings*, Länderprofil | „Bisher wurde kein Profil übernommen.“ | – | `CountryProfilePanel.php` |
| Einrichtung / Bereitschaft | „Noch keine erfolgreiche Testmail.“ / „Es ist keine Datenschutzerklärung festgelegt.“ | Testmail senden ([admin.md](admin.md) §5); Datenschutzseite festlegen ([datenschutz.md](datenschutz.md)) | `Readiness.php` |
| Kurs bearbeiten, Zugangsregeln | „Keine Regeln: Nur Lernende mit Zugang sehen den Kurs, alle Module sind ab Beginn offen (außer der websiteweite Freigabeplan greift).“ | – | `AccessRulesPanel.php` |
| Kurs bearbeiten, Rechte | „Für diesen Kurs sind noch keine Rechteangaben gespeichert. …“ / „In diesem Kurs gibt es keine importierten Inhalte mit ungeklärten Rechten.“ | eigene Inhalte gelten als eigene; importierte Inhalte vor dem Veröffentlichen klären | `RightsArea.php` |
| Kurs bearbeiten, Verlauf | „Keine unveröffentlichten Änderungen an Modulen und Lektionen.“ | – | `CourseHistory.php` |
| *Audit log* (Protokoll), Bereich *Settings* | „Keine Einstellungsänderungen für diesen Filter.“ | Filter erweitern | `AuditScreen.php` |
| *System status › Integrations* | „Kein Partner-Plugin ist installiert. Course Captain funktioniert ohne sie.“ | Filter *All known* zeigt alle bekannten Partner | `OpsScreen.php` |
| ebenda, Abschnitt *Connectors* | Abschnitt fehlt | kein Connector registriert und keine Registrierung abgelehnt | `OpsScreen.php` |
| ebenda, Connector-Zeile | *Last accepted exchange* „Noch keine“, *Last error* „Keiner“ | noch kein Austausch / kein Fehler | `OpsScreen.php` |
| Connector-Detailseite | „Für diesen Connector gibt es keine fehlgeschlagenen Ereignisse.“; *Last success* „Noch keine“ | – | `ConnectorScreen.php` |
| Website-Zustand, Test *Course Captain connectors* | „Es ist kein Course-Captain-Connector registriert.“ (gut) | – | `HealthChecks.php` |

**Grüne Prüfungen im Systemstatus** (bedeuten „nichts zu tun“): H-02 „Das Datenbankschema ist aktuell.“, H-26 „Es werden keine Nachrichten zurückgehalten.“, H-28 „Kein Zustellrückstau.“, H-29 „Keine fehlgeschlagenen oder hängenden Zugangsvergaben.“, H-29a „Keine Zugänge fehlender Quellen zu prüfen.“ (bzw. „Zugänge fehlender Quellen werden ohne Prüfliste behalten.“), H-30 „Keine beschädigten Prüfungsversuche.“, H-31 „Keine hängenden Importe.“ (`OpsStatus.php`, `SourceReview.php`).

## 3. Leerzustände im Lernbereich

| Ort | Anzeige | Bedeutung | Quelle |
|---|---|---|---|
| Smarttrainer | „In diesem Kurs gibt es gerade keine Übungsfragen, die Sie nutzen können.“ | Kurs hat keine freigegebenen Übungsfragen oder sie sind noch gesperrt | `TrainerView.php` |
| Smarttrainer, Wiederholung | „Heute sind keine Wiederholungen fällig.“ | – | `TrainerView.php` |
| Fehlertraining | „Sie haben in diesem Kurs noch keine ausgewertete Prüfung. …“ / „Es gibt keine offenen Fehler. Gut gemacht!“ | – | `TrainerView.php` |
| Notizen | „Sie haben zu dieser Lektion noch keine Notizen.“ / „Keine Notiz passt zu Ihrer Suche.“ | – | `NotesView.php` |

Hilfe für Lernende insgesamt: [lernende.md](lernende.md).

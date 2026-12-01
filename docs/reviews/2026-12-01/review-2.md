# Review 2 – Code vs. Spezifikation, Doku und Verträge (Course Captain, origin/main)

Geprüft in `/home/user/wt-m` (read-only). Pfade relativ zum Repo. Pro-Themen (captain-pro), NR1-xx und ausdrücklich offene Punkte sind ausgelassen, außer wenn Doku oder Einstellungstext eine Funktion als vorhanden darstellt.

Was ohne Befund geprüft wurde: Routen-Snapshot gegen Code (vollständig), Hook-Snapshot gegen `apply_filters`/`do_action` (vollständig), dass jeder in `docs/` genannte `ccap_*`-Code im Code vorkommt, dass in `docs/r1|r2|r3` zitierte Testdateien, Testmethoden und Testklassen existieren (Ausnahme: Pro-Klassen), Rollen- und Rechte-Defaults, Merkmale von `course_captain_supports`, Block-Versionen, die Grenzen der Notizen (R2-01), Upload-Grenzen der Aufgaben (E-289) und die Ratenlimit-Zahlen in troubleshooting §6.

---

## RV2-01 · hoch · Deinstallations-Doku sagt „Daten bleiben immer“, der Code löscht Beiträge und Personendateien
- **Doku:** `docs/user/installation.md:65` „Kurs-, Modul- und Lektionsbeiträge … | bleiben | **bleiben** (Inhaltslöschung geplant, R1-23)“; `:66` „Dateien in der geschützten Ablage | bleiben | **bleiben** (geplant, R1-23)“; `:68` „Es gibt noch keine Einstellungsseite und keinen Bestätigungsdialog … Bis dahin bleiben bei einer Deinstallation **immer alle Daten** erhalten.“
- **Code:** `src/Kernel/Uninstaller.php:24-26` (Einschalten nur mit Bestätigungswort LÖSCHEN/DELETE, SET-CC-30), `:100` `self::delete_personal_files();` (Aufgaben-Uploads `AssignmentService::purge_all`, Exportdateien `DataExport::purge_files`, `:136-150`), `:107` `self::delete_own_posts();` (`:160ff` `wp_delete_post( $id, true )` für alle eigenen Post-Types). Einstellungsseite und Setup-Assistent gibt es: `src/Admin/SettingsScreen.php`, `src/Admin/SetupWizard.php`.
- **Problem:** Ein Betreiber liest, dass eine Deinstallation nie etwas löscht. Mit eingeschalteter Option entfernt das Plugin aber alle Kursbeiträge, Aufgaben-Uploads und Exportdateien. Die Beschreibung der Bestätigung (Site-Name) ist ebenfalls veraltet.
- **Fix:** Tabelle §6 und den Stand-Absatz an `Uninstaller` anpassen: Beiträge werden gelöscht, Personendateien gelöscht, Kursmedien bleiben, Bestätigung per Wort.
- **Geprüft:** Doku-Zeilen gelesen, `Uninstaller::run_site`, `delete_personal_files`, `delete_own_posts` gelesen.

## RV2-02 · hoch · Datenschutz-Doku für Betreiber: Notizen fehlen, „keine eigenen Cookies“ ist falsch, Löschfrist falsch
- **Doku:** `docs/user/datenschutz.md:13` (Liste der personenbezogenen Tabellen ohne `note`; `assignment_*` „noch ungenutzt“); `:32` Export-Gruppen ohne `cc-notes`; `:26` „Cookies, lokaler Speicher | **keine** eigenen Cookies“; `:47` „Lernantworten … 730 Tage nach Erstellung | RT-04“; `:40-41` `keep_evidence_on_erasure`, Antragsformular und asynchroner Export „geplant (R1-34)“, `auto_export_on_confirm`/`auto_erase_on_confirm` „noch keine Wirkung“; `:61` „Noch ohne automatische Löschung: Prüfungsversuche, beendete Zugänge …“.
- **Code:** `src/Privacy/PrivacyService.php:123` `'ccap_note' => 'personal'`, `:189` Exportgruppe `cc-notes`; Cookies `src/Security/Hardening.php:36` `DEVICE_COOKIE = 'ccap_device'` + `setcookie` `:487`, `src/Learner/ExamBufferPurge.php:35` `ccap_exam_purge` + `setcookie` `:61`; lokaler Speicher `assets/js/exam-room.js:6,36`, `assets/js/external-media.js`; RT-04 zählt ab Kursende: `src/Privacy/RetentionService.php:157-162` (`raw_answers_years_after_course_end`, `CourseEnd::ended_before`); `keep_evidence_on_erasure` wirkt (`src/Privacy/PrivacyService.php`, `src/Certificate/CertificateService.php`); `auto_export_on_confirm` wirkt (`src/Privacy/PrivacySettings.php`); Self-Service-Shortcode `src/Privacy/SelfService.php:43` `ccap_privacy_request`; asynchroner Export `src/Privacy/DataExport.php:25-31,80-81`.
- **Problem:** Die Vorlage für die Datenschutzerklärung nennt eine Kategorie personenbezogener Daten nicht (private Notizen) und bestreitet Cookies und lokalen Speicher, die es gibt. Das ist für Betreiber rechtlich relevant.
- **Fix:** §1–§3 aus `PrivacyService::CLASSIFICATION` und `RetentionService` neu schreiben. Cookies `ccap_device` (Härtung, bekanntes Gerät) und `ccap_exam_purge` sowie den Prüfungspuffer in `localStorage` nennen.
- **Geprüft:** grep auf `setcookie`, `localStorage`, `cc-notes`, Lesen von RetentionService RT-04.

## RV2-03 · hoch · readme.txt (WordPress.org) hat einen veralteten Funktionsumfang und falsche Datenschutzangaben
- **Doku:** `readme.txt:19` „Some screens are not available yet in this build: settings pages, the question and exam editors, group management, imports and the interactive lesson and exam views.“; `:63` „The plugin sets no cookies of its own“; `:65` „Learning answers are deleted automatically 2 years after they were given“.
- **Code:** `src/Admin/SettingsScreen.php`, `QuestionsScreen.php`, `ExamsScreen.php`, `GroupsScreen.php`, `ImportScreen.php`, `src/Learner/QuizView.php`, `ExamRoom.php`, `AssignmentView.php` gibt es. Cookies und Löschfrist wie in RV2-02 (`Hardening.php:487`, `ExamBufferPurge.php:61`, `RetentionService.php:157-162`).
- **Problem:** Die Pflichtangaben im Abschnitt Privacy der Verzeichnis-readme sind falsch, die Beschreibung untertreibt den Funktionsumfang. Laut `docs/user/release.md:56` gilt die readme als „auf R1-Stand gebracht“.
- **Fix:** Description, Privacy und Changelog an den Stand R1/R2 anpassen. Cookies, `localStorage` und die Frist „2 Jahre nach Kursende“ nennen.
- **Geprüft:** readme gelesen, Dateien und `setcookie` im Code geprüft.

## RV2-04 · hoch · `ccap_content_locked`: Der Sperrgrund geht in der REST-Antwort verloren und das Vokabular weicht vom Vertrag ab
- **Doku/Vertrag:** `docs/r0/R0-19-api-erweiterungsvertraege.md:289` Gründe `not_granted, pending, suspended, expired, revoked, partial_access, scheduled_release, running_exam, rights_unclear, prerequisite`; Beispiel `:255` `"reason": "scheduled_release"`; `docs/API.md:93ff` Fehlerformat mit Feld `reason`; `docs/user/troubleshooting.md:30` „Grund `trial`, `drip`, `prerequisite` oder `exam_running` (heute in `message`, ab R1-28 im Feld `reason`)“; `docs/r0/R0-07-rbac-idor-matrix.md:440` (RBAC-014) „403 `reason=scheduled_release`“.
- **Code:** `src/Access/GateDecision.php:99` `throw new CourseException( Decision::CONTENT_LOCKED, esc_html( (string) $this->reason ), 403 );`: Der Grund steht nur in der Message, nicht in `data`. `src/Learner/LearnerRoutes.php:355` reicht `array( 'status' => … ) + $e->data` durch. `src/Rest/RestContract.php` ersetzt die Message bei eigenen Codes durch den Katalogtext (`self::message`, `:136`) und setzt `:150` `'reason' => isset( $extra['reason'] ) ? … : null`. Die Werte im Code (`GateDecision.php:28`): `no_access|trial|drip|prerequisite|exam_running`.
- **Problem:** Clients bekommen `reason: null` und einen allgemeinen Text. Der im Vertrag versprochene Sperrgrund (für „ab Datum frei“, Probezugang usw.) kommt über REST nicht an. Die Werte (`drip` statt `scheduled_release`, `trial` statt `partial_access`, `exam_running` statt `running_exam`) passen nicht zum Katalog R0-19 §3.
- **Fix:** In `GateDecision::assert()` den Grund als `data['reason']` mitgeben (plus `unlock_at`). Vokabular angleichen oder R0-19/API.md mit Changelog-Eintrag ändern. Contract-Test auf `reason` ergänzen.
- **Geprüft:** Datenfluss GateDecision → LearnerRoutes::run → RestContract::problem gelesen. Kein Test prüft `reason` bei `ccap_content_locked` über REST (grep in `tests/`).

## RV2-05 · mittel · `exams.auto_submit_inactive_days` (E-72, RT-08) ist registriert und im UI sichtbar, hat aber keine Wirkung
- **Doku/Entscheidung:** `docs/r0/ENTSCHEIDUNGEN.md:536` E-72 „Einstellung ‚automatisch abgeben nach x Tagen Inaktivität‘, standardmäßig aus“; `docs/r0/R0-31-privacy-security-defaults.md:163` RT-08 „Auto-Abgabe nach x Tagen“; `docs/EINSTELLUNGEN.md:148,163` „Submit automatically when inactive … Only for attempts without time limit. Learners are warned beforehand.“
- **Code:** `src/Settings/SettingsSchema.php:420`, UI `src/Admin/SettingsFields.php:116,720`. Einziger Verbraucher ist `src/Exam/ExamRules.php:58,107,680-683`: Dort wird der Wert nur aufgelöst bzw. bei Zeitlimit genullt. Der Cron-Lauf `src/Exam/ExamSessions.php:428-439` (`expire_due`) wertet nur `deadline_at IS NOT NULL` aus. `deadline_at` kommt nur aus dem Zeitlimit (`:711`). Es gibt weder eine Warnung noch eine Auto-Abgabe.
- **Problem:** Betreiber stellen eine Frist ein, die nichts bewirkt. Versuche ohne Zeitlimit bleiben unbegrenzt `in_progress`, entgegen RT-08.
- **Fix:** Auto-Abgabe im stündlichen Lauf umsetzen (letzte Aktivität + n Tage → `finish( …, 'expired' )`, Hinweis an Lernende) oder das Feld bis dahin ausblenden bzw. als „ohne Wirkung“ kennzeichnen.
- **Geprüft:** grep `auto_submit_inactive|inactiv` in `src/` (nur die genannten Stellen), `expire_due` gelesen.

## RV2-06 · mittel · `privacy.backup_max_age_days` verspricht Lösch-Merker, die es nicht gibt (RT-41, E-92/E-151)
- **Doku:** `docs/EINSTELLUNGEN.md:259,273` „So that deleted people do not reappear after a restore, Course Captain remembers deletions this long plus 30 days.“
- **Code:** Das Feld `src/Settings/SettingsSchema.php:592` wird nirgends gelesen, außer für eine Warnung im Formular (`src/Admin/SettingsScreen.php:885-886`). Es gibt keine Tombstone-Tabelle und keinen Tombstone-Code (grep `tombstone` in `src/` ist leer). `SiteIdentity` führt nur eine Epoche, keine Löschliste (`src/Kernel/SiteIdentity.php:29-34`).
- **Problem:** Der Hilfetext in Oberfläche und Handbuch beschreibt eine Datenschutz-Schutzfunktion als vorhanden. Laut `TODO-WETTBEWERBSANALYSE.md:331` (R1-23) und `docs/r1/gate/R1-GATE-protokoll-entwurf.md` C-5 ist sie aber offen.
- **Fix:** Hilfetext auf „wirkt erst mit Lösch-Tombstones (offen, E-92)“ ändern oder das Feld bis zur Umsetzung ausblenden.
- **Geprüft:** grep auf Feldnamen und `tombstone` in `src/`.

## RV2-07 · mittel · Validator-Regeln aus R0-22 fehlen, obwohl die Ziel-Tasks abgehakt sind
- **Doku:** `docs/r1/R1-26-nachweis.md:40` A-3: „Medien-/Rechte-Regeln VAL-100…114, Barrierefreiheit VAL-140…145, Zertifikat VAL-130…137, Drip/Erreichbarkeit VAL-122…126, 128 … Regeln folgen mit diesen Aufgaben“ (R1-27/R1-34/R1-44/R1-46). Diese Tasks sind erledigt: `TODO-WETTBEWERBSANALYSE.md:351,386,435,443`. `docs/user/autoren.md:124` „Weitere Regelgruppen … folgen mit R1-27/R1-34/R1-44/R1-46“.
- **Code:** Diese Spezifikations-IDs kommen in `src/` nicht vor (Abgleich `grep -o VAL-…` in `src/` gegen `docs/r0/R0-22-kursvalidierung-publish.md`): u. a. VAL-106…114 (z. B. VAL-112 „always_load lädt ohne Einwilligung“, VAL-108 MIME-Allowlist), VAL-122…126, 128, VAL-130…137 (Zertifikatsregeln), VAL-143, 145, dazu VAL-005/007/009–012, 030–032, 034–039 und weitere (insgesamt 72 von 135 IDs). Kein Nachweis von R1-27/34/44/46 nennt diese Regeln.
- **Problem:** Die Weitergabe der Regeln ist versandet. Kurse mit Zertifikat ohne Nachweisprüfung (VAL-130/132) oder mit Fremdvideo ohne Einwilligung (VAL-112) laufen ohne Blocker bzw. Warnung durch die Veröffentlichung.
- **Fix:** Fehlende Regeln als eigene Task anlegen (mindestens VAL-108, 112, 130–137) oder in R0-22 als verschoben/R4 kennzeichnen und die abgehakten Tasks mit dem Vermerk versehen.
- **Geprüft:** `comm` der VAL-ID-Mengen, grep der Nachweise R1-27/34/44/46.

## RV2-08 · mittel · E-98/E-231 (Basisbericht) nur teilweise umgesetzt: kein Gruppenfilter, keine Bestehensquote je Prüfung
- **Entscheidung:** `docs/r0/ENTSCHEIDUNGEN.md:581` E-98 „Kursfortschritt je Lernendem, **Bestehensquote je Prüfung**, CSV-Export“; `:835` E-231 „Nur ein Gruppenfilter im Basisbericht“; Vertrag `docs/r0/R0-19-api-erweiterungsvertraege.md:214` R-43 Parameter `group?`, `format?`; Test GRP-020 (`docs/r0/R0-29-gruppen-zertifikate-editionen.md:284`).
- **Code:** `src/Learner/LearnerRoutes.php:105-108` `GET /reports/courses/{course}` ohne Parameter, `src/Progress/CourseReport.php:77` `rows( Actor $viewer, int $course_id )`: keine Gruppe als Filter (nur der Trainer-Scope B-3), keine Prüfungs- oder Bestehensdaten. grep `pass_rate|Bestehensquote` in `src/` ist leer.
- **Problem:** `docs/r1/R1-35-nachweis.md:63` A-5 verschiebt den Gruppenfilter, weil der Basisbericht „noch nicht existiert (R1-12-Folge)“. Den Bericht gibt es inzwischen, die Teilaufgabe wurde aber nie nachgeholt, und R1-35 ist abgehakt (`TODO-WETTBEWERBSANALYSE.md:391`).
- **Fix:** Parameter `group` (Rollen mit #12, nie Besitzer) und Bestehensquote je Prüfung ergänzen oder E-98/E-231 als offen in der TODO führen.
- **Geprüft:** Route und CourseReport gelesen, grep.

## RV2-09 · mittel · E-173/E-174 (Migration während Prüfungen) nicht umgesetzt, die Ziel-Tasks sind trotzdem abgehakt
- **Doku:** `docs/r0/ENTSCHEIDUNGEN.md:722` E-173 „Frist = Ende des Wartungsfensters + 120 s, höchstens 30 min“; `:723` E-174 „WordPress-Auto-Updates während laufender `strict`-Prüfungen aufschieben, höchstens 24 h“; Übergabe in `docs/r1/R1-40-nachweis.md:82` O-3 → „R1-08/R1-20, R1-23“; `docs/user/release.md:113` „E-174 … noch nicht umgesetzt (R1-23)“.
- **Code:** Kein Filter `auto_update_plugin` in `src/` (grep leer). Keine Fristverlängerung nach Wartung in `src/Exam/` (grep `maintenance|E-173` leer). R1-08, R1-20 und R1-23 sind abgehakt (`TODO-WETTBEWERBSANALYSE.md:331` u. a.), und ihre Nachweise erwähnen E-173/E-174/MIG-015/MIG-027 nicht.
- **Problem:** Beschlossenes Verhalten fehlt. Die in R1-40 offen übergebenen Punkte sind beim Abhaken der Ziel-Tasks verloren gegangen. Für MIG-027 gibt es keinen Test.
- **Fix:** Umsetzen (Filter `auto_update_plugin` mit 24-h-Grenze, Fristverschiebung in `ExamSessions`) oder als offene Task in die TODO aufnehmen.
- **Geprüft:** grep in `src/`, `docs/r1/R1-08|R1-20|R1-23-nachweis.md`, `tests/` (MIG-027 nicht gefunden).

## RV2-10 · mittel · Gate-Protokoll meldet RBAC-001…097 als grün, 31 IDs sind aber weder getestet noch übergeben
- **Doku:** `docs/r1/gate/R1-GATE-protokoll-entwurf.md:66` C-1 „RBAC-001…097 … grün … technisch erfüllt“. Die Übergabeliste in `docs/r1/R1-03-nachweis.md:64-73` gibt u. a. RBAC-013…019, 069…071, 073, 075 an R1-14, RBAC-021…023, 027, 028 an R1-06/R1-11, RBAC-061 an R1-44 und RBAC-084/088 an R1-15/R1-17.
- **Code/Tests:** Ohne Fundstelle in `tests/`: RBAC-011, 014–019, 021–023, 027, 028, 031, 039–041, 043, 044, 046, 048, 061, 069–071, 073, 075, 078, 079, 084, 088, 093. Die Nachweise der Ziel-Tasks (`R1-14`, `R1-44`, `R1-15`, `R1-17`) erwähnen diese IDs nicht. RBAC-048/093 sind R3 und trotzdem in „001…097“ enthalten.
- **Problem:** Das Gate-Kriterium ist nicht belegt, und die Übergaben aus R1-03 sind nicht nachweisbar abgeschlossen.
- **Fix:** Tests mit ID-Kennung ergänzen oder einzelne Tests den IDs in den Nachweisen zuordnen. C-1 auf die belegte Menge einschränken.
- **Geprüft:** Schleife RBAC-001…097 gegen `grep -r tests/`, grep in den Nachweisen.

## RV2-11 · mittel · troubleshooting.md (Support-Runbook) beschreibt einen alten Stand
- **Doku → Code:**
  - `docs/user/troubleshooting.md:151` „Website-Härtung ist noch nicht gebaut (R1-45). Die Einstellungen `hardening.*` haben keine Wirkung.“ → `src/Security/Hardening.php` (Login-/Reset-Limit, Gerätecookie `:487`, CLI `:113`, Not-Aus `COURSE_CAPTAIN_HARDENING` `:142`).
  - `:89` „Systemstatus-Screen …, Health-Endpunkt `/health`, Diagnosepaket … geplant (R1-38)“ → `src/Ops/Monitor.php:91-112` (`/status`, `/health`, `/monitor`), `src/Ops/OpsScreen.php`, `src/Ops/Diagnostics.php`.
  - `:95` „CLI `wp course-captain cache flush`: geplant“, `:148` „Migrations-CLI geplant (R1-40)“, `:86` „Replay geplant“ → `src/Ops/OpsCommand.php:39` (`cache flush`, `outbox retry|discard`, `integrations replay`), `src/Ops/MigrateCommand.php:46`.
  - `:74` „`ccap_privacy_export_generate` reserviert, noch ohne Handler“ → Handler `src/Privacy/PrivacySettings.php:45-52`.
  - `:162` „`link_only` wird wie `always_load` behandelt“ → `src/Activity/ExternalMedia.php:197` (eigener Zweig `LINK_ONLY`).
  - `:164` „Die Einstellungen sind nicht über eine Oberfläche änderbar (R1-32)“ → `src/Admin/SettingsScreen.php`.
  - `:15`, `:23`, `:30` beschreiben R1-28 als Zukunft (R1-28 ist erledigt, `TODO…:` R1-28).
  - `:110` „Ist sie defekt, wird abgelehnt (`ccap_temporarily_unavailable`)“, siehe RV2-17.
- **Problem:** Der Support folgt Runbooks, die Werkzeuge verneinen, die es gibt (Härtung als Ursache von Aussperrungen wird ausgeschlossen). Das widerspricht `docs/user/README.md:3`: „beschreibt den tatsächlichen Stand des Codes“.
- **Fix:** troubleshooting §2–§8 gegen R1-28/32/38/40/45 und R2 aktualisieren. RB-SUP-8 mit Not-Aus (`COURSE_CAPTAIN_HARDENING`, `wp course-captain hardening disable`) neu schreiben.
- **Geprüft:** Jede genannte Datei bzw. Zeile im Code geöffnet.

## RV2-12 · mittel · admin.md: veraltete „geplant“-Angaben und innere Widersprüche
- **Doku → Code:**
  - `docs/user/admin.md:5` „Im Admin gibt es heute … *Courses*, *Modules*, *Lessons* und *Audit log* … alle anderen Funktionen noch ohne Bedienoberfläche“ → Screens `src/Admin/{SettingsScreen,GroupsScreen,CertificatesScreen,LearnersScreen,ImportScreen,QuestionsScreen,ExamsScreen,MailTextsScreen}.php`, `src/Ops/OpsScreen.php`.
  - `:29` „Tab Rollen & Rechte … geplant (R1-34)“ → `src/Admin/RoleSettings.php:42` und Filter `course_captain_settings_roles_tab`.
  - `:35` „Einstellungsseiten … geplant (R1-32); Import (R1-36) und WP-CLI (R1-28) ebenso. Heute gelten die Standardwerte.“ → `SettingsScreen`, `src/Settings/SettingsCommand.php:62`.
  - `:53` „noch ohne Wirkung: … alle Felder in `exams.*` …, `enrollment.*` (Einladungsfrist 30 Tage … fest)“ → `src/Settings/BusinessRules.php:65-66` (`exams.starts_per_hour`), `src/Access/GroupService.php:157` (`invite_valid_days`), `src/Admin/GroupsScreen.php:208` (`groups_enabled`).
  - `:122` „`assignment_submitted/returned/graded` … geplant (R1-46)“ → `src/Notification/NotificationService.php:202-217`.
  - Widerspruch: `:81` „Im **Systemstatus** (Course Captain › Systemstatus …) als Prüfung H-29a“ gegen `:149` „Eigener Systemstatus-Screen … geplant (R1-38)“.
- **Fix:** Alle Stand-Kästen entfernen oder neu schreiben, die Tabelle „tatsächlich ausgewertet“ aus `docs/EINSTELLUNGEN.md` ableiten.
- **Geprüft:** Dateien und Zeilen im Code geöffnet.

## RV2-13 · mittel · entwickler.md widerspricht API.md und dem Code (Routen, Connectoren, Konstanten, Authentifizierung)
- **Doku → Code:**
  - `docs/user/entwickler.md:58-60` §2.5 „Geplant (nicht vorhanden): R-01 `/status`, R-02…R-04 Importe, … R-31…R-37 Gruppen, R-38 FAQ, R-43…R-46 Berichte, R-48 Datenschutzanträge, R-50 `/monitor`, R-54…R-58 Aufgaben … WP-CLI“ → alle in `docs/api/routes.v1.json` und registriert (`src/Ops/Monitor.php:91-112`, `src/Import/ImportRoutes.php:45-81`, `src/Assignment/AssignmentRoutes.php:167`, `src/Learner/GroupOwnerRoutes.php:113`).
  - `:104` „In Free gibt es keine öffentlichen Ereignisse, Webhooks oder Connectoren.“ → Connector-Vertrag v1 `src/Connector/*`, `course_captain_register_connectors_v1` (`docs/API.md:180-181`).
  - `:125` „Geplant: `COURSE_CAPTAIN_SECRET_KEY`, `COURSE_CAPTAIN_DEBUG`, `COURSE_CAPTAIN_HARDENING`“ → `src/Ops/OpsStatus.php:328`, `src/Security/Hardening.php:142`. Ebenfalls in keinem Betreiber- oder Entwicklerdokument (nur in Changelog bzw. r0/r1): `COURSE_CAPTAIN_MONITOR_KEY` (`src/Ops/Monitor.php:39`, Header `X-CC-Monitor-Key`) und `COURSE_CAPTAIN_PRIVACY_JOURNAL_DIR` (`src/Kernel/SiteIdentity.php:293`).
  - `:12` „WordPress-Cookie mit `X-WP-Nonce` … oder Application Passwords“ gegen `docs/API.md:17` (nur Cookie + Nonce) und `docs/r0/ENTSCHEIDUNGEN.md:401` E-05 („Nur … Cookie und Nonce; Token-Auth erst, wenn ein App-Client beauftragt ist“).
  - `:3` „Die verbindliche API-Dokumentation … entsteht mit R1-28“: Sie ist entstanden.
- **Fix:** Seite auf Verweise nach `docs/API.md` reduzieren oder neu abgleichen. §6 Konstanten vervollständigen. Die Authentifizierung einheitlich nach E-05 beschreiben.
- **Geprüft:** Snapshot und Code gegen die Doku-Zeilen; grep der Konstanten in `docs/`.

## RV2-14 · mittel · installation.md: Assistent, Migrations-CLI und Haltemodus als „geplant“ geführt
- **Doku → Code:** `docs/user/installation.md:29` „Einrichtungsassistent: geplant (R1-32). Es gibt noch keinen Assistenten“ → `src/Admin/SetupWizard.php`. `:33` „WP-CLI-Befehl `wp course-captain migrate`: geplant“ → `src/Ops/MigrateCommand.php:46`. `:39` „Haltemodus nach Umzug oder Kopie der Site … geplant (R1-23)“ → `src/Kernel/SiteIdentity.php:20-34`, `src/Admin/IdentityNotice.php`, `src/Ops/IdentityCommand.php:33`. `:72` „Backup-, Restore- und Upgrade-Proben: geplant“ → `wp course-captain backup-check` (`src/Ops/OpsCommand.php:39`, `RestoreCheck`).
- **Fix:** Abschnitte 2–6 aktualisieren (zusammen mit RV2-01).
- **Geprüft:** Klassen und Kommandos im Code geöffnet.

## RV2-15 · niedrig · lernende.md und autoren.md verneinen gebaute Oberflächen, Notizen (R2-01) fehlen
- **Doku → Code:** `docs/user/lernende.md:5` „Fragen beantworten … in der Lektion sowie die Abgabe von Aufgaben sind geplant (R1-19/R1-20, R1-46)“ → `src/Learner/QuizView.php`, `src/Learner/AssignmentView.php`. `docs/user/autoren.md:5` „Fragen, Prüfungsregeln, Blueprints und Varianten haben noch keinen Editor … Paketimport (ebenfalls noch ohne Oberfläche)“ → `src/Admin/QuestionsScreen.php`, `ExamsScreen.php`, `ImportScreen.php`. `autoren.md:44` „`assignment` … Abgabe/Bewertung geplant (R1-46)“ → `src/Assignment/*`, `src/Admin/GradingArea.php`. Private Notizen (R2-01, `src/Learner/NotesView.php`, Routen `/me/notes`) kommen in keinem `docs/user/*`-Dokument für Lernende vor (grep „Notiz“ liefert nur eine Fundstelle in einem anderen Sinn, `autoren.md:26`).
- **Fix:** Stand-Kästen aktualisieren, Abschnitt „Notizen“ in lernende.md ergänzen.
- **Geprüft:** grep und Dateiliste `src/Learner`, `src/Admin`.

## RV2-16 · niedrig · docs/API.md: Routentabelle unvollständig, §6 „Geplant“ widerspricht dem eigenen Inhalt
- **Doku:** Die Tabelle `docs/API.md:22-90` enthält nicht `GET /course-templates`, `POST /course-templates/{key}` und `POST /courses/{id}/duplicate`, die alle in `docs/api/routes.v1.json` stehen. §6 `docs/API.md:216` „Geplant: `Idempotency-Key`-Header (CT-04)“ und `:219` „WP-CLI `wp course-captain …`“; zugleich beschreibt `docs/API.md:177` die Einstellungs-CLI und `:190` `POST /me/codes/redeem` mit „`Idempotency-Key` UUID Pflicht, sonst 428“.
- **Code:** `src/Admin/AuthoringRoutes.php:106-146` (die drei Routen), `src/Learner/CodeRedeemRoutes.php:295-301` (Header `Idempotency-Key`), WP-CLI-Kommandos in `src/Ops/OpsCommand.php:39`, `src/Settings/SettingsCommand.php:62`, `src/Import/ImportCommand.php:38`, `src/Ops/MigrateCommand.php:46`, `src/Ops/IdentityCommand.php:33`, `src/Security/Hardening.php:113`. Am Rande: `docs/API.md:177` nennt `settings list|get|set|export|import|reset`, der Code hat zusätzlich `retention` (`SettingsCommand.php:62`).
- **Fix:** Tabelle aus dem Snapshot neu erzeugen (am besten mit einem Test wie SettingsDocTest). In §6 die WP-CLI streichen und den Header nur noch als „allgemein, außer R-52“ geplant führen.
- **Geprüft:** Python-Diff Tabelle gegen Snapshot (drei Fehlstellen, keine Überzähligen).

## RV2-17 · niedrig · Ausfall des Zählerspeichers: `ccap_rate_limited` 503 statt dokumentiertem `ccap_temporarily_unavailable`, Zähler in Transients statt Tabelle
- **Doku:** `docs/user/troubleshooting.md:110` „Die Zähler liegen in der Tabelle `ccap_rate_limit`. Ist sie defekt, wird abgelehnt (`ccap_temporarily_unavailable`)“; `docs/API.md:190` (fail-closed `503 ccap_temporarily_unavailable`, `reason: limiter_unavailable`, E-46).
- **Code:** `src/Notification/MailTemplates.php:386-393` und `src/Settings/SettingsTransfer.php:374-383` zählen in Transients und werfen bei Speicherfehler `new CourseException( 'ccap_rate_limited', 'Rate limit storage unavailable.', 503 )`.
- **Fix:** Auf `RateLimiter::hit` umstellen bzw. `ccap_temporarily_unavailable` mit `reason: limiter_unavailable` werfen.
- **Geprüft:** Statuscode-Auswertung aller `CourseException('ccap_…', …, NNN)`; `ccap_rate_limited` kommt 2× mit 503 vor.

## RV2-18 · niedrig · E-385/E-386 sind entschieden, Code und TODO führen E4/E7 aber weiter als offen
- **Entscheidung:** `docs/r0/ENTSCHEIDUNGEN.md:974` E-385 „E4 EU-Profil externe Videos: **`click_to_load` als Vorschlag** im EU-Profil“ (Inhaberin 25.11.2026); `:975` E-386 „E7 Altersgrenze: **Ohne Standard**“.
- **Code/Doku:** `assets/data/country-profiles.json:51` `"privacy.external_media_mode": { "value": null, "legal": true, "open": "E4" }` (EU); `:17,30,43,56,66` `"open.age_limit": { … "open": "E7" }`; `src/Settings/CountryProfiles.php:29` „owner decision E4/E7“; `TODO-WETTBEWERBSANALYSE.md:937` „EU-Videowert **wartet auf Inhaber (E4)**“; `docs/r0/ENTSCHEIDUNGEN.md:1180` E-706 „P3 bleibt offen, solange E1, E4, E7 … ausstehen“.
- **Problem:** Der Assistent zeigt Betreibern „wartet auf Entscheidung“ an, obwohl die Entscheidung gefallen ist. Die Entscheidungsliste widerspricht sich selbst.
- **Fix:** EU-Profil auf `click_to_load` setzen. `open.age_limit` entfernen oder als „ohne Standard“ markieren. TODO SET-CC-07 und E-706 nachziehen.
- **Geprüft:** JSON mit Python ausgelesen, Zeilen in ENTSCHEIDUNGEN und TODO gelesen.

## RV2-19 · niedrig · release.md: veraltete Angaben zu Release-Werkzeugen
- **Doku:** `docs/user/release.md:58` „`release.yml`, `tools/release/` fehlen“; `:45` „Parallel in Arbeit: R1-28“.
- **Code:** `tools/release/` enthält `build-zip.php`, `build-zips.sh`, `check-zip.php`, `artifact-test.sh`, `php-min.sh`, `old-runtime-test.sh`. R1-28 ist erledigt.
- **Fix:** Status RC-041…048 neu bewerten, den Hinweis auf parallele Arbeit entfernen.
- **Geprüft:** `ls tools/release`.

---

**Anzahl:** 19 Befunde: 4 × hoch (RV2-01 bis RV2-04), 10 × mittel (RV2-05 bis RV2-14), 5 × niedrig (RV2-15 bis RV2-19).

**Übergreifendes Muster:** `docs/user/*` und `readme.txt` stehen auf dem Stand vom 16.11.2026, also vor R1-23 bis R1-46 und R2. Weitergaben zwischen Tasks („folgt mit R1-xx“) wurden beim Abhaken der Ziel-Tasks nicht geprüft (RV2-07 bis RV2-10). Ein Doku-Gate wie SettingsDocTest für `docs/API.md` und ein Check auf „geplant (R1-xx)“ bei erledigten Tasks würden beides auffangen.

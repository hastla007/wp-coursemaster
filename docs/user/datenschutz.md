# Datenschutzhinweise für Betreiber

Grundlage: R0-31 (Privacy-/Security-Defaults), R0-17 (Threat Model/DSFA), Nachweis R1-17. Geprüft gegen (Stand 08.12.2026, PB-RV2-02): `src/Privacy/{PrivacyService,RetentionService,RetentionPolicy,PrivacySettings,SelfService,DataExport}.php`, `src/Security/Hardening.php`, `src/Learner/ExamBufferPurge.php`, `assets/js/{exam-room,external-media}.js`, `src/Certificate/CertificateService.php` (Export/Löschung/Aufbewahrung), `src/Notification/*`, `src/Activity/ExternalMedia.php`, `src/Access/ProtectedStorage.php`, `src/Event/AuditLog.php`, `src/Kernel/UninstallManifest.php`.

Diese Hinweise ersetzen keine Rechtsberatung. Verantwortlich für die Verarbeitung ist der Betreiber der Website.

## 1. Was gespeichert wird

Alle Tabellen sind einer Klasse zugeordnet (vollständig, durch Test abgesichert):

| Klasse | Tabellen (`<präfix>ccap_…`) |
|---|---|
| **personenbezogen** | `exam_session`, `exam_session_question` (Prüfungsversuche, Antworten), `attempt`, `attempt_answer` (Lernantworten), `question_progress`, `activity_progress`, `course_progress` (Lernstand), `favorite`, `collection`, `collection_item`, `note` (private Lernnotizen mit vollem Text, nur für die Verfasserin bzw. den Verfasser sichtbar, R2-01), `group` (Besitzer), `seat` (Plätze, Einladungsadresse), `grant`, `grant_event` (Zugänge und Historie), `assignment_submission`, `assignment_file`, `assignment_grade` (Text-/Dateiabgaben mit Dateien, Rückmeldung und Bewertung), `certificate`, `audit_log`, `audit_identity` (Pseudonym-Zuordnung des Protokolls), `request_idempotency`, `course_staff`, `learner_lock`, `accommodation`, `notification`, `reset_journal` |
| **Inhalt** | Kursstruktur, Revisionen, Fragen und Antwortoptionen, Medienzuordnung, Prüfungsregeln, Blueprints, Varianten, Zugangsregeln, Overrides, Gruppenkurse, Source-Map |
| **System** | Leases, Migrationsschritte, Inbox/Outbox, Importprotokolle, Ratenzähler (nur Hashwerte), Zähler, Zertifikatsnummern |

Weitere Speicherorte:

| Ort | Inhalt | Personenbezug |
|---|---|---|
| Optionen `course_captain_*` | Einstellungen, Mailvorlagen, Zertifikatsvorlagen, Zustände von Cron/Mail/Cache | Absendername/-adresse und Mail-Fußzeile (Klasse `personal`, im Protokoll nur „geändert“) |
| User-Meta `ccap_notice_state`, `ccap_certificate_name_public` | ausgeblendete Admin-Hinweise; Freigabe des Namens für die Zertifikatsprüfung | ja |
| User-Option `course_captain_notification_prefs` | abbestellte Mailarten | ja |
| Zugang (`ccap_grant.meta.confirmations`) | Bestätigungen bei der Selbsteinschreibung (Zeitpunkt, Text, Textversion, Sprache; SET-CC-03/-17) | ja |
| Post-Meta `_ccap_*` | Activity, UIDs, Revisionsbezug, Schutzmarken | nein |
| `uploads/course-captain/protected-<geheim>/`, `packages-<geheim>/` (oder `COURSE_CAPTAIN_PRIVATE_DIR`) | geschützte Kursdateien, Importpakete | in der Regel nein (Inhalt) |
| Cookie `ccap_device` (HttpOnly, `SameSite=Lax`) | „bekanntes Gerät“ der Login-Härtung (E-242): Kontonummer, Ablaufzeit, HMAC-Signatur. Wird nach erfolgreicher Anmeldung gesetzt, solange die Login-Begrenzung aktiv und `hardening.known_device` an ist (Standard an); Laufzeit `hardening.known_device_days` (Standard 180 Tage). Auf einem bekannten Gerät sperren die IP-bezogenen Grenzen nicht | ja (Kontonummer) |
| Cookie `ccap_exam_purge` (`SameSite=Lax`, nicht HttpOnly) | Merker mit dem Wert `1`, beim Abmelden für höchstens 30 Tage gesetzt; ein kleines Skript löscht danach den Prüfungspuffer im Browser und den Merker selbst (PRIV-018) | nein |
| Browser: `localStorage`/`sessionStorage` `ccap_exam_<Versuch>` | Prüfungspuffer: noch nicht gesendete Prüfungsantworten bei Verbindungsabbruch; gelöscht nach dem Senden, am Ende des Versuchs und beim Abmelden | ja (Antworten, nur im Browser) |
| Browser: `localStorage` `ccap_external_media` | Wahl „Externe Medien von <Dienst> immer laden“ (nur mit `privacy.external_media_remember`) | nein |

Fragen- und Prüfungs-Token sind HMAC-signiert und werden nicht gespeichert. Einladungs- und Gruppenlinks werden nur als SHA-256-Hash gespeichert.

## 2. Export und Löschung (WordPress-Datenschutzwerkzeuge)

**Export** (Werkzeuge › Personenbezogene Daten exportieren, Eintrag „Course Captain“): Gruppen `cc-progress`, `cc-activity`, `cc-questions`, `cc-answers`, `cc-favorite`, `cc-collections`, `cc-exams`, `cc-grants`, `cc-enrollment-confirmations` (Bestätigungen bei der Selbsteinschreibung), `cc-seats`, `cc-notifications`, `cc-notification-prefs`, `cc-notes` (private Lernnotizen mit Text, nur im Export der Verfasserin bzw. des Verfassers), `cc-submissions`, `cc-certificates` (Snapshot-Daten) und `cc-invitations` (auch für Adressen ohne Konto). Es werden nur eigene Zeilen exportiert, ohne Hashes und Token.

**Löschung** (Werkzeuge › Personenbezogene Daten löschen bzw. Löschen des WordPress-Kontos):

- **gelöscht:** Lernstand, Lernantworten, Favoriten und Sammlungen, private Lernnotizen, Abgaben samt Dateien und Bewertungen, Prüfungsversuche samt Antworten, Zugänge samt Historie, Kursteam-Zuordnung, Lernsperren, Nachteilsausgleiche, Idempotenzschlüssel, Reset-Journal, Benachrichtigungen, **Zertifikate** (die Verifikation meldet danach „nicht gefunden“) und die Namensfreigabe; offene Einladungen der Adresse.
- **anonymisiert:** Plätze werden freigegeben (ohne Konto, Adresse und Token); Gruppen verlieren den Besitzer und bleiben bestehen.
- **behalten:** das Audit-Protokoll (Manipulationsschutz) und Kursinhalte. Die Löschung selbst wird mit einer pseudonymen Referenz protokolliert. Die Pseudonymisierung bestehender Protokolleinträge ist offen (Klärung R0-13 §4.4).
- Nicht gelöscht wird heute die User-Option `course_captain_notification_prefs` (Liste der abbestellten Mailarten); sie entfällt mit dem WordPress-Konto bzw. bei Deinstallation mit Datenlöschung.
- Option „Nachweise bei Löschung behalten (pseudonymisiert)“ (`keep_evidence_on_erasure`): noch nicht verfügbar (nicht im Einstellungsregister); Prüfungsversuche und Zertifikate werden bei der Löschung gelöscht.
- **Selbstauskunft:** Angemeldete Lernende stellen Export- oder Löschanträge selbst über den Shortcode `[ccap_privacy_request]` bzw. `POST /me/privacy-requests` (höchstens 5 Anträge je Tag; Personal-Konten können ihre eigene Löschung nicht beantragen). Bestätigt die Person den Antrag per Mail, gilt `privacy.auto_export_on_confirm` (Standard an: der Export wird im Hintergrund erstellt und der Link geht an die bestätigte Adresse) bzw. `privacy.auto_erase_on_confirm` (Standard aus: löscht das Konto, außer geschützte Personal-Konten). Der Export im Lernbereich (`DataExport`) liegt nach Fertigstellung 24 Stunden in der privaten Ablage und wird dann gelöscht (RT-36).

## 3. Aufbewahrung (stündlicher Lauf)

Alle Fristen stehen in `privacy.retention` (Einstellungen › Datenschutz, je Unterschlüssel änderbar, Filter `course_captain_retention_days` gewinnt). Die Tabelle nennt die Standardwerte; wirksam ist der eingestellte Wert.

| Daten | Unterschlüssel (Standard) | Regel |
|---|---|---|
| Lernantworten (`attempt`, `attempt_answer`), Rohantworten von Prüfungen (gegebene Antwort, Freitext, Selbsteinschätzung) sowie Abgaben samt Dateien | `raw_answers_years_after_course_end` (2 Jahre **nach Kursende** der Person; Antworten ohne Kursbezug ab Erstellung) | RT-04, RT-05, RT-45 |
| Prüfungsversuche (Ergebnis, Punkte); Versuche, auf denen ein Zertifikat beruht, so lange wie das Zertifikat | `exam_attempts_years` (10 Jahre nach Auswertung) | RT-06 |
| Zertifikate | `certificates_years` (10 Jahre nach der letzten Fassung) | RT-09 |
| beendete Zugänge (abgelaufen, widerrufen, fehlgeschlagen) samt Historie | `ended_grants_years` (10 Jahre) | RT-12 |
| pseudonymisierte Zugangshistorie gelöschter Konten | `grant_history_deleted_accounts_years` (10 Jahre) | RT-13 |
| Einladungsadresse und Token abgelaufener/entfernter Plätze | `invite_email_days_after_expiry` (30 Tage) | RT-15 |
| entfernte Plätze | `removed_seats_days` (365 Tage) | RT-17 |
| beendete Gruppen ohne aktive Zugänge | `closed_groups_years` (3 Jahre) | RT-18 |
| Lernstand inaktiver Personen ohne aktiven Zugang | `inactive_learning_data_years` (Standard aus) | RT-02 |
| aufgehobene Lernsperren | `lifted_locks_days` (30 Tage) | RT-22 |
| Audit-Protokoll | `audit_log_years` (4 Jahre) | RT-23 |
| Importprotokoll „unverändert“ / gesamt; Importpaket-Kopien | `import_unchanged_days` (14) / `import_log_days` (180 Tage); `import_keep_packages` (2), `import_package_days` (30 Tage) | RT-24…26 |
| Inbox, zugestellte / offene Outbox-Ereignisse | `inbox_days` (90 Tage), `outbox_event_days` (30 Tage → `dead`) | RT-27…29 |
| Benachrichtigungen (abgeschlossene) | `notification_log_days` (90 Tage) | RT-30 |
| zurückgehaltene Mails (`held`) | `held_mail_days` (30 Tage) | RT-31 |
| Fehler- / Debug-Protokolle | `error_log_days` (30) / `debug_file_days` (7 Tage) | RT-33/34 |
| Exportdateien der Selbstauskunft | 24 Stunden | RT-36 |
| Idempotenzschlüssel, Ratenzähler, Settings-Undo | nach Ablauf / 30 Tage | RT-39/40/42 |
| private Lernnotizen | bis die Person sie löscht oder gelöscht wird; Notizen nicht mehr vorhandener Konten entfernt der Lauf | RT-46 |

Jeder Lauf schreibt je Datenart einen Protokolleintrag `retention_applied` mit Anzahl, ohne IDs. Lernstand (`learning_progress`), Favoriten und Sammlungen bleiben bis zur Löschung der Person (feste Regel, außer RT-02).

> **Textvorschlag, ungeprüft – Rechtsprüfung ausstehend (NR1-01 J-15).** Course Captain schlägt unter Einstellungen › Datenschutz › Leitfaden einen Text für die Datenschutzerklärung vor (`PrivacyService::policy_html()`). Jede dort genannte Frist ist der aktuell wirksame Wert des eigenen Unterschlüssels von `privacy.retention` (inkl. Filter `course_captain_retention_days`): Lernantworten und Abgaben `raw_answers_years_after_course_end`, Prüfungsversuche `exam_attempts_years` (Versuche, auf denen ein Zertifikat beruht, so lange wie das Zertifikat), Zertifikate `certificates_years`, beendete Zugänge `ended_grants_years`, Audit-Protokoll `audit_log_years`, Benachrichtigungsprotokoll `notification_log_days`; ändern Sie eine Frist, ändert sich der Text mit. Weitere Abschnitte: private Lernnotizen, Abgaben, eigene Cookies und Browser-Speicher (Prüfungspuffer und `ccap_exam_purge` immer, `ccap_device` nur solange das bekannte Gerät tatsächlich gesetzt wird, mit der eingestellten Laufzeit; PB-RV2-02), externe Videos (Inhalt je nach `privacy.external_media_mode`: sofort laden, nach Klick/Einwilligung oder nur als Link) sowie – nur wenn Gruppen eingeschaltet sind oder schon eine Gruppe existiert – Einladungsadressen (`invite_email_days_after_expiry`) und Gruppen mit verantwortlicher Person, Platzzuweisung, freigegebenen Plätzen (`removed_seats_days`) und beendeten Gruppen (`closed_groups_years`). Der Text ist ein neutraler Vorschlag und ersetzt keine Rechtsprüfung; prüfen und ergänzen Sie ihn für Ihre Erklärung (E-880…E-882).

## 4. Externe Dienste und Übermittlungen

- Course Captain ruft **keine** externen Dienste auf und sendet keine Telemetrie. Updates kommen nur über WordPress.org.
- **Eingebettete Videos von fremden Hosts** (z. B. Videoplattformen), die Autoren als Video-Lektion eintragen: Im Modus `always_load` (Standard) lädt der Browser der Lernenden diese Inhalte sofort, und der Host erhält dabei IP-Adresse und Browserdaten. YouTube wird über `youtube-nocookie.com`, Vimeo mit `dnt=1` eingebettet. Im Modus `click_to_load` wird vor dem Klick nichts geladen: Lernende sehen Dienstname, Hinweis auf die Übertragung (mit Link zur Datenschutzerklärung von YouTube bzw. Vimeo) und den Knopf „Video laden“, der nur dieses Video lädt. Untertitel werden ebenfalls erst danach geladen. Ohne JavaScript erscheint nur ein Link „Video auf <Dienst> ansehen“. Ist ein Consent-Tool mit WP Consent API aktiv und die Kategorie (`privacy.consent_category`, Standard `marketing`) erteilt, lädt das Video ohne Klick. Mit `privacy.external_media_remember` (Standard an) können Lernende „Externe Medien von <Dienst> immer laden“ ankreuzen (nie vorangekreuzt); die Wahl liegt nur im Browser (`localStorage`, ohne Personenbezug) und lässt sich am geladenen Video mit „Externe Medien von <Dienst> nicht mehr automatisch laden“ zurücknehmen. Hosts auf der eigenen Domain gelten nicht als fremd (Allowlist über Filter `course_captain_trusted_media_hosts`).
- **Länderprofil EU** (SET-CC-07, E-385) schlägt für eingebettete Videos `click_to_load` vor. Der Vorschlag wird nur übernommen, wenn Sie ihn im Assistenten bzw. mit „Alle Vorschläge übernehmen“ ausdrücklich wählen; er ist als „ungeprüft“ gekennzeichnet (Rechtsprüfung NR1-01). Im Tab Datenschutz können Sie jederzeit auf `always_load` zurückstellen.
- **Mails** gehen über `wp_mail` an den vom Betreiber konfigurierten Versanddienst. Mails enthalten keine Punkte oder Quoten. Abmeldelinks sind HMAC-signiert.
- **Öffentliche Zertifikatsprüfung** zeigt nur Status, Kurs, Datum und – nach Freigabe durch die Person – den Namen; nie E-Mail, Konto-ID oder Punkte. Die Seite ist `noindex`.

## 5. Sicherheitsvoreinstellungen (Auszug, umgesetzt)

- Rechte werden serverseitig für jedes Objekt geprüft; fremde Objekte antworten wie nicht existierende.
- Antworten mit Personendaten werden nie öffentlich zwischengespeichert (`no-store`, `DONOTCACHEPAGE`).
- Geschützte Dateien werden nur über `/cc-file/<uid>/` nach Rechteprüfung ausgeliefert (`private, no-store`, `nosniff`, Sandbox außer PDF). Die Ablage ist per `.htaccess` gesperrt; für nginx ist eine eigene Regel nötig.
- Debug-Ausgaben enthalten keine Antworten oder Token. Ein eigenes Debug-Log gibt es noch nicht (R1-38).
- Website-Härtung (Login-/Reset-Limits, Header): geplant (R1-45).

## 6. Deinstallation

Standardmäßig bleiben alle Daten erhalten. Details in [installation.md](installation.md) §6.

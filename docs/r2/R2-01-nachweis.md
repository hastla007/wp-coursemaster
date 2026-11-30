# R2-01 · Private Lernnotizen – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r201`
**DoD (TODO R2-01):** Notizen pro Lektion, Suche, Export/Löschung, Rechte- und E2E-Tests. Gate D-2 (R0-12): eigener Testkatalog (positiv, negativ, Rechte, Export/Eraser, Migration); R2-06-Grenzen (Datenschutz/Lizenz).
**Quellen:** Konzept Kap. 27.1 („Persönliche Lernnotizen … Free“), 29.1; R0-11 BS-07 „Lernnotizen (R2-01)“ Stufe **F2** (Free, kein Pro-Recht); R0-12 LEARN-09; R0-07 (Fremd = 404, Objektbesitz, M-02 Lernzugang); R0-17 §5 (Datenminimierung, Export/Eraser), R0-31 §2.1 (RT-03 als Vorbild, neu RT-46); R0-19 §2.1/§3.1 (Fehlerformat, Pagination, No-Store); R0-37 (Schema-Upgrade, MIG-016); R0-15 (Barrierefreiheit). Beschlüsse E-396 (R2 startet), **E-397** (neu, Sichtbarkeit/Aufbewahrung/Grenzen). Clean Room (E-01): neu, ohne Fremdvorlage.

## 1. Entscheidung Datenschutz (E-397)

Notizen sind **privat per Voreinstellung**. Nur die verfassende Person liest, ändert, durchsucht und löscht sie. Administratoren, Kursmanager und Trainer/innen sehen in Course Captain weder Inhalt noch Anzahl: es gibt keine Verwaltungsroute, keinen Bericht, keinen Audit- oder Outbox-Eintrag; fremde Notiz-UIDs liefern `404 ccap_not_found` (auch für Administratoren). Der einzige Weg nach außen ist der Export personenbezogener Daten (Selbstbedienung bzw. WordPress-Exporter, Gruppe `cc-notes`). Aufbewahrung wie Favoriten (RT-03 → neu **RT-46**): bis die Person die Notiz löscht, bis zum Löschantrag (Eraser) oder bis zur Kontolöschung; kein Retention-Schritt (auch nicht RT-02). Der Hinweis steht in der Lektions-Oberfläche, auf „Meine Notizen“ und im Datenschutztext-Vorschlag.

## 2. Dateien

| Datei | Inhalt |
|---|---|
| `src/Learning/Notes.php` | Dienst: `create` (Lektion im Kurs und veröffentlicht, Lernzugang über `ContentGate::lesson()`, Grenzen unter `FOR UPDATE` gezählt), `update` (Besitz, CAS über `row_version`, optional `If-Match`), `delete`, `get`, `for_lesson` (ohne Zugangsprüfung: eigene Daten bleiben lesbar), `search` (Teiltext, `LIKE` mit `esc_like`, Kursfilter, Seiten), `count`, `present` (ohne `id`/`user_id`). Klartext: gültiges UTF-8, Steuerzeichen entfernt, CRLF → LF, getrimmt; 1…10 000 Zeichen; ≤ 50 je Lektion, ≤ 2 000 je Person; Rate-Limit `note_write` 300/Stunde |
| `src/Learning/NoteRoutes.php` | REST: `GET /me/notes` (`q`, `course`, `page`, `per_page` ≤ 50, `X-WP-Total`/`X-WP-TotalPages`), `GET/PUT/DELETE /me/notes/{uid}` (`ETag`, `If-Match`), `GET/POST /courses/{course}/lessons/{lesson}/notes`; Login Pflicht (401), Cookie-Anfragen zusätzlich `X-WP-Nonce` (WordPress-Kern), Person immer aus der Sitzung, `Cache-Control: private, no-store` |
| `src/Learner/NotesView.php` | Lernbereich ohne JS: Notizbereich je Lektion (Liste, „Notiz n bearbeiten oder löschen“ in `details`, neue Notiz), PRG mit der Lektions-Nonce; Seite `/<lernbereich>/notizen` (Alias `notes`) mit GET-Suche (`role="search"`, Ergebniszahl als `role="status"`), Lektionslink je Notiz, Löschen mit Nonce `ccap_notes`, Seitennavigation; Fallback „Notizen sind gerade nicht verfügbar“, solange die Tabelle fehlt |
| `tests/integration/NotesTest.php` | 12 Tests (Abschnitt 4) |
| `docs/r2/R2-01-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien**

| Datei | Änderung |
|---|---|
| `src/Storage/Schema.php` | `VERSION` 1.0.0 → **1.1.0**; Tabelle `ccap_note` (`uid`, `user_id`, `course_id`, `lesson_id`, `body text`, `row_version`, `created_at`, `updated_at`; Schlüssel `uid` unique, `user_lesson`, `user_updated`, `user_course`, `lesson_id`); in `personal_data_tables()`. Additiv, `COMPAT_MIN` bleibt 1.0.0; keine Fremdschlüssel (Bezug auf WP-Posts) |
| `src/Privacy/PrivacyService.php` | Klassifikation `personal`, `PERSON_COLUMNS` `ccap_note.user_id` → `delete`/`cc-notes`, Exportgruppe `cc-notes` (UID, Kurs, Lektion, voller Text, Zeiten), Eraser löscht die Notizen; Datenschutztext-Vorschlag um einen Absatz zu Notizen ergänzt |
| `src/Course/DeletionGuard.php` | Notizen schützen ihre Lektion vor endgültigem Löschen (wie Aktivitätsfortschritt) |
| `src/Learner/LessonView.php` | Notizbereich nach Aktivität/Fortschritt (nicht bei gesperrten oder zurückgehaltenen Lektionen); Aktionen `note_add`, `note_save`, `note_delete`; Statusmeldungen |
| `src/Learner/LearningArea.php` | Route `notizen`/`notes` (GET/POST), Abfragewerte `ccap_q`/`ccap_page`, Kopfzeilenlink „Meine Notizen“ (nur mit Notizen), Styles (logische Eigenschaften, 44 px Zielgröße) |
| `src/Kernel/Plugin.php` | `NoteRoutes::register()` |
| `docs/api/routes.v1.json`, `docs/API.md`, `docs/API-CHANGELOG.md` | Snapshot neu erzeugt, Routen und Changelog-Eintrag |
| `docs/r0/ENTSCHEIDUNGEN.md`, `docs/r0/R0-31-privacy-security-defaults.md` | E-397; Retention-Zeile RT-46 |
| `languages/*` | POT neu erzeugt, de_DE (du) und de_DE_formal (Sie) übersetzt, `.mo` neu |

## 3. Ergebnisse (30.11.2026, PHP 8.5, MariaDB, DB `ccap_test_r201`)

Integration **749 Tests / 27 584 Zusicherungen grün** (62 übersprungen, umgebungsbedingt wie bisher), davon `NotesTest` **12 / 194** · Unit **175 / 3 346** (2 übersprungen wie bisher) · phpcs 0 Fehler (bekannte Warnung `src/Settings/Settings.php`) · PHPStan 0 · Free-Guard 0 · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie). Routen-Snapshot mit `CCAP_UPDATE_SNAPSHOTS=1` neu geschrieben.

## 4. Testkatalog (`@group R2-01`, Gate D-2)

| Test | ID | Art | Inhalt |
|---|---|---|---|
| `test_NOTE_001_rest_crud` | NOTE-001 | positiv | POST 201 mit `no-store`; Text getrimmt, CRLF → LF, Steuerzeichen entfernt; Payload ohne `id`/`user_id`; Lektionsliste, Einzelabruf; PUT mit `If-Match "0"` → `row_version 1`, `ETag "1"`; veraltete Version 409 `ccap_version_conflict`; HTML bleibt Klartext; DELETE, danach 404 |
| `test_NOTE_002_validation_and_limits` | NOTE-002 | negativ | leer/nur Steuerzeichen 422 `empty`; 10 001 Zeichen 422 `too_long`, 10 000 Mehrbyte-Zeichen 201; `body` fehlt 400; Lektion eines anderen Kurses, unbekannte Lektion, unbekannter Kurs 404; Lesen außerhalb des Kurses 404; ungültige UID `rest_no_route`; 51. Notiz einer Lektion 422 `limit`, andere Lektion 201; Rate-Limit 429 `ccap_rate_limited` mit `bucket: note_write` |
| `test_NOTE_003_only_the_author_sees_a_note` | NOTE-003 | Rechte/IDOR | andere Lernende, Administrator und zugewiesene Trainerin: GET/PUT/DELETE fremder UID 404, eigene Liste und Suche leer, Lektionsseite und „Meine Notizen“ ohne den Text; Dienst-Aufruf als Admin 404; Gäste 401 `ccap_auth_required` auf allen Routen; Notiz unverändert |
| `test_NOTE_004_access_for_new_notes_only` | NOTE-004 | Rechte | ohne Grant 403; Drip-gesperrte Lektion 403 `ccap_content_locked`, gesperrte Seite ohne Notizbereich; nach Widerruf des Grants: neue Notiz 403, eigene Notizen lesbar, änderbar, löschbar |
| `test_NOTE_005_search` | NOTE-005 | positiv/negativ | kursübergreifend, neueste Änderung zuerst, ohne Groß-/Kleinschreibung, nur eigene; `%`/`_` wörtlich; Kursfilter, unbekannter Kurs 404; Seiten mit `X-WP-Total`/`X-WP-TotalPages`; `per_page` 51 → 400; Suchtext 1 bzw. 101 Zeichen → 422 `query_length` |
| `test_NOTE_006_lesson_panel_flow` | NOTE-006 | E2E (ohne JS), A11y | Lektionsseite ohne A11y-Befund (`A11yDom::document_problems`), benannter Bereich mit `h2`, Label und `aria-describedby` (Datenschutzhinweis, Grenze); falsche bzw. fremde Lektions-Nonce → `ccap_invalid_token`, nichts gespeichert; Hinzufügen → PRG `note_added`, Statusmeldung `role="status"`, `<script>` escaped; leer/zu lang mit eigener Meldung; Bearbeiten → `note_saved`, zweiter Tab mit alter Version → `ccap_version_conflict`; fremde Person löscht per Formular → `ccap_not_found`; Löschen → `note_deleted`; Kopfzeilenlink erst mit Notizen |
| `test_NOTE_007_notes_page_with_search` | NOTE-007 | E2E (ohne JS), A11y | „Meine Notizen“ ohne A11y-Befund, `h1`, Suchformular `role="search"` mit Label, Anzahl als Status, Lektionslink mit Anker, Escaping; Alias `notes`; Suche mit Treffermeldung, kein Treffer, zu kurz; Löschen ohne gültige Nonce abgelehnt, mit Nonce gelöscht, Suchtext bleibt erhalten; Seitennavigation „Seite 2 von 2“ |
| `test_NOTE_008_export_and_erasure` | NOTE-008 | Export/Eraser | WordPress-Exporter: Gruppe `cc-notes` mit UID, Lektion und vollem Text, nie fremde Notizen; Klassifikation/`PERSON_COLUMNS`/`personal_data_tables`; Eraser löscht nur die eigenen; Kontolöschung löscht die Notizen |
| `test_NOTE_009_retention_guard_and_uninstall` | NOTE-009 | Retention, Löschschutz, Deinstallation | Retention-Lauf löscht auch 25 Jahre alte Notizen nicht (RT-46); eine Notiz allein schützt eine kursfreie Lektion (`wp_delete_post(…, true)` abgelehnt); bestätigte Deinstallation entfernt `ccap_note` |
| `test_NOTE_010_migration_from_schema_1_0_0` | NOTE-010 | Migration | Schema 1.0.0 ohne `ccap_note` → Migration (Cron) `done`, `course_captain_db_version` = `1.1.0+…`, `COMPAT_MIN` gesetzt, Tabelle mit Eigentumskommentar und Schlüsseln, kein Drift, Bestandsdaten unverändert, danach schreibbar; zweiter Lauf ohne DDL |
| `test_NOTE_011_new_code_on_old_schema` | NOTE-011 (MIG-016) | Migration | Code 1.1.0 gegen Schema 1.0.0: Lektionsseite 200 mit Inhalt und Hinweis „nicht verfügbar“, „Meine Notizen“ 200, Formular → `ccap_temporarily_unavailable`, kein Kopfzeilenlink; REST-Schreibzugriff 503 `ccap_maintenance` bis zur Migration |
| `test_NOTE_012_policy_text` | NOTE-012 | Datenschutz | Datenschutztext-Vorschlag nennt die Notizen und wer sie lesen kann, ohne Links |

Gäste auf allen neuen Routen (401 im Fehlerformat, `no-store`) deckt zusätzlich CT-02/03 (`ApiContractTest`) ab; der Routen-Snapshot CT-01 ist aktualisiert.

## 5. R2-06-Grenzen (Lizenz und Datenschutz)

- **Lizenz:** Free (F2, R0-11 BS-07); kein Pro-Recht, keine Lizenzabfrage, `free-guard` 0 Befunde.
- **Datenschutz:** Datenminimierung (nur Text, Lektion, Kurs, Zeiten; kein Audit, keine Events, keine Mails); Export und Eraser vollständig (PRIV-001-Register, Klassifikation); Aufbewahrung RT-46; Deinstallation entfernt die Tabelle mit den übrigen; keine Weitergabe an Kurs-Export, Berichte oder Fortschritts-Reset.
- **Sicherheit:** Besitzprüfung im Dienst (nicht nur in der Route), UID statt laufender ID, fremd = 404, Nonce für alle Formulare, REST nur mit Login (Cookie + `X-WP-Nonce`), vorbereitete Abfragen und `esc_like`, Ausgabe immer `esc_html`/`esc_textarea`, keine Inhaltsfilter auf Notiztexten, Rate-Limit und Mengengrenzen gegen Speicherlast.

## 6. Bewusst nicht umgesetzt / offen

| Thema | Grund |
|---|---|
| Notizen in Lernkarten umwandeln | im Konzept „optional“ (Kap. 27.1, Z. 657); Folgeaufgabe, falls gewünscht |
| Modulschalter „Notizen aus“ (SET-CC-24) | würde einen neuen Registerschlüssel brauchen (R0-27); nicht Teil der DoD, bei Bedarf eigener Settings-Slice |
| Browser-E2E (Playwright, `tools/qa/e2e`) | die E2E-Abläufe laufen serverseitig als Integrationstests (NOTE-006/007) über dieselben Einstiegspunkte (`LearningArea::handle_post`/`page`); ein Live-Durchlauf im Browser kann mit dem nächsten E2E-Lauf ergänzt werden |
| Multisite-Suite | nicht gesondert gelaufen; die Tabelle ist wie alle Kern-Tabellen pro Site (`$wpdb->prefix`) |

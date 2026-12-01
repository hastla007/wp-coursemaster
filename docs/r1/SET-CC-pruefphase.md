# SET-CC-P1…P6 · Prüfphase Einstellungen und neue Funktionen – Schlussrunde

**Stand:** 30.11.2026 · **Branch:** `local/setp` (Basis 2834c9e, Stand PR #13) · **Bezug:** TODO-WETTBEWERBSANALYSE „Prüfphase Einstellungen und neue Funktionen“ (SET-CC-P1…P6), Entscheidungen E-700…E-706.

Die erste Runde (23.11.2026) steht in `docs/r1/SET-CC-pro-grenze-pruefung.md` (P1, P4, P6) und `docs/r1/SET-CC-a11y-ablaeufe.md` (P2, P5); ihre automatischen Prüfungen (`SettingsRegisterAuditTest`, `SettingsSecurityAuditTest`, `SettingsDockingPointsTest`, `SettingsFieldContractTest`, `SettingsFlowsTest`) laufen weiter und sind in dieser Runde grün. Diese Schlussrunde („einmal am Ende über alle neuen Funktionen“) prüft vor allem, was **nach** der ersten Runde dazukam: Aufbewahrungsfristen (SET-CC-02, Registerversion 4, E-245, RR-4), Rechtstext-Verweise (SET-CC-06), Länderprofile (SET-CC-07), Zertifikat-Vorgaben (SET-CC-08), dazu die offenen Punkte der ersten Runde. P3 wird hier zum ersten Mal geprüft.

**Vorgehen:** sechs getrennte Blickwinkel nacheinander. Je Rolle Code lesen und echte Prüfungen: Integrationstests, WP-CLI gegen eine frische Testinstallation (`wp course-captain settings …`, Datenbank `ccap_test_setp`, Präfix `ccapsetp_`), gerenderte Verwaltungsseiten (über die Integrations-Helfer und `A11yDom`), Browserläufe mit Playwright/Chromium (`tools/qa/e2e/live-flows.sh`, `settings-a11y.sh`, axe-core 4.10.2).

**Schweregrade:** blockierend (Freigabe unmöglich) · hoch (Datenverlust, Sicherheits- oder Rechtsrisiko ohne Umgehung) · mittel (falsches Verhalten mit Umgehung, irreführende Bestätigung) · gering (Bedienung, Text, Doku).

## Übersicht der Befunde

| ID | Schwere | Kurzbeschreibung | Status |
|---|---|---|---|
| P1-01 | hoch | Tab zurücksetzen umging die Risiko-Bestätigungen (u. a. RC-23 kürzere Aufbewahrung = Löschung); Bestätigungsseite behauptete „Versuche und Zertifikate nicht betroffen, 30 Tage rückgängig“; WP-CLI `reset <tab> --yes` ohne `--confirm` | behoben, `test_P1_01_tab_reset_shows_and_requires_its_risks` |
| P1-02 | mittel | WP-CLI `set <tab.feld> '<Teil-JSON>'` setzte nicht genannte Unterschlüssel still auf die Vorgabe | behoben, `test_P1_02_cli_partial_object_keeps_other_sub_keys` |
| P2-01 | gering | Editor-Kästen: Auswahl während des Neuzeichnens nach dem Speichern ging verloren (offen aus Runde 1) | behoben, Browserlauf `flow-author.js` |
| P3-01 | mittel | Öffentliche Prüfseite und Inhaber-Seiten der Zertifikate ohne Verweise auf Impressum/Datenschutz | behoben (Technik), `test_P3_01_certificate_pages_link_the_legal_texts`; Pflichtumfang: **Rechtsprüfung** |
| P3-02 | gering | Datumsangaben auf Zertifikat und Prüfseite in ISO-Form (`2027-01-01`), unabhängig von Länderprofil und Zertifikatssprache | **wartet auf Inhaber** (E-705) |
| P3-03 | gering | `de_AT`/`de_CH` nutzen die `de_DE`-Texte (Schweiz: „ß“ statt „ss“) | **wartet auf Inhaber** (E-705) |
| P3-04 | – | Rechtliche Werte der Länderprofile (Video, Gravatar, Sicherungsalter, Pseudonymisierung, Namensfreigabe) sind „ungeprüft“; AT/CH = DE | **Rechtsprüfung** (NR1-02) |
| P3-05 | – | EU-Wert externe Videos offen | ~~wartet auf Inhaber (E4)~~ **erledigt** (E-385: `click_to_load` als Vorschlag, `docs/r1/SET-CC-set-cc-e1-e7.md`); Wert bleibt **Rechtsprüfung** (NR1-02) |
| P3-06 | – | Altersgrenze/Einwilligung der Eltern ohne Einstellung | ~~wartet auf Inhaber (E7)~~ **erledigt** (E-386: `enrollment.min_age`, `docs/r1/SET-CC-set-cc-e1-e7.md`); Text bleibt **Rechtsprüfung** (NR1-02) |
| P3-07 | – | Zustimmung sofortiger Beginn/Widerruf ohne Einstellung | ~~wartet auf Inhaber (E1)~~ **erledigt** (E-383: `enrollment.withdrawal_consent`, `docs/r1/SET-CC-set-cc-e1-e7.md`); Text bleibt **Rechtsprüfung** (NR1-02) |
| P3-08 | – | USt auf E-Learning: keine Steuerlogik im Kern | **Rechtsprüfung**, Umsetzung im Add-on (SET-CC-19) |
| P3-09 | – | Aufbewahrungsfristen sind Vorschläge ohne Länderbezug | **Rechtsprüfung** (NR1-01) |
| P4-01 | mittel | Import-Vorschau: Risikotext ohne Werte – RC-23 nannte nicht, was gelöscht wird („löscht der nächste Lauf: .“) | behoben, `test_P4_01_import_preview_names_what_a_shorter_period_deletes` |
| P5-01 | gering | WP-CLI-Fehler nannte das falsche Feld (`certificates.language` statt `fixed_locale`), bei Objekten nur „invalid“ ohne Unterschlüssel; vertippter Unterschlüssel ergab still „unchanged“ | behoben, `test_P5_01_cli_error_names_the_wrong_field`, `test_P1_02_…` |
| P5-02 | gering | Bestätigung „Tab zurücksetzen“ zeigte ein Objekt als Liste aller 22 Werte unter der Beschriftung des ersten Unterschlüssels | behoben, `test_P1_01_…` |
| P5-03 | gering | Import-Vorschau zeigte geänderte Objekte als zwei vollständige JSON-Objekte | behoben, `test_P4_01_…` |
| P5-04 | gering | Handbuch `docs/EINSTELLUNGEN.md`: WP-CLI-Bestätigung der Datenlöschung noch `--confirm=<Name der Website>` (vor SET-CC-30) | behoben (Generator `tools/docs/settings-doc.php`, `SettingsDocTest`) |
| P5-05 | mittel | Tab „Datenschutz & Sicherheit“ scrollt bei 320 px seitlich (68 px): Vorschau-Tabelle der Aufbewahrung (SET-CC-02) ohne Scroll-Bereich (WCAG 1.4.10) | behoben, `test_P5_05_retention_preview_scrolls_in_its_own_region`, Browserlauf `settings-a11y.sh` 40/40 |
| P6 | – | keine neuen Befunde | siehe Prüfumfang |

Alle behobenen Befunde haben einen Test, der ohne die Korrektur fehlschlägt (vor dem Commit gegengeprüft).

## P1 · Einstellungen und Daten

**Prüfumfang:** `Settings` (Lesen, Speichern, Konflikt, Zurücksetzen, Rückgängig, Migration v1…v4 mit verschobenen Schlüsseln, Fremdschreiber), `SettingsTransfer` (Export/Import, Geheimnisse, persönliche Felder, `pro.*`), `SettingsCommand` (alle Befehle live gegen die Testinstallation), `CountryProfiles::apply()` (Vorher/Nachher, Fingerprint, Risiko- und Rechteprüfung, Audit), neue Registerfelder `general.legal_links`, `general.country_profile`, `certificates.*` (SET-CC-08), `privacy.retention` (SET-CC-02, E-245, RR-4). Laufende Audits aus Runde 1 grün (Register über alle Felder: Darstellung, keine toten Werte, Vorgaben, Rundlauf, Zurücksetzen, WP-CLI `get`).

### P1-01 · Zurücksetzen eines Tabs ohne Risiko-Bestätigung (hoch)

- **Fundstelle:** `src/Admin/SettingsScreen.php` `process_reset()`/`reset_page()`, `src/Settings/SettingsCommand.php` `reset()`, `src/Settings/Settings.php` `reset()`.
- **Nachstellung:** `wp course-captain settings set privacy.retention.exam_attempts_years 15 --reason="…"`, dann im Tab „Datenschutz & Sicherheit“ „Tab zurücksetzen …“. Die Bestätigungsseite listete die Änderung, nannte aber RC-23 nicht und sagte „Nicht betroffen: … Versuche und Zertifikate. Du kannst das 30 Tage lang rückgängig machen.“ Nach dem Zurücksetzen löscht der nächste stündliche Lauf Prüfungsversuche zwischen 10 und 15 Jahren endgültig; das Rückgängigmachen stellt nur die Einstellung wieder her. `wp course-captain settings reset privacy --yes` setzte ohne `--confirm` zurück, während `reset privacy.retention.exam_attempts_years` zu Recht `--confirm` verlangte. Gleiches gilt für RC-01 (Adressen zurück auf `lernen`/`kurs`) und RC-14 (Anmeldegrenze aus).
- **Behebung:** `Settings::reset_values()` liefert Vorher/Nachher eines Zurücksetzens; die Bestätigungsseite zeigt für jedes Risiko (`RiskRules::detect()`) Titel und Text des Risikodialogs (`data-ccap-risk`) und bei RC-23 den zutreffenden Satz „… Daten, die durch kürzere Aufbewahrungsfristen gelöscht wurden, lassen sich nicht wiederherstellen.“ Der Audit-Eintrag `settings_reset` trägt `confirmed_risks`. WP-CLI: `reset <tab> --yes` braucht bei Risiken `--confirm` (Exit 1, nichts geändert), Kontext `cli`. Der Dienst `Settings::reset()` bleibt ohne eigene Sperre (wie `save()`: Risiken bestätigen die Einstiegspunkte).
- **Test:** `SettingsPruefphaseTest::test_P1_01_tab_reset_shows_and_requires_its_risks` (Seite, A11yDom, CLI mit/ohne `--confirm`, Audit, Gegenprobe Tab ohne Risiko).

### P1-02 · Teil-JSON über WP-CLI setzte andere Unterschlüssel zurück (mittel)

- **Fundstelle:** `src/Settings/SettingsCommand.php` `set()`; Ursache `SettingsSchema::validate()` füllt fehlende Unterschlüssel eines Objekts mit der Vorgabe.
- **Nachstellung:** `settings set hardening.login_limits.account_ip 7`, dann `settings set hardening.login_limits '{"ip":4}'` → Ergebnis `{"ip":4,"account_ip":5,…}`; die 7 war ohne Hinweis weg. Bei `privacy.retention` griff wenigstens RC-23, bei `exams.feedback`, `learning.review_intervals`, `general.legal_links` nicht.
- **Behebung:** Ein Teilobjekt wird mit den aktuellen Werten zusammengeführt (wie die Unterschlüssel-Form `tab.feld.unter`). `reset <tab.feld>` setzt weiterhin alle Unterschlüssel auf die Vorgabe. Doku in `SettingsCommand` und `docs/EINSTELLUNGEN.md` (Generator).
- **Test:** `test_P1_02_cli_partial_object_keeps_other_sub_keys`.

**Geprüft ohne Befund:** Export/Import-Rundlauf der neuen Felder (Register-Audit), Ablehnung von `javascript:`, `//host` und `ftp:` in `legal_links`, Pflichtgrund E-245 bei CLI/Import/Rückgängig, RR-4-Reihenfolge, Sprachprüfung `fixed_locale` (nur installierte Sprachen), Migration v3→v4 (`advanced.error_log_days` → `privacy.retention`), Länderprofil: Anzeige schreibt nichts, nur `differs`-Zeilen, Fingerprint-Konflikt, Risikowerte und WordPress-Werte ohne `manage_options` übersprungen. Beobachtung (kein Befund): `CountryProfiles::apply()` speichert je Tab einzeln; ein Revisionskonflikt im zweiten Tab (nur bei gleichzeitigem Speichern) ließe den ersten gespeichert – jeder Tab hat dann seinen eigenen `settings_saved`-Eintrag mit `context = country_profile`, nachvollziehbar und einzeln rückgängig zu machen.

## P2 · Abläufe von Anfang bis Ende

**Prüfumfang:** `SettingsFlowsTest` (Runde 1: Grenzwerte, 0/leer/Maximum, Doppelklicks, Zeitzonen und Fristen über Mitternacht/Jahreswechsel) grün; neu: Zertifikat-Vorgaben SET-CC-08 (Standard-Gültigkeit nur ohne eigene Gültigkeit der Prüfregel, Hinweisfrist mindestens 1 Tag, Sprache „Website/Profil/fest“ mit Rückfall auf die Website-Sprache), Länderprofil mit Zeitzonenwechsel (Fristen bleiben UTC, Anzeige im Website-Kalender), Aufbewahrungslauf nach Zurücksetzen (siehe P1-01), Browserlauf `live-flows.sh` (Flows 1–3, mobil, A11Y) mit axe-core.

### P2-01 · Editor-Kästen während des Neuzeichnens bedienbar (gering, offen aus Runde 1)

- **Fundstelle:** `assets/js/editor-notices.js` (UI-F6).
- **Nachstellung:** Kurs im Block-Editor speichern und sofort im Kasten „Kursstruktur“ ein Modul wählen: die Antwort `ccap_editor_flash` ersetzt den Kasten und die Auswahl geht verloren (Runde 1, `SET-CC-a11y-ablaeufe.md` „Offen“).
- **Behebung:** Ab dem Speichern der Metaboxen bis zum Neuzeichnen sind die Kurs-Captain-Kästen `aria-busy="true"` und `inert`; danach wieder bedienbar, der Fokus kehrt zum Steuerelement zurück; bei Netzfehlern wird die Sperre ebenfalls aufgehoben.
- **Test:** `tools/qa/e2e/flow-author.js` (`save()` mit Metaboxen): ein `MutationObserver` muss den Zustand „busy + inert“ sehen, danach sind alle Kästen wieder bedienbar; Lauf `live-flows.sh` (Ergebnis unten).

**Beobachtung außerhalb der Einstellungen (kein Befund dieser Rolle):** `live-smoke.sh`/`live-flows.sh` scheitern im Schritt „exam started … 30 questions“ – auch auf dem unveränderten Stand (Gegenprobe mit zurückgestellten Änderungen). Ursache: Frage A3-010 der Referenz-Fixture hat den Rechtestatus `unknown` und wird seit 996af98 (24.11.2026, Zurückhalten fremder Inhalte mit ungeklärten Rechten, R0-10 §2.2) nicht ausgeliefert; die Prüfung zieht 29 statt 30 Fragen und gilt als „reduziert“ – gewolltes Verhalten, die Erwartung im Prüfskript ist veraltet. Als Folgeaufgabe gemeldet (Fixture-Rechte in `live-setup.php` freigeben oder Erwartung anpassen); Flow 1 (inkl. P2-01), Flow 3, A11Y-Kernseiten und Benchmark grün.

**Geprüft ohne Befund:** gleichzeitige Selbstanmeldungen (NFR-010, seit Runde 1 serialisiert), Zertifikat mit Standard-Gültigkeit über den Jahreswechsel (`site_date_after`, Runde-1-Test), Sprache „fest“ ohne installierte Sprache wird beim Speichern abgelehnt.

## P3 · Länder, Steuer und Recht

Diese Rolle legt nichts Rechtliches fest; sie kennzeichnet, was eine Rechtsprüfung oder eine Entscheidung der Inhaberin braucht, und behebt nur technische Lücken.

**Prüfumfang:** `assets/data/country-profiles.json` und `CountryProfiles` (fünf Profile, Vorschau, nichts still überschrieben, Formate Datum/Zeit/Wochenbeginn, Sprache mit Varianten-Rückfall `Locale::VARIANTS`), `LegalLinks` (Lernbereich-Fuß, Mail-Fuß und Platzhalter, Rückfall Datenschutzseite), alle öffentlichen Seiten ohne Theme (`CertificatePages::document()`), Datumsausgaben im Code (`wp_date`/`gmdate`), Aufbewahrungsfristen (Vorschau, Markierung „Rechtsprüfung“ in Oberfläche und WP-CLI), Suche nach Steuer-, Widerrufs-, Alters- und Einwilligungslogik im Kern (keine vorhanden).

### P3-01 · Zertifikatsseiten ohne Rechtstext-Verweise (mittel; Pflichtumfang: Rechtsprüfung)

- **Fundstelle:** `src/Certificate/CertificatePages.php` `document()` (eigenständige HTML-Seite ohne Theme).
- **Nachstellung:** Impressum und Datenschutz unter „Allgemein › Rechtstexte“ eintragen, dann `/<lernbereich>/zertifikate/pruefen/<token>` öffnen: weder Impressum noch Datenschutzerklärung erreichbar; die Seite ist öffentlich und zeigt bei Freigabe den Namen der Person. Gleiches für „Meine Zertifikate“ und die Zertifikatsansicht.
- **Behebung:** Die Seiten erhalten denselben Fuß wie der Lernbereich (`LearningArea::footer()`: nur gesetzte Verweise plus Erklärung zur Barrierefreiheit, `nav aria-label`), beim Drucken ausgeblendet (`ccap-noprint`). Ohne gesetzte Verweise bleibt die Seite wie bisher.
- **Test:** `test_P3_01_certificate_pages_link_the_legal_texts`.
- **Rechtsprüfung:** ob die Prüfseite ein Impressum braucht und welche Verweise Pflicht sind, entscheidet der Betreiber (NR1-02).

### P3-02 · Datumsformat auf Zertifikaten (gering) – wartet auf Inhaber

- **Fundstelle:** `CertificatePages::article()`/`verification_html()` (Ausstellungsdatum, „Gültig bis“, „widerrufen am“).
- **Befund:** Datumsangaben erscheinen als `2027-01-01`, auch wenn das Länderprofil „j. F Y“ setzt und das Zertifikat auf Deutsch ausgestellt ist. R0-29 §2.5 verlangt nur „Datum ohne Uhrzeit, Site-Zeitzone“; ISO ist international eindeutig, wirkt in einem deutschen Zertifikat aber fremd.
- **Empfehlung (E-705):** Für neue Zertifikate das Datum beim Ausstellen in der Zertifikatssprache als langes Datum in den Snapshot schreiben (gedruckte Werte bleiben unveränderlich), auf der Prüfseite zusätzlich ISO. Änderung des Datenvertrags → Inhaberin.

### P3-03 · Österreich und Schweiz nutzen die deutschen Texte (gering) – wartet auf Inhaber

- **Befund:** Für `de_AT`/`de_CH` gibt es keine eigenen Übersetzungen; der Varianten-Rückfall nimmt `de_DE`. In der Schweiz ist „ß“ unüblich (z. B. „Größe“, „schließen“); österreichische Begriffe (z. B. „Jänner“ kommt von WordPress, nicht vom Plugin) sind nicht betroffen.
- **Empfehlung (E-705):** `de_CH` als abgeleitete Datei (`ß` → `ss`) bei der nächsten Übersetzungsrunde erzeugen; bis dahin bewusst `de_DE`.

### P3-04…P3-09 · Rechtsfragen und offene Inhaberentscheidungen

| ID | Thema | Stand im Kern | Kennzeichnung |
|---|---|---|---|
| P3-04 | rechtlich gewichtige Profilwerte (`external_media_mode`, `show_avatars`, `backup_max_age_days`, `report_pseudonymize`, `holder_name_policy`); AT/CH übernehmen die DE-Werte | `legal: true`, `reviewed: false`, Oberfläche „ungeprüft – Rechtsprüfung nötig“, nur ausdrücklich übernommen | Rechtsprüfung (NR1-02); nach Prüfung `reviewed: true` in der Datei |
| P3-05 | EU-Wert externe Videos | seit E-385: `click_to_load` mit `legal: true`, nur ausdrücklich übernommen | Rechtsprüfung (NR1-02) |
| P3-06 | Altersgrenze / Einwilligung der Eltern | seit E-386: `enrollment.min_age` (leer = keine Grenze), Bestätigung bei der Selbsteinschreibung; `open.age_limit` bleibt `null` mit `open: operator` | Rechtsprüfung (NR1-02) |
| P3-07 | Zustimmung zum sofortigen Beginn / Widerrufsbelehrung | seit E-383: `enrollment.withdrawal_consent` (Standard aus) mit eigenem Text, gespeichert im Zugang, Datenschutz-Export; Kassentext im Add-on | Rechtsprüfung (NR1-02) |
| P3-08 | Umsatzsteuer auf E-Learning (Leistungsort, OSS, Kleinunternehmer) | keine Preis- oder Steuerlogik im Kern (geprüft per Codesuche) | Rechtsprüfung; gehört zu `pro.commerce.*` (SET-CC-19, Add-on) |
| P3-09 | Aufbewahrungsfristen | Vorschläge ohne Länderbezug, Markierung „Rechtsprüfung“ in Oberfläche/CLI | Rechtsprüfung (NR1-01) |

**Geprüft ohne Befund:** Profile schreiben nur nach ausdrücklicher Auswahl; Datum/Zeit/Wochenbeginn/Zeitzone werden geprüft (`sanitize_option`, Zeitzonenliste) und nur mit `manage_options` geändert; eine nicht installierte Sprache gilt als „nicht verfügbar“; alle Mail-/Lernbereich-Daten nutzen `wp_date` mit dem Format der Website; Rechtstext-Verweise nur `http(s)` mit Host.

## P4 · Sicherheit und Datenschutz

**Prüfumfang:** alle admin-post-Einstiege der Einstellungsflächen (Runde 1: 19 Aktionen in `SettingsSecurityAuditTest`; neu seitdem nur `ccap_country_profile_apply` – Nonce, `ccap_manage_settings`, WordPress-Werte nur mit `manage_options`, abgedeckt von `CountryProfilesTest`), Risikobestätigungen in allen Wegen (Speichern, Assistent, Import, Zurücksetzen, WP-CLI), Geheimnisse in Export/Protokoll/Log (Runde-1-Test grün), Deinstallations-Manifest gegen alle `course_captain_*`-Optionen der Testinstallation nach Länderprofil und Aufbewahrungslauf (alle erfasst), Ausgaben der Rechtstext-Verweise (`esc_url`, nur `http(s)`), öffentliche Prüfseite (keine neuen Daten durch P3-01).

### P4-01 · Import-Vorschau: Risikotext ohne Folgen (mittel)

- **Fundstelle:** `src/Admin/SettingsBackup.php` (Vorschau je Tab: `RiskDialog::text( $code, array(), array() )`).
- **Nachstellung:** Aufbewahrung „Prüfungsversuche“ auf 15 Jahre (mit Grund), dann eine ältere Sicherung mit 10 Jahren unter „Einstellungen sichern“ hochladen. Das Bestätigungskästchen „Fristen verkürzen“ erklärte: „… Mit den neuen Werten löscht der nächste Lauf: . …“ – die Liste der betroffenen Fristen und Mengen war leer, weil der Text ohne Vorher/Nachher gebaut wurde (bei RC-01 entsprechend „Neue Adresse: …//“).
- **Behebung:** Der Risikotext bekommt die aktuellen Werte und den Importwert des Feldes (persönliche Felder ohne Klartext: aktuelle Werte).
- **Test:** `test_P4_01_import_preview_names_what_a_shorter_period_deletes`.

**Geprüft ohne Befund:** Filter `course_captain_country_profiles` kann keine geheimen, persönlichen, nicht exportierbaren Felder und nicht `delete_data_on_uninstall` vorschlagen; Risikowerte werden nie aus dem Profil übernommen; der Rückgängig-Weg verlangt bei verlängerten Fristen einen Grund (E-245).

## P5 · Bedienung, Sprache und Barrierefreiheit

**Prüfumfang:** Feldvertrag (Hilfetext und Fehlermeldung an jedem Feld, Runde 1, grün inkl. der neuen Felder), Bestätigungsseiten (Zurücksetzen, Import-Vorschau) mit `A11yDom`, WP-CLI-Meldungen live, Handbuch `docs/EINSTELLUNGEN.md`, Übersetzung: alle msgids des aktuellen Quelltexts in `de_DE` und `de_DE_formal` vorhanden und gefüllt (POT aus dem Arbeitsbaum erzeugt und verglichen: 0 fehlend), `check-address` (du/Sie) 0 Befunde; Browserlauf `settings-a11y.sh` (alle Tabs, Fehlerzustände, Assistent, Mailtexte, Sperren, Sicherung, Protokoll, Lernbereich mobil; axe-core).

### P5-01 · WP-CLI-Fehlermeldungen (gering)

- **Fundstelle:** `SettingsCommand::set()`.
- **Nachstellung:** `settings set certificates.language fixed` → „certificates.language: locale.“ (der Fehler liegt an `fixed_locale`); `settings set general.legal_links.terms "javascript:…"` → „general.legal_links: invalid.“; `settings set hardening.login_limits '{"ip_fails":3}'` → „Success: unchanged.“
- **Behebung:** Meldung nennt das tatsächlich fehlerhafte Feld bzw. den Unterschlüssel mit seiner Regel (`general.legal_links.terms: url.`), Hinweis bei `locale`; unbekannte Unterschlüssel → `ccap_invalid_param` mit Liste der bekannten.
- **Test:** `test_P5_01_cli_error_names_the_wrong_field`, `test_P1_02_…`.

### P5-02 · Zurücksetzen-Bestätigung zeigt Objekte unlesbar (gering)

- **Nachstellung:** wie P1-01: „Protokoll des Plugins: 4, 10, 180, 14, 2, … → 4, 10, …“ (22 Werte ohne Namen unter der Beschriftung des ersten Unterschlüssels).
- **Behebung:** Objekte, die als mehrere Felder dargestellt werden, erscheinen je geändertem Unterschlüssel mit dessen Beschriftung („Prüfungsversuche: 15 … → 10 …“); die Zahl im Satz „Diese %d Einstellungen …“ zählt die Zeilen.
- **Test:** `test_P1_01_…`.

### P5-03 · Import-Vorschau zeigt ganze Objekte (gering)

- **Behebung:** nur geänderte Unterschlüssel (`retention.exam_attempts_years: 15 → 10`). **Test:** `test_P4_01_…`.

### P5-04 · Handbuch nannte die alte CLI-Bestätigung der Datenlöschung (gering)

- **Fundstelle:** `tools/docs/settings-doc.php` → `docs/EINSTELLUNGEN.md`, Abschnitt WP-CLI: `--confirm=<Name der Website>` (vor SET-CC-30).
- **Behebung:** `--confirm=LÖSCHEN` (oder `LOESCHEN`/`DELETE`), dazu Tab-Zurücksetzen mit `--confirm` (P1-01) und Teilobjekte (P1-02); Datei neu erzeugt, `SettingsDocTest` grün.

### P5-05 · Aufbewahrungs-Vorschau sprengt die Breite (mittel)

- **Fundstelle:** `src/Admin/RetentionPreview.php` `table()` (seit SET-CC-02, nach der ersten Runde).
- **Nachstellung:** Browserlauf `tools/qa/e2e/settings-a11y.sh`: „FAIL settings tab privacy: horizontal scrolling at 320 px: 68 px“ (39/40); Ursache die vierspaltige Tabelle `ccap-retention-preview` (378 px breit).
- **Behebung:** Tabelle im benannten, fokussierbaren Scroll-Bereich `AdminUi::scroll_table()` wie die übrigen breiten Tabellen (Runde 1); danach alle elf Tabs, die Zurücksetzen-Bestätigung und die Länderprofil-Vorschau bei 320 px ohne seitliches Scrollen, `settings-a11y.sh` 40/40.
- **Test:** `test_P5_05_retention_preview_scrolls_in_its_own_region` (Markup, A11yDom) und der Browserlauf.

**Hinweiszeilen ausblendbar (offen aus Runde 1):** geprüft über `SettingsDockingPointsTest` (Darstellung, Ausblenden je Person, Screenreader-Text); die Kernliste ist leer (S5), Zeilen registriert erst das Add-on – der Browserlauf mit echten Zeilen gehört zu captain-pro. Kein Befund.

**Neue Texte:** 1 msgid („Not affected: other tabs and settings of single courses and exams. You can undo the settings for 30 days; data deleted by shorter retention periods cannot be restored.“) in `de_DE` (du) und `de_DE_formal` (Sie), `.mo` neu erzeugt; WP-CLI-Ausgaben sind wie bisher englisch. `.pot` erzeugt der Koordinator neu.

## P6 · Free/Pro-Grenze, Verträge und Betrieb

**Prüfumfang:** Free-Guard G-1…G-15 über den ganzen Kern (0 Treffer), Hinweiszeilen/Andockpunkt unverändert (Runde-1-Tests grün), Länderprofile und Rechtstexte ohne Lizenz- oder Rechteschlüssel, Filter `course_captain_country_profiles`/`course_captain_retention_days` in `docs/API.md` und `hooks.v1.json` (ApiContractTest grün), keine neuen Hooks/REST-Routen/Audit-Aktionen in dieser Runde, Mindestplattform (Plugin-Kopf, `readme.txt`, `composer.json` und CI-Matrix einheitlich PHP 8.5, WordPress 7.0; 8.6 experimentell), Leistung (`Settings::get` ≈ 0,04 ms je Aufruf in der Testinstallation, Länderprofil-Datei nur auf den Einstellungsseiten gelesen, Fuß der Zertifikatsseiten ohne zusätzliche Abfragen außer der gecachten Option und ggf. einer Seite), Aktualisierung v1/v2/v3 → v4 (Runde-1-Test und `SettingsRetentionTest`), Mehrseiten-Installation (Multisite-Suite).

**Ergebnis:** keine neuen Befunde.

## Gates und Läufe (30.11.2026, PHP 8.5.13, MariaDB, DB `ccap_test_setp`/`ccap_test_setp_ms`)

- `phpcs -q`: 0 Fehler, 0 Warnungen · `phpstan analyse` (Level 8): keine Fehler · Unit: 288 Tests, 3 867 Zusicherungen, grün (2 übersprungen).
- Integration einfach: 914 Tests, 31 445 Zusicherungen, grün (63 übersprungen: WooCommerce/Mehrprozess ohne Umgebung) · Integration Multisite: 929 Tests, 27 864 Zusicherungen, grün (63 übersprungen).
- Neue Tests: `tests/integration/SettingsPruefphaseTest.php` (6 Tests, 56 Zusicherungen); jeder Test schlägt ohne seine Korrektur fehl (gegengeprüft mit zurückgestellten Änderungen).
- `free-guard`: Selbsttest OK, 0 Befunde · `textdomain-lint`: 0 · `check-address`: 0 (de_DE „du“, de_DE_formal „Sie“, je 3 487 Übersetzungen) · `settings-doc.php --check`: aktuell · POT neu erzeugt (wie CI J-03).
- Browser (Chromium, Playwright, axe-core 4.10.2): `settings-a11y.sh` erst 39/40 (P5-05), nach der Korrektur **40/40**; `live-flows.sh`: Flow 1 Autorin (mit der neuen P2-01-Prüfung) OK, Flow 3 Gruppe OK, A11Y-Kernseiten OK, Benchmark OK; Flow 2 scheitert am vorbestehenden Prüfskript-Problem „30 questions“ (siehe P2, auch ohne diese Änderungen).
- WP-CLI live gegen die Testinstallation: `settings list|get|set|reset|retention`, Rechtstext-URLs, Datenlöschung ohne Wort, Aufbewahrung mit/ohne Grund, Teilobjekte, Tab-Zurücksetzen mit/ohne `--confirm`.
- CI läuft erst mit dem PR; bis dahin tragen die TODO-Zeilen „CI ausstehend“.

**Commits:** 0352cd7 (P2-01), 79fb57c (P3-01), d082bae (P1-01, P1-02, P4-01, P5-01…P5-05), Doku-Commit mit diesem Nachweis.

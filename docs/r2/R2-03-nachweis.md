# R2-03 · Kursvorlagen und neutrale Demos – Nachweis

**Stand:** 30.11.2026 · **Branch:** `local/r203`
**DoD (TODO R2-03):** Duplikation, Starter-Templates, kein Fremd-/Fachcontent, Importtests.
**Quellen:** Konzept Kap. 27.1 („Kursvorlagen und Demokurse“), Kap. 26 (Ausschluss Fachmodule), Kap. 29.1; E-16 (Kurs-FAQ-Mechanik R1, Starttexte R2-03), E-102 (leeres Kursgerüst R1, Demo-Kurse R2-03), E-396 (R2 startet); R0-11 BS-24/BS-29, A-05, N-10; R0-12 D-2 (eigener Katalog positiv/negativ/Rechte/Export-Eraser/Migration); R0-07 M-03, M-06, M-07; R0-10 §1 (Paketformat `cc-package`), §1.3 (`editorial_status`), §2.2 (fremde Inhalte); R0-22 (Veröffentlichungsprüfung); R0-23 (Revisionen); R0-05 GM-189; R1-05 (Modul-/Lektionsduplikat, `_ccap_copied_from_uid`). Neue Festlegungen **E-410**, **E-411** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R2-03“). Clean Room (E-01): neu, ohne LB-Vorbild.

## 1. Dateien

| Datei | Inhalt |
|---|---|
| `src/Course/CourseDuplicator.php` | Tiefe Kopie eines Kurses als neuer Entwurf in einer Transaktion (E-410): Kurs, Module, Lektionen, Kurs-FAQ als neue Beiträge (Status von Modulen/Lektionen bleibt, Kurs `draft`, Titel „(copy)“, Autor = handelnde Person), neue UIDs/Activity-UIDs, `_ccap_copied_from_uid` an jeder Kopie; Struktur mit Reihenfolge, Pflicht und Voraussetzungen (`completed_module`/`completed_activity`/`passed_exam` auf die Kopien umgehängt); Activity-Definitionen (Prüfungs-Activity `rule_uid` → Regel der Kopie); Pools und Inline-Fragen als Verweise; Medienverknüpfungen; Zugangsregeln (frei/Drip/Probezugang); Bundle-Beziehungen (über `CourseRelations::add`, Ablehnungen in `skipped`); Kurs-Meta `_ccap_settings`, `_ccap_language`, `_ccap_listing`, `_ccap_seo_index`, `_ccap_rights` (ohne Importmarker), `_thumbnail_id`; Prüfungsregeln (Entwurf/veröffentlicht) als Entwürfe mit Blueprint und Bestehensteilen auf den Modulkopien, `resolved` entfernt; feste Varianten als Entwürfe. Rechte M-03 + `ccap_edit_courses`; fremde Quelle → `ccap_duplicate_foreign` (409). Audit `course_duplicated` |
| `src/Course/CourseTemplates.php` | Drei neutrale Vorlagen als `cc-package`-Datensätze in der Website-Sprache, Katalog (Titel, Beschreibung, Anzahl Module/Lektionen/Fragen/Karteikarten, Prüfung), fünf Kurs-FAQ-Starttexte; `install()` = Paket schreiben (eigene Quelle `cctpl-<vorlage>-<8 hex>`, Installations-UUID) → `upload` → `validate` → `preview` (nur `create` erlaubt, sonst Verwerfen und `ccap_template_invalid`) → bei `dry_run` Verwerfen, sonst `approve` → `run` → FAQ über `StarterContent::seed()` → Audit `course_created_from_template` |
| `src/Admin/TemplatesScreen.php` | Seite „Kursvorlagen“ (Cap `ccap_import_content`) mit je einer Karte pro Vorlage, Schaltflächen „Kurs anlegen“ und „Nur prüfen“ (admin-post `ccap_course_template`, Nonce), Hinweise mit `role=status`/`alert`; nach dem Anlegen Weiterleitung in den Editor des neuen Entwurfs |
| `tests/integration/CourseTemplatesTest.php` | 7 Tests (Abschnitt 3) |
| `docs/r2/R2-03-nachweis.md` | dieser Nachweis |

**Geänderte gemeinsame Dateien**

| Datei | Änderung |
|---|---|
| `src/Import/ImportRunner.php` | E-411: Kursdatensatz mit `editorial_status` draft/review/approved → Item-Log `{"draft":true}`; Phase `courses` überspringt Validator und Veröffentlichung (Kurs bleibt Entwurf ohne Revision), Prüfungsregeln dieses Kurses bleiben Entwürfe; Statistik `draft_courses` |
| `src/Admin/AuthoringService.php`, `src/Admin/AuthoringRoutes.php` | `duplicate_course()`; REST `POST /courses/{id}/duplicate`, `GET /course-templates`, `POST /course-templates/{key}` (`dry_run`) |
| `src/Admin/EditorScreens.php` | Zeilenaktion „Duplizieren“ an Kursen (nur mit Bearbeitungsrecht und `ccap_edit_courses`, `aria-label` mit Kurstitel), admin-post `ccap_duplicate_course` mit Nonce, Erfolgshinweise nach Duplikat und Vorlage |
| `src/Rest/RestContract.php` | Titel/Meldungen für `ccap_duplicate_foreign`, `ccap_template_invalid` |
| `src/Ops/AuditView.php` | Aktionen `course_duplicated`, `course_created_from_template` |
| `src/Kernel/Plugin.php` | `TemplatesScreen::register()` |
| `docs/api/routes.v1.json`, `docs/API-CHANGELOG.md` | Snapshot neu, Changelog-Eintrag |
| `languages/*` | `.pot` neu erzeugt; alle neuen Texte in `de_DE` (du) und `de_DE_formal` (Sie) übersetzt, `.mo` neu; `tools/i18n/check-address.php` ohne Befund |
| `docs/r0/ENTSCHEIDUNGEN.md` | E-410, E-411 |

Keine Schemaänderung, keine neue Option, kein neuer Meta-Schlüssel (`_ccap_copied_from_uid` existiert seit R1-05 und steht im Uninstall-Manifest).

## 2. Ergebnisse (30.11.2026)

phpcs 0 Fehler (eine vorbestehende Warnung `src/Settings/Settings.php:437`, nicht aus R2-03) · PHPStan 0 · Unit **175 / 3 312** (2 übersprungen, vorbestehend) · Integration **743 / 22 602**, grün (62 übersprungen: Multisite-/Gruppenausschlüsse wie zuvor) · Multisite **757 / 35 944** mit 3 Fehlschlägen in `MultisiteTest` (MS-005/014/015: Aktivierung schreibt `course_captain_installation_uuid`), **vorbestehend** – auf dem Ausgangscommit `d1a9773` identisch, `CourseTemplatesTest` inkl. `test_multisite_isolation` grün · Free-Guard 0 · Textdomain-Lint 0 · `check-address` 0 Befunde · `.pot` neu (3 138 msgids).

## 3. Tests (`@group R2-03`, Katalog nach R0-12 D-2)

| Test | Katalog | Inhalt |
|---|---|---|
| `test_duplicate_is_a_fresh_deep_copy` | positiv, Revision, Lernendendaten | Quellkurs mit zwei Modulen (Voraussetzung Modul 1 → 2), Text-/Quiz-/Prüfungslektion, Inline-Frage, Pool, veröffentlichter Prüfungsregel mit Teil auf Modul 2, fester Variante, Drip-Regel, FAQ, Einstellungs-/SEO-/Rechte-Meta; veröffentlicht, mit Grant, Fortschritt und Trainer-Zuweisung. Kopie: Entwurf „(copy)“, Autor = Akteur, neue UID, `copied_from_uid`; keine Kursrevision, kein Grant, keine Staff-Zuweisung, kein Kursfortschritt, keine Activity-Fortschritte; Quelle unverändert. Struktur mit neuen Modulen, Pflicht-Flags, umgehängter Voraussetzung; Lektionen mit Activity und neuer Activity-UID; Fragen geteilt (Inline und Pool, gleiche IDs); Prüfungsregel der Kopie Entwurf, Blueprint und Bestehensteil auf neuem Modul, Prüfungslektion zeigt auf die neue Regel-UID; Variante Entwurf; Drip-Regel auf neuem Modul; FAQ, SEO, Einstellungen, Rechte; Audit. **Veröffentlichungsprüfung (R0-22):** nach Veröffentlichen der Prüfung der Kopie 0 Blocker, Veröffentlichung erzeugt Revision 1 |
| `test_duplicate_rights_and_http` | Rechte, negativ | Autor dupliziert eigenen Kurs (Kopie gehört ihm); fremden Kurs (Admin, anderer Autor) nicht (403/404); Abonnent nicht; Modul-ID als Kurs → 404; Kursmanager darf fremde Kurse; REST 401 ohne Login, 403/404 fremd, 201 eigen; Zeilenaktion nur mit Recht und mit Nonce |
| `test_foreign_content_is_not_duplicated` | Rechte (R0-10 §2.2), negativ | Kurs aus fremdem Paket → `ccap_duplicate_foreign`, kein Audit; Reimport eines eigenen Exports gilt als eigen und lässt sich duplizieren |
| `test_templates_import_as_own_draft_courses` | positiv, Import, GM-189 | Je Vorlage: Trockenlauf plant nur `create`, Batch `discarded`, nichts geschrieben; Import: Batch `published`, `draft_courses` = Kurs, Kurs Entwurf ohne Revision, Autor = Akteur, Modul-/Lektionszahl wie Katalog, 5 veröffentlichte FAQ, alle Rechte-Einträge eigen; Prüfungsregel Entwurf (nur Prüfungsvorlage); nach Veröffentlichen der Prüfung 0 Validator-Blocker; Audit; zweite Anlage = zweiter, unabhängiger Kurs. Karteikartenvorlage: 6 Karten an den Karteikarten-Lektionen; Vorlagenkurs lässt sich duplizieren |
| `test_templates_are_neutral_and_translated` | Inhalt, i18n | Keine Links, Bilder, iframes, Skripte, Medien in den Vorlagen und FAQ; unbekannte Vorlage 404; Deutsch über die gebündelte Übersetzung („Kurs mit Abschlussprüfung“, „Neuer strukturierter Kurs“), danach wieder Englisch |
| `test_template_rights_rest_and_screen` | Rechte, negativ, UI | Autor ohne Import-/Veröffentlichungsrecht 403; Kursmanager darf; REST 401/403/200 (Katalog), Trockenlauf 200 ohne Kurs, unbekannt 404, Anlage 201; Seite mit drei Karten und Nonce, ohne Recht Hinweis; abgelaufener Nonce, „Nur prüfen“, „Kurs anlegen“, Autor `forbidden` |
| `test_multisite_isolation` | Multisite (`ms-required`) | Kurs der Hauptsite ist auf einer zweiten Site nicht duplizierbar (404), kein Audit |

**Export/Eraser:** Duplikat und Vorlagen schreiben keine Personendaten außer dem Autor des neuen Kurses (wie jede Kursanlage) und dem Audit-Akteur (pseudonymisiert, AuditIdentity); Lernendendaten werden nie kopiert (Test 1). Exporter und Eraser bleiben unverändert. **Migration:** keine Schemaänderung, keine neuen Optionen oder Meta-Schlüssel; der Importpfad ist für Pakete ohne `editorial_status` am Kurs unverändert (bestehende Import-Tests grün).

## 4. Festlegungen, Abweichungen und Annahmen

| Nr. | Thema | Festlegung |
|---|---|---|
| A-1 | Fragen geteilt oder kopiert | Geteilt (E-410): Fragen und Karteikarten sind Objekte der Fragenbank mit eigenen Revisionen (R0-06); Pools, Inline-Fragen und Varianten der Kopie verweisen auf dieselben Fragen, wie beim Modul-/Lektionsduplikat aus R1-05. Bearbeitungsrechte an Fragen folgen weiter M-07 (eine Frage in Pools fremder Kurse braucht `ccap_edit_others_courses`). Medien ebenfalls geteilt |
| A-2 | Status der Kopie | Kurs immer Entwurf ohne Revision (R0-23: Revisionen beginnen neu); Module/Lektionen behalten ihren Status, damit die Kopie ohne Nacharbeit dieselbe Veröffentlichungsprüfung besteht. Prüfungsregeln und Varianten werden Entwürfe und müssen vor dem Veröffentlichen erneut veröffentlicht/eingefroren werden |
| A-3 | Fremde Inhalte | Kurs-, Modul- oder Lektionsbeiträge aus einer fremden Quelle verhindern das Duplikat (E-410), weil die lokale Kopie die Auslieferungssperre nach R0-10 §2.2 verlöre. Fragen und Medien sind geteilt und behalten ihre Quelle und Sperre |
| A-4 | Einschreibeschalter, Staff | `_ccap_enrollment` (Live-Betriebswert) und Staff-Zuweisungen werden nicht kopiert; die Kopie gehört der handelnden Person |
| A-5 | Vorlagen über den Importer | E-411: Vorlagen laufen durch Validierung, Trockenlauf, Freigabe und Import und erscheinen in der Importhistorie („Template: …“). Dafür braucht es `ccap_import_content` und `ccap_publish_courses` (Kursmanager, Admin); Autoren nutzen Vorlagen über eine Kursmanagerin oder duplizieren einen vorhandenen Vorlagenkurs |
| A-6 | Kurs bleibt Entwurf | Importer-Erweiterung: `editorial_status` draft/review/approved am Kursdatensatz → kein Veröffentlichen (R0-10 §1.3 kennt das Feld für alle Datensätze; bisher nur bei Fragen ausgewertet) |
| A-7 | Inhalt der Vorlagen | Drei Strukturvorlagen statt fachlicher Vorlagen für Onboarding, Sprachen, IT, Weiterbildung (Konzept 27.1): diese wären Fachinhalt; die Strukturvorlagen passen für alle vier ohne Fachbezug. Texte beschreiben nur, was an die Stelle gehört; keine Links, keine Medien, kein Drittmaterial |
| A-8 | Bestehensgrenze | Prüfung der Vorlage „Kurs mit Abschlussprüfung“ ist ein Entwurf mit 50 % als Platzhalter; der Lektionstext fordert ausdrücklich zum Prüfen auf. Kein Code-Default (INV-C-132) |
| A-9 | FAQ-Starttexte | Fünf neutrale Einträge je Vorlagenkurs über den Starter-Seeder (GM-189, Schlüssel `tpl:<Kurs-UID>:faq-<n>`); `StarterContent::ITEMS` bleibt leer (keine websiteweiten Einträge). Der Seeder läuft im Kontext `admin`, weil die Anlage eine berechtigte Redaktionsaktion ist (REST-Aufruf eines Kursmanagers, kein Besucheraufruf). Bei gehaltener Sperre fehlen die FAQ (Ergebnis `faq = skipped_locked`) |
| A-10 | Sprache | Vorlagentexte in der Website-Sprache (Kurssprache LOC-001), nicht in der Profilsprache der handelnden Person |

## 5. Offene Punkte

| Nr. | Punkt | Ziel |
|---|---|---|
| O-1 | Lerntipps-Starttexte (E-16 nennt „Kurs-FAQ und Lerntipps“): der CPT `ccap_tip` hat noch keine Auslieferung; Starttexte folgen mit ihr | R2-04/R2-06 |
| O-2 | Setup-Assistent Schritt 6 (E-102) könnte statt des leeren Kursgerüsts eine Vorlage anbieten | R2-04 |
| O-3 | UX-Nachtest der neuen Flows (E-170) und Prüfung nach R2-06 (Lizenz-/Datenschutzgrenzen) | R2-05, R2-06 |
| O-4 | Optionale Wahl „Fragen kopieren statt teilen“ beim Duplikat | nach Bedarf (Produktentscheid) |

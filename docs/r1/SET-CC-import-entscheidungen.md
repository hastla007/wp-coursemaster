# Nachweis Import-Entscheidungen E-378…E-381 (Slice „import-entscheidungen“, Branch `r8-e` → `r10-e`)

Stand 01.12.2026, Basis c3012be (main nach PR #15), WIP aus `r8-e` (Basis 47e704f) zusammengeführt. TODO-Häkchen setzt die Koordination.

## E-378 · IMP-016 HTML-Filter-Warnung im Trockenlauf

- **Gebaut:** neuer Dienst `src/Import/ImportHtml.php`. `filter()` ist die bisherige Allowlist aus `ImportService::html()` (dorthin delegiert, Verhalten unverändert). `removed()` zählt je HTML-String, was diese Allowlist entfernt: `script`, `iframe`, `style`, sonstige `element`e, `event_handler` (`on*`), sonstige `attribute` (z. B. `style`) und `url` mit verbotenem Protokoll (`javascript:`, `data:`, `http:` …, Prüfung mit `wp_kses_bad_protocol` gegen `https`/`mailto`). `findings()` wendet das auf die HTML-Felder eines Datensatzes an (gleiche Feldwahl wie der Schreibpfad: Fragetext, Rückmeldungen, Antworten; Karten Vorder-/Rückseite/Erklärung; Kurs/Modul/Lektion `body_html` bzw. `description_html`).
- `ImportService::scan_unit()` hängt den Befund an jedes `create`/`update`/`conflict`-Objekt; der Dry-run schreibt je Objekt einen Befund **`IMP-V6.05`** (R0-38 §2.3: `warning`, Klasse `W`, `params{removed{art: n}, fields[JSON-Pointer]}`), nie den entfernten Inhalt. Warnungen zählen nicht zur Fehlerschwelle. `stats.dry_run.html_filtered` = Zahl der Objekte. Der Spool des Laufs trägt den Befund nicht.
- Meldung beim Lesen in Profilsprache: „The HTML filter removes parts of this object on import: 1 script, 2 event handlers …“ (`ImportHtml::summary()`, `_n()` je Art).
- **Importmaske:** Abschnitt „Content the HTML filter removes“ auf der Batch-Seite (bis 200 Objekte, Rest im Bericht).
- **Test:** `ImportCatalogGaps2Test::test_IMP_016_html_filter` (Befunde für Kurs, Lektion, Frage mit genauen Zählwerten und Feldern, kein Inhalt in `params`, Bericht-Meldung, Maske inkl. DOM-Check, Gegenprobe sauberes Paket ohne Befund). `ImportTest::test_object_errors_and_states` zählt jetzt nur Fehler und prüft die neue Warnung der Lektion mit `<script>`.

## E-379 · IMP-024 Aktivierung in einer Transaktion je Kurs

- **Gebaut (`ImportRunner`):** Phasen `plan → apply → (activating) archive → courses → loose_questions → blueprints → finalize`. Die getrennte Phase `questions` (E-50) entfällt. Geschriebene Fragen/Karten stehen im Objektprotokoll als `pending`.
- `course_chunk()`: in **einer** Transaktion je Kurs (Savepoint `ccap_import_course`) werden die `pending`/`held`-Fragen des Kurses (Pool eines seiner Module oder Inline-Quiz einer seiner Lektionen, gleiche Relation wie `Relations::courses_of_question()`) umgeschaltet, danach läuft der Validator (er sieht die neuen Fragen), dann Prüfungsregeln und Kursrevision. Blocker oder Fehler beim Veröffentlichen → Rollback auf den Savepoint, die Fragen bleiben alt und werden `held` (E-179), der Kurs wird zurückgestellt.
- `loose_questions`: Fragen ohne Kurs im Paket (z. B. reines Fragenpaket, Modul eines Kurses außerhalb des Pakets) schalten danach kursunabhängig in Chunks.
- Wiederaufnahme/Idempotenz unverändert: Cursor `after` je Kurs, Fortschritt `done` zählt Kurs + Fragen; ein Kurs pro Schritt-Chunk, Budget/AIMD aus R0-38 unverändert. Ein vor dem Update begonnener Lauf mit Cursor `questions` läuft im alten Modus zu Ende (Legacy-Zweig in `questions_chunk()`).
- Laufende Versuche behalten ihren Snapshot (unverändert, `IMP-025` läuft über den neuen Pfad).
- **Test:** `ImportCatalogGaps2Test::test_IMP_024_activation_switches_everything_at_once`: 250 Fragen, Schritte mit Budget 0; nach **jedem** Schritt gilt „alles alt“ oder „alles neu“ (Fragenzeiger und Kursrevision). Absturz im Kurs-Fault-Punkt: innerhalb der Transaktion waren alle 250 Fragen schon umgeschaltet, nach dem Abbruch sind es 0 und die Kursrevision ist alt; Resume schaltet alles in einem Schritt. Zusätzlich grün: `ImportBatchTest` (BIG-026/031/032/035/037, GM-136), `ImportTest`.

## E-380 · IMP-027 Rollback während laufendem Import

- **Gebaut:** `ImportService::running()` (Batch in `importing`/`activating` oder Lease `import` gültig); `rollback()` wirft dann `409 ccap_import_busy`. Neue Meldung in der Importmaske für `ccap_import_busy` (auch für „Import läuft“ beim Start).
- **Test:** `test_IMP_027_rollback_refusals`: `importing`, `activating` und gehaltene Lease lehnen ab (Dienst und Maske, Meldungstext), abgebrochener Batch und abgelaufene Lease blockieren nicht; Gegenprobe Rollback klappt.

## E-381 · IMP-028 Paketfassung übernehmen

- **Dry-run:** jeder Konflikt wird Befund **`IMP-D1.01`** (`warning`, `W`, `decision = keep_local`), `stats.dry_run.conflicts`. Konfliktdatensätze stehen jetzt mit Datensatz im Spool.
- **Freigabe:** `ImportService::approve( $actor, $batch, list<string> $take_source = [], bool $take_all = false )`. Schlüssel `entity:source_id` müssen Konflikte des Dry-runs sein (sonst `422 ccap_validation_failed`, nichts freigegeben). Entscheidung `take_source` am Befund; Audit `import_approved` mit `{conflicts, take_source, take_all}` und **je Übernahme** `import_conflict_decided` (`entity`, `source_id`, `decision`, `scope = object|all`), registriert in `AuditView`.
- **Lauf:** `apply_chunk()` schreibt übernommene Konflikte wie ein Update (`locally_modified = 0` über die Source-Map, Protokoll `conflict_taken`), sonst wie bisher `conflict_kept`. Standard bleibt „lokal gewinnt“.
- **Importmaske:** im Zustand `previewed` Fieldset „Conflicts …“ mit Kontrollkästchen je Objekt (`take_source[]`) und „Take the package version for all conflicts“ (`take_source_all`).
- **REST/CLI:** es gibt keine Freigabe über REST oder WP-CLI (nur `status|run|cancel|report`), daher nur Dienst und Maske.
- **Tests:** `test_IMP_028_conflict_local_wins` (Befund mit `keep_local`), neu `test_IMP_028_take_package_version` (Maske je Objekt: L-1 übernommen, L-2 lokal, ungültiger Schlüssel abgelehnt, Entscheidungen, Protokoll, Audit; global per Dienst: beide übernommen, zwei Audit-Einträge `scope = all`; DOM-Check der Maske).

## Doku

- `docs/API-CHANGELOG.md`: Eintrag „Import-Entscheidungen E-378…E-381“ (keine neuen Routen/Hooks, Snapshots unverändert).
- `docs/r0/R0-10-import-medien-sicherheit.md`: §3.6 (Rollback-Sperre), §3.7 (Audit/Befund), Nachträge 25.11.2026.
- Übersetzungen: 23 neue msgids (7 davon Pluralformen) in `course-captain-de_DE.po` (du) und `-de_DE_formal.po` (Sie), `.mo` neu gebaut.

## Runde 10: Zusammenführung mit main

- **Konflikte:** `ImportRunner` (Kopfkommentar und Kursauswahl in `course_chunk()`), `ImportCatalogGaps2Test` (Imports), R0-10-Nachträge, API-CHANGELOG (beide Seiten behalten), `.po` (Vereinigung, `.mo` neu gebaut).
- **Zusammenspiel mit E-411 (R2-03, Kursentwurf aus main):** `course_chunk()` liest wieder `message`, damit ein Kursdatensatz mit `editorial_status` draft/review/approved ohne Validator und Revision bleibt; übernommene Konflikte (`conflict_taken`) werden ebenfalls aktiviert. Die Fragen eines Entwurfskurses bleiben im Kursschritt `pending` und schalten in `loose_questions` (wie vorher in der Phase `questions`).
- **Korrektur:** eine übernommene Prüfungsregel (Konflikt mit `take_source`) behält `outcome = pending`, sonst würde `activate_blueprints()` sie nicht mehr finden.
- **Was main schon hatte:** `ccap_import_busy` (409) für Start/Wiederaufnahme eines zweiten Imports und den laufenden Dry-run; die Rollback-Sperre nutzt denselben Code und dieselbe Maskenmeldung. Keine Freigabe und kein Rollback über REST (`/imports/{id}`: nur `GET`, `step`, `cancel`, `resume`, `report`) oder WP-CLI (`status|run|cancel|report`); daher Dienst + Maske.
- **Gates (PHP 8.5, 01.12.2026):** phpcs grün; phpstan „No errors“; Unit 288 Tests OK; Integration (`ccap_test_e`) 924 Tests OK (3 übersprungen); Multisite 939 Tests, 1 Fehler `ProcessCatalogGapsTest::test_ID_014_account_deletion_parallel_to_join` (Wettlauftest, Deadlocks unter Last; einzeln 1 von 3 grün, auf unverändertem main c3012be ebenso 1 von 3 → nicht durch diesen Slice); free-guard, textdomain-lint, `settings-doc --check`, `check-address` grün; POT neu, alle msgids in du/Sie übersetzt. Keine Routen/Hooks geändert, Snapshots unverändert.

## Offen / Fragen

- Eine Frage in mehreren Kursen des Pakets schaltet mit dem **ersten** aktivierten Kurs; im zweiten Kurs ist sie bis zu dessen Aktivierung schon neu (wie jede manuelle Fragenänderung nach E-50). Sollen Kurse mit gemeinsamen Fragen in eine gemeinsame Transaktion?
- Fragen eines zurückgestellten Kurses bleiben unveröffentlichte Revisionen (`held`). Bisher wurden sie trotz Zurückstellung live geschaltet. Ist das so gewollt, oder soll ein Neuimport/Teilwiederholung (R0-38 §5.4) sie später nachziehen?
- R0-38 nennt den Konflikt „im Paket fehlt, lokal geändert“ (IMP-D1.03) und die Editor-Staging-Kopie (IMP-D1.02); beides ist nicht Teil dieses Slices.
- `docs/r1/R1-41-nachweis.md` und R0-38 BIG-023 nennen noch die Phase `questions`; nicht geändert (fremde Nachweisdatei bzw. Testkatalog).

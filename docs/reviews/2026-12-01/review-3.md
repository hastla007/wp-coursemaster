# Review 3: Performance, Usability, Barrierefreiheit, i18n

Basis: `/home/user/wt-m` (origin/main), nur gelesen. Zeilennummern beziehen sich auf diesen Stand.
Hilfsmittel: Lesen des Codes; ein PHP-Tokenizer-Extraktor für alle gettext-Aufrufe in `src/` (4058 Aufrufe) mit Abgleich gegen die POT; ein PO-Parser für POT, `de_DE` und `de_DE_formal` (Vollständigkeit, Platzhalter, du/Sie); ein Dump der Indizes aus `Schema::tables()` mit Abgleich gegen alle `WHERE`-Klauseln (307 Queries).

---

## Performance

### RV3-01 · hoch · `src/Admin/QuestionsScreen.php:704`
**Befund:** Die Liste der Fragenbank lädt bei jedem Aufruf bis zu 1000 Fragen und prüft danach für **jede** Zeile in PHP die Rechte. Erst dann schneidet sie die 50 Zeilen der Seite heraus (Z. 704–708):
```php
$sql  = "... ORDER BY q.id DESC LIMIT 1000";
$rows = array_values( array_filter( $db->rows( $sql ), static fn( array $row ): bool => PolicyService::instance()->decide( Actor::user( $user_id ), PolicyService::EDIT_QUESTION, array( (int) $row['id'] ) )->allowed ) );
...
$rows = array_slice( $rows, ( $page - 1 ) * $per, $per );
```
`edit_question()` (`src/Policy/PolicyService.php:491`) liest je Frage `relations->question()` und `courses_of_question()` (2 Queries, `src/Policy/Relations.php:304-305`), dazu `is_course_author()` je Kurs. Bei 1000 Fragen sind das über 3000 Queries pro Seitenaufruf. Zusätzlich läuft je angezeigter Zeile ein N+1 (Z. 748): `SELECT module_id FROM … WHERE question_id = %d` und `get_the_title()` je Modul, ohne vorher den Post-Cache zu füllen.
Für die Nutzung ist das auch ein Fehler: Ab 1000 Fragen fehlen ältere Fragen in der Liste ganz, und der Zähler „%d questions found.“ (Z. 734) zeigt höchstens 1000.
**Fix:** Paginierung und Zählung per SQL (`LIMIT/OFFSET`, `COUNT(*)`). Den Rechtefilter als SQL-Bedingung formulieren (eigene Fragen bzw. Kurse des Autors) oder nur für die 50 Zeilen der Seite prüfen. Die Modulzuordnung für alle Seitenzeilen mit einer Query `WHERE question_id IN (…)` laden, danach `_prime_post_caches()`.
**Verifiziert:** Code gelesen; die Query-Kette von `edit_question()` bis `Relations` verfolgt.

### RV3-02 · hoch · `src/Admin/LearnersScreen.php:504`
**Befund:** `access_list()` lädt **alle** Zugänge eines Kurses ohne `LIMIT` und ohne Paginierung (Z. 504). Danach läuft je Zeile ein N+1 (Z. 522–532):
```php
foreach ( $grants as $grant ) {
    PolicyService::instance()->decide( $viewer, PolicyService::VIEW_LEARNER, array( $learner, $course ) ) ...
    $user = get_userdata( $learner );                                         // je Zeile eine User-Query
    $progress = \CourseCaptain\Progress\CourseProgress::current()->get( $learner, $course ); // je Zeile eine Query
    ... get_the_title( (int) $grant['module_id'] ) ...
```
Je Zeile wird außerdem ein vollständiges Formular „End access“ mit Nonce gerendert (Z. 555). Ein Kurs mit 5000 Lernenden erzeugt über 15 000 Queries und eine mehrere MB große Seite. `ended_list()` hat dagegen `LIMIT %d` (Z. 579).
**Fix:** Paginierung (z. B. 50 je Seite) mit SQL-`LIMIT`. Fortschritt mit einer Query `WHERE course_id = %d AND user_id IN (…)` laden, Nutzer mit `cache_users()` vorladen.
**Verifiziert:** Code gelesen; mit `ended_list()` verglichen.

### RV3-03 · hoch · `src/Access/GroupService.php:711`
**Befund:** `overview()` lädt bis zu 500 Gruppen und führt je Gruppe 5 weitere Abfragen aus (Z. 711–725): `get_userdata()`, `occupied()`, zwei `COUNT(*)` auf `ccap_seat` und `SELECT course_id FROM ccap_group_course`. Das sind bis zu 2500 Queries.
Zusätzlich ruft `GroupsScreen::detail()` (`src/Admin/GroupsScreen.php:414`) diese komplette Übersicht auf, nur um **eine** Gruppe anzuzeigen:
```php
$rows = array_values( array_filter( GroupService::current()->overview( $actor ), static fn( array $r ): bool => $r['id'] === $group ) );
```
**Fix:** Die Zähler mit einem gruppierten `GROUP BY group_id` (bzw. `SUM(CASE …)`) für alle Gruppen in einer Query holen. Für die Detailansicht eine eigene Methode `overview_one( $group_id )` mit `WHERE id = %d`.
**Verifiziert:** Code gelesen.

### RV3-04 · mittel · `src/Admin/CertificatesScreen.php` → `src/Certificate/CertificateAdmin.php:91`
**Befund:** Die Zertifikatsliste lädt bei **jedem** Seitenaufruf bis zu `EXPORT_LIMIT = 5000` Zeilen mit `SELECT c.*`, einschließlich des JSON-Snapshots. Die Query hat eine korrelierte `MAX(revision_no)`-Unterabfrage je Zeile und sortiert nach `ORDER BY c.issued_at`; auf `issued_at` gibt es keinen Index (siehe Schema, `ccap_certificate`). Jeder Snapshot wird in PHP dekodiert, gefiltert (`valid`/`expired`, `kind`) und erst dann auf 20 Zeilen geschnitten (Z. 91–123). Ab 5000 Zertifikaten fehlen ältere Einträge in Liste und Zählung ohne Hinweis.
**Fix:** Spalten ohne `snapshot` auswählen und mit `LIMIT/OFFSET` per SQL paginieren. Den Status `valid/expired` über eine `valid_until`-Spalte oder den Vergleich in SQL abbilden. Index `(issued_at)` bzw. `(course_id, issued_at)` ergänzen.
**Verifiziert:** Code und Schema-Keys gelesen.

### RV3-05 · mittel · `src/Admin/ExamsScreen.php:530`
**Befund:** Die Prüfungsliste hat kein `LIMIT` (Z. 530) und lädt danach je Prüfung die vollständige Regel nach (Z. 535–536):
```php
foreach ( $rows as $row ) {
    $rule = ExamRules::current()->get( (int) $row['id'] );   // JOIN-Query + JSON-Decode + resolve_settings je Zeile
```
Dazu kommt `get_the_title()` je Zeile. Mit „All courses“ (Standardfilter) sind das alle Prüfungen aller Kurse.
**Fix:** Die benötigten Spalten (`id, course_id, version, status, passing_rule, …`) direkt in der Listen-Query holen und paginieren.
**Verifiziert:** Code gelesen, `ExamRules::get()` (`src/Exam/ExamRules.php:597`) geprüft.

### RV3-06 · mittel · `src/Learner/LearningArea.php:755`
**Befund:** Der Block `course-catalog` (öffentliche Frontend-Seite) erzeugt je Kurs mehrere Abfragen in der Schleife über `catalog()` (Z. 755–795):
- `lesson_count`: `$structure->modules()` (Query) und `lessons_of()` (`get_posts` mit **vollständigen** Lesson-Posts aller Status) je Kurs, nur um zu zählen (Z. 777).
- `$identity->ensure( $course )` (Z. 786): ein `SELECT` auf `ccap_source_map` je Kurs, bei fehlender UID sogar ein `INSERT` während eines GET-Requests.
- `$enrollment->open()` (Z. 788) → `EffectiveSettings::for_course()` → `current_revision()` (`SELECT *` inkl. Struktur-JSON, ggf. zweimal, siehe RV3-09).

Bei `perPage` 12 (max. 100) sind das 50–500 Queries für einen Katalog. `my_courses()` (`src/Learner/LearnerQueries.php:83-101`) zeigt das richtige Muster: UIDs, Fortschritt und Grants mit je einer Query für alle Kurse.
**Fix:** UIDs per `IN (…)` vorladen (wie in `my_courses`). Die Lektionszahl mit einer aggregierten Query oder über den vorhandenen `StructureCache` holen. Die Self-Enrollment-Einstellung pro Request memoisieren.
**Verifiziert:** Code gelesen; `CourseStructure::modules/lessons_of` und `ObjectIdentity::ensure` (`src/Course/ObjectIdentity.php:68`) verfolgt.

### RV3-07 · hoch · `src/Learner/LearningArea.php:742`
**Befund:** `render_catalog()` gibt nutzerbezogene Inhalte aus: Fortschritt „%s completed“ (Z. 782), eingeschriebene Kurse (`showOnlyEnrolled`, Z. 756) und je nach Zugang den Link „Enroll … for free“ oder den Lernbereichslink. Dabei wird weder `ContentProtection::mark_uncacheable()` noch eine andere No-Store-Kennzeichnung gesetzt. Auch `render_link()` (Z. 807) liefert je nach Login-Status unterschiedliche Ausgabe.
R0-21 §3.5 H-2/H-5 und CON-038 verlangen ausdrücklich, dass gecachte Katalogseiten keine personalisierten Fragmente enthalten und dass man sich dafür nicht auf das Login-Cookie verlässt. Eine Seite mit dem Block (der Setup-Assistent legt sie selbst an, `src/Admin/SetupWizard.php:461`) kann mit dem Fortschritt einer anderen Person im Page-Cache/CDN landen.
**Fix:** Bei eingeloggtem Nutzer bzw. personalisierter Ausgabe `ContentProtection::mark_uncacheable()` aufrufen. Alternativ den personalisierten Teil per REST/JS nachladen und den Block K0-neutral rendern.
**Verifiziert:** `grep` nach `mark_uncacheable`/`has_block`/`course-catalog` in `src/`: kein Aufruf für Blöcke. R0-21 §3.5 und Testfall CON-038 gelesen.

### RV3-08 · mittel · `src/Settings/EffectiveSettings.php:403`
**Befund:** Die gecachten Werte aus R0-21 werden zur Laufzeit nicht genutzt:
- `revision_settings()` ruft bei jedem Aufruf `CoursePublisher::current_revision()` auf (`src/Course/CoursePublisher.php:224`: `SELECT *` inkl. des gesamten Struktur-JSON) und dekodiert das JSON. `for_course()` (Z. 420–428) ruft das für K-Klassen zweimal auf (`revision_settings` + `published_overrides`). Es gibt keinen Request-Memo und keinen K1g-Cache. Pro Lektionsaufruf läuft das mehrfach: `LearningArea.php:422`, `LessonView.php:253`, `Settings/Modules.php:105` je Feature, `SelfEnrollment.php:81`. R0-21 §3.1 führt „aktuelle veröffentlichte Revision je Kurs“ ausdrücklich als K1g (gecacht mit Kursgeneration).
- `StructureCache::all()` (`src/Cache/StructureCache.php:35`, K1g) wird gepflegt und invalidiert, aber nirgends in `src/` gelesen (nur in `tests/integration/GoldenMasterLearningTest.php`). `CacheStore::for_user()` (K2) hat ebenfalls keinen Aufrufer.

**Fix:** `current_revision()` bzw. `revision_settings()` als K1g über `CacheStore::shared( 'rev:'.$course, …, $course )` cachen und zusätzlich pro Request memoisieren. Nur die benötigte Spalte `structure` lesen. `StructureCache` im Katalog (RV3-06) und in den Admin-Selects verwenden oder entfernen.
**Verifiziert:** `grep -rn "StructureCache::all\|for_user(" src` liefert keinen Produktionsaufrufer; Aufrufer von `for_course`/`current_revision` gezählt (19 Stellen).

### RV3-09 · mittel · `src/Ops/ConnectorAlerts.php:59`
**Befund:** `ConnectorAlerts::admin_notices` hängt an `admin_init`, läuft also bei **jedem** Admin-Request: auch `admin-ajax.php` (Heartbeat alle 15–60 s im Editor) und `admin-post.php`. Je aktivem Connector ruft er `ConnectorRegistry::status()` auf (Handshake, `sync()` mit Lesen und ggf. Schreiben von `ccap_integration`, `src/Connector/ConnectorRegistry.php:864`). Dazu kommt die Aggregation `ConnectorHealth::metrics()` (`src/Connector/ConnectorHealth.php:159`): `SUM/MIN/MAX` über `ccap_outbox_delivery WHERE subscriber_id = %s AND status IN (…)`. Für `subscriber_id` gibt es keinen passenden Index; vorhanden sind nur `event_subscriber (event_uuid,subscriber_id)` und `status_next`. Ebenso läuft `NotificationService::admin_notice` (`src/Notification/NotificationService.php:1277`) bei jeder AJAX-Anfrage. `Plugin::on_admin_init()` (`src/Kernel/Plugin.php:375`) schließt AJAX dagegen bewusst aus.
**Fix:** Nur bei echten Seitenaufrufen ausführen (`wp_doing_ajax()`/`admin-post.php` ausschließen, besser an `current_screen`/`admin_notices` hängen). Die Metriken kurz cachen (K2/Transient ≤ 300 s). Index `(subscriber_id, status)` auf `ccap_outbox_delivery` ergänzen.
**Verifiziert:** Hook-Registrierung und die Aufrufkette gelesen, Schema-Keys geprüft.

### RV3-10 · mittel · `src/Notification/NotificationService.php:495`
**Befund:** `handover_claim()` führt `UPDATE … WHERE event_uuid = %s AND type = %s AND status IN (…)` (Z. 495/497) und `SELECT … WHERE event_uuid = %s AND type = %s` (Z. 503) aus. `ccap_notification` hat keinen Index auf `event_uuid`; vorhanden sind `uid`, `dedupe_key`, `status_next`, `recipient`, `created_at` (`src/Storage/Schema.php:1314ff.`). Das UPDATE wird damit zum Full-Table-Scan, sperrt unter InnoDB die gescannten Zeilen und konkurriert mit dem Mailversand. Es läuft je übergebenem Ereignis und Connector.
**Fix:** `KEY event_type (event_uuid, type)` in `Schema` aufnehmen (Migration).
**Verifiziert:** Key-Dump aus `Schema::tables()` gegen die WHERE-Klauseln abgeglichen.

### RV3-11 · niedrig · `src/Notification/NotificationService.php:925`
**Befund:** `group_invite_status()` (Admin-Einladung und Eigentümer-Route `src/Learner/GroupOwnerRoutes.php:180`) nutzt `NOT EXISTS (SELECT 1 FROM ccap_notification n WHERE n.type = 'seat_invitation' AND n.recipient_ref = CONCAT('seat:', s.id))`. Diese Unterabfrage hat **keine** Zeitgrenze, und auf `recipient_ref` liegt kein Index. Für jeden Platz der letzten 24 h wird damit die ganze Notification-Tabelle gescannt. Derselbe Join über `recipient_ref` steht in `group_invite_budget()` (Z. 959), das je versendeter Einladung läuft.
**Fix:** Index `(type, recipient_ref)` ergänzen oder `seat_id` als eigene Spalte speichern. Die `NOT EXISTS`-Unterabfrage zusätzlich auf `n.created_at > %s` begrenzen.
**Verifiziert:** Query und Schema-Keys gelesen.

### RV3-12 · niedrig · `src/Security/Hardening.php:313`
**Befund:** `Hardening::apply()` läuft an `init` (Prio 1) bei **jedem** Request und liest dabei in `record_states()` die Option `STATE_OPTION`. Diese wird mit `autoload = false` gespeichert (Z. 332–339). Daher fällt bei jedem Frontend- und Admin-Request eine zusätzliche `SELECT` auf `wp_options` an.
**Fix:** Die Option autoloaden (klein, wird immer gelesen) oder den Vergleich nur bei `activated_plugin`/`switch_theme`/Moduswechsel durchführen.
**Verifiziert:** Code gelesen.

---

## Usability

### RV3-13 · mittel · `src/Admin/GroupsScreen.php:414`
**Befund:** Die Detailansicht sucht die Gruppe in `overview()`, und diese Liste ist auf `ORDER BY id DESC LIMIT 500` begrenzt (`src/Access/GroupService.php:711`). Ab der 501. Gruppe meldet die Detailseite älterer Gruppen „This group does not exist.“ (Z. 416), obwohl die Gruppe existiert. Die Übersicht zeigt diese Gruppen ebenfalls nicht und bietet keine Paginierung. Damit sind ältere Gruppen im Admin nicht mehr erreichbar.
**Fix:** Die Detailansicht direkt per ID laden (siehe RV3-03) und die Übersicht paginieren.
**Verifiziert:** Code gelesen.

### RV3-14 · mittel · `src/Admin/AdminUi.php:157`
**Befund:** `AdminUi::courses()` lädt `numberposts => 100` (alphabetisch) und filtert **danach** mit `user_can( …, 'edit_post' )`. Auf Sites mit mehr als 100 Kursen fehlen Kurse ab „Z“ in allen Kursauswahlen ohne Hinweis: Lernende (`LearnersScreen.php:436`), Rechte (`RightsArea.php:177`) und Prüfungen (`ExamsScreen.php:526/544`). Ein Autor, dessen Kurse nicht unter den ersten 100 sind, sieht eine leere Auswahl. Die Prüfungsliste (`ExamsScreen.php:528`) nutzt dieselbe Liste als Filter und unterschlägt damit auch Prüfungen.
**Fix:** Nach Rechten in der Query filtern (`author`/Staff-Zuordnung) oder ohne Limit IDs laden. Für viele Kurse eine Suche bzw. Autocomplete anbieten. Bei Kappung einen Hinweis zeigen.
**Verifiziert:** Code gelesen, Aufrufer per `grep`.

### RV3-15 · mittel · `src/Learner/LearningArea.php:756`
**Befund:** Die Block-Option `showOnlyEnrolled` filtert erst **nach** dem `LIMIT perPage` von `catalog()`. Wer in Kurse eingeschrieben ist, die nicht unter den ersten 12 (Standard) des Katalogs liegen, sieht weniger Kurse als eingeschrieben oder eine leere Liste. Eine Meldung, dass keine Kurse da sind, gibt es nicht; das `<ul>` bleibt leer.
**Fix:** Bei `showOnlyEnrolled` die IDs aus `my_courses()` als `post__in` an `catalog()` übergeben und für eine leere Liste einen Text ausgeben.
**Verifiziert:** Code gelesen (`catalog()` in `src/Learner/LearnerQueries.php:57`).

### RV3-16 · niedrig · `src/Admin/AdminUi.php:142`
**Befund:** Für Codes ohne eigenen Text zeigt `AdminUi::notice()` als Fallback den rohen Fehlercode, z. B. „The action failed (ccap_db_busy).“ Das betrifft Codes, die die Services tatsächlich werfen, die Screens aber nicht übersetzen, etwa im Lernenden-Screen `ccap_account_locked`, `ccap_db_busy`, `ccap_idempotency_conflict`, `ccap_user_required` aus `GrantService`. Für genau diese Codes gibt es bereits übersetzte Texte in `RestContract::user_message()` (`src/Rest/RestContract.php:178`, z. B. Z. 255/263).
**Fix:** Im Fallback `RestContract::user_message( $code )` nutzen; den Code höchstens zusätzlich als Support-Referenz anhängen.
**Verifiziert:** Codes aus `CourseException(...)` in `src/Access/GrantService.php` mit den Texten in `LearnersScreen.php:420-433` verglichen.

### RV3-17 · niedrig · `src/Admin/QuestionsScreen.php:739`
**Befund:** Wenn ein Filter (Modul, Typ, Status, Tag, Suche) oder eine zu hohe Seitenzahl keine Treffer ergibt, zeigt die Fragenbank „No questions yet. Add a question or import a package.“ Das ist irreführend, weil es Fragen gibt und nur der Filter leer ist.
**Fix:** Bei aktivem Filter einen eigenen Text verwenden („Keine Fragen passen zum Filter“) und einen Link zum Zurücksetzen anbieten.
**Verifiziert:** Code gelesen (die Bedingung prüft nur `array() === $rows`).

### RV3-18 · niedrig · `src/Admin/ExamsScreen.php:544`
**Befund:** Das Formular „New exam“ wird auch angezeigt, wenn der Nutzer keinen bearbeitbaren Kurs hat. `course_select()` rendert dann ein leeres `<select>` ohne Platzhalter und ohne `required`. Das Absenden endet mit einer generischen Fehlermeldung (Rechte- bzw. Validierungsfehler für Kurs 0), ohne Hinweis, dass zuerst ein Kurs angelegt werden muss.
**Fix:** Ohne Kurse statt des Formulars einen Hinweis mit Link „Kurs anlegen“ zeigen.
**Verifiziert:** Code gelesen (`AdminUi::course_select`, `ExamRules::create`).

### RV3-19 · niedrig · `src/Admin/GroupsScreen.php:400`
**Befund:** „Valid until“ zeigt in der Gruppenübersicht (Z. 400) und im Detail (Z. 426) den rohen DB-Wert (`Y-m-d H:i:s`, UTC), ohne Zeitzonenangabe und ohne Lokalisierung. Die Lernendenseite formatiert denselben Wert mit `wp_date()` (`src/Learner/GroupsView.php:141`), und `LearnersScreen` kennzeichnet ihn wenigstens mit „(UTC)“. Admins lesen deshalb ein falsches Ablaufdatum, wenn die Site nicht in UTC läuft.
**Fix:** `wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $v . ' UTC' ) )` verwenden.
**Verifiziert:** Code gelesen, Schema (`ccap_group.valid_until` = DATETIME UTC).

---

## Barrierefreiheit

### RV3-20 · mittel · `src/Admin/QuestionsScreen.php:1050`
**Befund:** Die Feldfehler des Frageneditors (`QuestionForm::field_errors()`: `ccap-q-type`, `ccap-q-image`, `ccap-q-image-alt`) erscheinen nur als Linkliste in der Notice (Z. 623–625). Die Felder selbst bekommen weder `aria-invalid="true"` noch ein `aria-describedby` auf den Fehlertext. Das Alt-Text-Feld (Z. 1050) verweist nur auf den Hilfetext. Wer per Tab durch das Formular geht, erfährt nicht, welches Feld fehlerhaft ist. Andere Formulare des Plugins machen das bereits richtig (`SettingsForm.php:473`, `RoleSettings.php:321`, `RightsArea.php:225`).
**Fix:** Die gemerkten Feldfehler beim Rendern an das jeweilige Feld hängen (`aria-invalid` + `aria-describedby="<id>-error <id>-help"` + sichtbarer Fehlertext am Feld), wie in `SettingsForm`.
**Verifiziert:** `grep -c aria-invalid` liefert 0 für `QuestionsScreen.php`/`QuestionForm.php`; Rendering gelesen.

### RV3-21 · mittel · `src/Admin/EditorScreens.php:118`
**Befund:** In der Modultabelle des Kurseditors sind die Bedienelemente je Zeile nur generisch beschriftet: `<label class="screen-reader-text">Position</label>` (Z. 118), die Checkboxen „Required“ (Z. 119) und „Remove from course“ (Z. 120). Die erste Zelle ist `<td>` statt `<th scope="row">`. Im Formularmodus hört man daher bei N Modulen N-mal „Position“ bzw. „Remove from course“, ohne zu wissen, welches Modul gemeint ist. Die übrigen Builder-Tabellen machen es richtig: `ModuleLessons.php:79` und `LessonQuestions.php:323-324` nutzen „Position of %s“ und einen Screenreader-Zusatz mit dem Titel.
Dasselbe gilt für das Formular „End access“ je Zeile in `src/Admin/LearnersScreen.php:555`: Label „Reason“, Checkbox „Confirm: end this access“ und Button „End access“ sind in jeder Zeile identisch, ohne Namen der lernenden Person.
**Fix:** Den Titel in die Labels aufnehmen („Position of %s“, „Required: %s“, „Remove %s from course“) und die Titelzelle als `<th scope="row">` auszeichnen. Bei LearnersScreen den Namen im Label bzw. Button ergänzen (ggf. `screen-reader-text`).
**Verifiziert:** Code gelesen und mit den anderen Builder-Tabellen verglichen.

### RV3-22 · niedrig · `assets/js/code-redeem.js:136`
**Befund:** Bei einem abgelehnten Code fokussiert das Skript das Eingabefeld (Z. 137). Der Fehlertext steht aber nur in `#ccap-redeem-result` und ist nicht mit dem Feld verknüpft: Es gibt kein `aria-invalid` und kein `aria-describedby` darauf (`src/Learner/CodeRedeemView.php:117`). Beim Fokussieren wird deshalb nur „Access code, edit“ angesagt. Außerdem setzt `show()` ein `role="alert"` (Z. 52) **innerhalb** einer `aria-live="polite"`-Region (`CodeRedeemView.php:105`). Manche Screenreader lesen den Fehler dadurch doppelt oder unterbrechen sich selbst.
**Fix:** Bei einem Fehler `field.setAttribute('aria-invalid','true')` setzen und die ID des Fehlertexts zusätzlich in `aria-describedby` aufnehmen; beim nächsten Versuch zurücksetzen. Entweder eine Live-Region oder `role=alert` verwenden, nicht beides.
**Verifiziert:** JS und Server-HTML gelesen.

---

## i18n

### RV3-23 · mittel · `src/Admin/RoleSettings.php:299`
**Befund:** Drei Pluralstrings aus dem Code fehlen in `languages/course-captain.pot` und damit auch in `de_DE.po` und `de_DE_formal.po`. Sie erscheinen daher auf Englisch:
- `src/Admin/RoleSettings.php:299`: `'%1$s (%2$d account)' / '%1$s (%2$d accounts)'`
- `src/Admin/RoleSettings.php:381`: `'%d permission could not be changed:' / '%d permissions could not be changed:'`
- `src/Learner/GroupsView.php:449`: `'%s invitation has been sent.' / '%s invitations have been sent.'` (für Lernende bzw. Gruppenbesitzer sichtbar)

Sonst gilt: Alle 3376 POT-Einträge sind in beiden PO-Dateien vorhanden und übersetzt, nicht fuzzy, mit passenden Platzhaltern.
**Fix:** POT neu erzeugen (`wp i18n make-pot`), beide PO-Dateien mergen, übersetzen (du bzw. Sie) und die `.mo` neu bauen. In der CI prüfen, ob die POT aktuell ist.
**Verifiziert:** Tokenizer-Extraktion aller gettext-Aufrufe (inkl. Kontext und Plural) gegen die POT abgeglichen; danach `grep` in der POT.

### RV3-24 · niedrig · `src/Admin/EditorScreens.php:211`
**Befund:** Zählertexte mit `%d` stehen in `__()` statt `_n()`. Bei 1 entstehen falsche Formen („1 blockers“, „1 Blocker“ bzw. „1 Fragen“):
- `src/Admin/EditorScreens.php:211`: „Check: %1$d blockers, %2$d warnings, %3$d notes“
- `src/Admin/SetupWizard.php:952`: „Check finished: %1$d blockers, %2$d warnings, %3$d OK.“
- `src/Admin/GroupsScreen.php:425`: „%1$d of %2$d used (%3$d open invitations)“
- `src/Admin/ExamsScreen.php:483` und `:748`: „%2$d questions“
- `src/Admin/ImportScreen.php:456`: „%1$s: %2$d times“

**Fix:** `_n()` verwenden. Sätze mit mehreren Zählern in Einzelteile mit je eigenem `_n()` zerlegen (z. B. eine Liste „Blocker: %d“).
**Verifiziert:** Extraktor nach `%d`+Pluralnomen außerhalb von `_n` gefiltert, Stellen manuell geprüft.

### RV3-25 · niedrig · `src/Admin/ExamsScreen.php:481`
**Befund:** `AdminUi::percent()` (`src/Admin/AdminUi.php:198`) formatiert mit `number_format( $value, 2, '.', '' )`, also immer mit Dezimalpunkt. In Anzeigetexten wie der Prüfungszusammenfassung „Bestehensgrenze 66.67 %“ (Z. 481/483) und der Teilübersicht (Z. 755) steht im Deutschen deshalb „66.67“ statt „66,67“. Im Lernbereich gibt es dafür bereits `Locale::percent()`.
**Fix:** Für Anzeigen `number_format_i18n()` bzw. `Locale::percent()` nutzen. `AdminUi::percent()` nur für Vorbelegungen von Eingabefeldern verwenden (die Eingabe akzeptiert ohnehin Komma und Punkt).
**Verifiziert:** Code gelesen, Aufrufer per `grep`.

### RV3-26 · niedrig · `src/Learner/LearnerQueries.php:139`
**Befund:** „Mein Lernen“ sortiert die Kurstitel mit `strcmp()`, also nach Bytes. Titel mit Umlaut oder anderem Anfangsbuchstaben außerhalb von ASCII („Übungen“, „Ärztliche …“) landen hinter „Z“; Großbuchstaben kommen vor Kleinbuchstaben.
**Fix:** `Collator` aus `intl` (laut `src/Ops`-Checks ohnehin Systemvoraussetzung) mit der Locale des Nutzers verwenden, Rückfall `strcoll`/`remove_accents()`+`strcasecmp`.
**Verifiziert:** Code gelesen.

---

## Geprüft ohne Befund (zur Einordnung)
- PO-Dateien: vollständig zur POT, keine leeren oder fuzzy-Einträge, Platzhalter und HTML-Tags konsistent. Alle POT-Einträge mit Platzhalter haben Übersetzerkommentare; es gibt keine unnummerierten Mehrfach-Platzhalter.
- du/Sie: Die formelle Datei enthält keine Du-Formen und keine Imperative in Du-Form; die informelle Datei enthält keine Anrede mit „Sie“ (alle Treffer sind 3. Person).
- Formularfelder: Alle sichtbaren `input/select/textarea` in `src/` haben ein Label (Heuristik-Skript plus Stichproben). Tabellen haben `<th>` und meist eine `<caption>`. Exam-Timer, Live-Regionen und JS-Texte sind lokalisiert bzw. barrierefrei umgesetzt.
- `my_courses()` und `build_modules()` im Lernbereich arbeiten bereits mit fester Query-Zahl (kein N+1).

---

**Anzahl Befunde: 26** (hoch: 4 · mittel: 12 · niedrig: 10)
- Performance: 12 (RV3-01 … RV3-12)
- Usability: 7 (RV3-13 … RV3-19)
- Barrierefreiheit: 3 (RV3-20 … RV3-22)
- i18n: 4 (RV3-23 … RV3-26)

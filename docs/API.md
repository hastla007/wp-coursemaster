# Course Captain – API-Referenz (Vertrag v1)

**Vertragsversion:** `COURSE_CAPTAIN_CONTRACT_VERSION` (aktuell `0.1.0`, mit dem R1-Release `1.0.0`). Abrufbar über `course_captain_contract_version()`. Funktionsprüfung über `course_captain_supports( $feature )`; unbekannte Schlüssel → `false`. Bekannte Merkmale: `certificates`, `settings.fields.v1`, `settings.hints.v1`, `connectors.v1` (R3-01), `connectors.flow_owner.v1` (R3-17), `connectors.source_groups.v1` (R3-06).
**Quellen:** R0-19 (Versionierung §1, REST §2, Fehlerkatalog §3, Hooks §4), Contract-Tests `tests/integration/ApiContractTest.php`, Snapshots `docs/api/routes.v1.json` und `docs/api/hooks.v1.json`.
**Änderungen:** `docs/API-CHANGELOG.md`. Eine nicht deklarierte Änderung an Routen oder Hooks lässt den Contract-Test fehlschlagen (CT-01, CT-05). Snapshot neu schreiben: Testsuite einmal mit `CCAP_UPDATE_SNAPSHOTS=1` laufen lassen und den Changelog ergänzen.

## 1. Stabilität und Deprecation

- **Stabil** sind `_v1`-Hooks und der REST-Namespace `course-captain/v1`: Änderungen nur additiv. Entfernen oder Umbenennen frühestens nach zwei Minor-Releases **und** sechs Monaten (R0-19 §1.5).
- **Veraltete REST-Routen** antworten mit `Deprecation: @<unix>`, `Sunset: <HTTP-Datum>` und `Link: <doku>; rel="deprecation"`.
- **Veraltete Shortcodes** bleiben als Alias und melden `_deprecated_function` (sichtbar nur mit `WP_DEBUG`).
- **Alle übrigen Hooks** gelten bis zur Freigabe als experimentell oder intern.

## 2. REST (`/wp-json/course-captain/v1`)

**Konventionen:**
- Authentifizierung über WP-Cookie + `X-WP-Nonce` (`wp_rest`).
- Fremde oder unbekannte Objekte → `404 ccap_not_found`.
- Jede Antwort trägt `X-Request-Id`, `Cache-Control: no-store, private`, `Surrogate-Control: no-store`, `CDN-Cache-Control: no-store`, `X-Accel-Expires: 0` und `X-LiteSpeed-Cache-Control: no-cache`.
- Zeiten im Format RFC 3339 UTC; Punkte als Tausendstel.

| Methode | Pfad | Zugriff | Schema-Parameter (* Pflicht) |
|---|---|---|---|
| `POST` | `/answers` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/assignment-submissions/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/assignment-submissions/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/files` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `DELETE` | `/assignment-submissions/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/files/(?P<media>[0-9a-f-]+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/assignment-submissions/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/grade` | angemeldet (Cookie + `X-WP-Nonce`) | `action`*, `feedback`, `points_milli`, `reason` |
| `POST` | `/assignment-submissions/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/submit` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/certificates/verify/(?P<token>[0-9a-zA-Z]{1,64})` | öffentlich | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/assignments/(?P<lesson>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/courses/(?P<course>[0-9a-f-]+)/assignments/(?P<lesson>\d+)/draft` | angemeldet (Cookie + `X-WP-Nonce`) | `submission_uid`, `text` |
| `POST` | `/courses/(?P<course>[0-9a-f-]+)/enrollment` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/courses/(?P<course>[0-9a-f-]+)/exam-sessions` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/faqs` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `DELETE` | `/courses/(?P<course>[0-9a-f-]+)/favorites/(?P<question>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/courses/(?P<course>[0-9a-f-]+)/favorites/(?P<question>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/lessons` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/lessons/(?P<lesson>\d+)/notes` | angemeldet (Cookie + `X-WP-Nonce`), nur eigene Notizen | – |
| `POST` | `/courses/(?P<course>[0-9a-f-]+)/lessons/(?P<lesson>\d+)/notes` | angemeldet (Cookie + `X-WP-Nonce`), Lernzugang zur Lektion | `body`* |
| `PUT` | `/courses/(?P<course>[0-9a-f-]+)/lessons/(?P<lesson>\d+)/progress` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/next-question` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/practice` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<course>[0-9a-f-]+)/progress` | angemeldet (Cookie + `X-WP-Nonce`), nur eigene Daten | – |
| `POST` | `/courses/(?P<id>\d+)/publish` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/courses/(?P<id>\d+)/staff` | angemeldet (Cookie + `X-WP-Nonce`); `ccap_assign_staff`, Bearbeitungsrecht am Kurs oder Mitglied des Kursteams; Anzeigenamen ohne E-Mail, `no-store` | – |
| `GET` | `/courses/(?P<id>\d+)/structure` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/courses/(?P<id>\d+)/structure` | angemeldet (Cookie + `X-WP-Nonce`) | `modules`* |
| `GET` | `/courses/(?P<id>\d+)/validation` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/exam-sessions/(?P<session>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/exam-sessions/(?P<session>\d+)/abort` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/exam-sessions/(?P<session>\d+)/answers/(?P<position>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/exam-sessions/(?P<session>\d+)/answers/(?P<position>\d+)/flag` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/exam-sessions/(?P<session>\d+)/answers/(?P<position>\d+)/reveal` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/exam-sessions/(?P<session>\d+)/submit` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/grading/queue` | angemeldet (Cookie + `X-WP-Nonce`) | `course`, `page`, `per_page` |
| `POST` | `/groups/join` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/groups/join/(?P<token>[A-Za-z0-9_-]{1,64})` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/health` | öffentlich | – |
| `GET` | `/integrations` | angemeldet, `ccap_view_system_status` | `filter` (`detected`\|`all`) |
| `GET` | `/integrations/(?P<connector>[a-z0-9][a-z0-9-]{0,47})` | angemeldet, `ccap_view_system_status` | – |
| `GET` | `/imports/(?P<id>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/imports/(?P<id>\d+)/cancel` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/imports/(?P<id>\d+)/report` | angemeldet (Cookie + `X-WP-Nonce`) | `after`, `class`, `entity`, `format`, `per_page`, `phase`, `rule`, `severity` |
| `POST` | `/imports/(?P<id>\d+)/resume` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/imports/(?P<id>\d+)/step` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/items/(?P<id>\d+)/duplicate` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/lessons/(?P<id>\d+)/activity` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/me/certificates` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/me/certificates/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/visibility` | angemeldet (Cookie + `X-WP-Nonce`) | `holder_name_public`* |
| `GET` | `/me/courses` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `POST` | `/me/data-exports` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/me/data-exports/(?P<uid>[0-9a-f-]{36})` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/me/groups` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `PUT` | `/me/groups/(?P<uid>[0-9a-f-]{36})` | angemeldet (Cookie + `X-WP-Nonce`) | `name`* |
| `POST` | `/me/groups/(?P<uid>[0-9a-f-]{36})/invite` | angemeldet (Cookie + `X-WP-Nonce`) | `bind_to_address`, `emails`* |
| `DELETE` | `/me/groups/(?P<uid>[0-9a-f-]{36})/members/(?P<member>\d+)` | angemeldet (Cookie + `X-WP-Nonce`) | `reason` |
| `POST` | `/me/groups/(?P<uid>[0-9a-f-]{36})/token` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/me/notes` | angemeldet (Cookie + `X-WP-Nonce`), nur eigene Notizen | `course`, `page`, `per_page`, `q` |
| `GET` | `/me/notes/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})` | angemeldet (Cookie + `X-WP-Nonce`), nur Verfasserin/Verfasser | – |
| `PUT` | `/me/notes/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})` | angemeldet (Cookie + `X-WP-Nonce`), nur Verfasserin/Verfasser | `body`* |
| `DELETE` | `/me/notes/(?P<uid>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})` | angemeldet (Cookie + `X-WP-Nonce`), nur Verfasserin/Verfasser | – |
| `POST` | `/me/privacy-requests` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/monitor` | öffentlich | – |
| `GET` | `/reports/courses/(?P<course>[0-9a-f-]+)` | angemeldet (Cookie + `X-WP-Nonce`) | – |
| `GET` | `/reports/courses/(?P<course>[0-9a-f-]+)/learners/(?P<user>\d+)/progress` | angemeldet (Cookie + `X-WP-Nonce`), M-11 (selbst, zugewiesene Trainer, websiteweites Personal) | – |
| `GET` | `/status` | angemeldet (Cookie + `X-WP-Nonce`) | – |

**Modulschalter (SET-CC-24):** Ist `certificates.enabled` aus, fehlen `GET /me/certificates` und `PUT /me/certificates/{uid}/visibility` (`404 rest_no_route`); `GET /certificates/verify/{token}` bleibt. Ist `learning.assignments_enabled` aus, fehlen die Abgaberouten (`/courses/{course}/assignments/…`, `/assignment-submissions/…`, `/grading/queue`). Fortschritt einer Lektion eines ausgeschalteten Moduls → `404 ccap_module_disabled`. Gespeicherte Daten bleiben unverändert.

Fachliche Parameter ohne Schema (z. B. `answer`, `age_ms`, `request_key`, `acknowledged[]`) prüft der jeweilige Dienst. Details stehen in den Nachweisen `docs/r1/R1-*-nachweis.md`.

## 3. Fehlerformat (R0-19 §3.1)

```json
{
  "code": "ccap_not_found",
  "message": "The requested item was not found.",
  "data": { "status": 404 },
  "type": "urn:course-captain:problem:not-found",
  "title": "Not found",
  "status": 404,
  "detail": "The requested item was not found.",
  "request_id": "req_<32 hex>",
  "reason": null,
  "retry_after": null,
  "errors": null,
  "details": null
}
```

- **Texte:** `message` und `detail` sind übersetzte Katalogtexte ohne technische Details. WordPress-Kerncodes (`rest_*`) werden durchgereicht.
- **Nicht angemeldet:** `401 ccap_auth_required`, auch wenn der Kern `rest_forbidden` liefert. Pflichtparameter prüft WordPress vor der Berechtigung, deshalb können anonyme Aufrufe ohne Pflichtparameter `400 rest_missing_callback_param` liefern.
- **Wiederholen:** `retry_after` bei wiederholbarem 409, bei 429 und 503, zusätzlich als Header `Retry-After`. Rate-Limits liefern `details.bucket` (`answer`, `exam_start`, …).
- **Gesperrter Inhalt:** `403 ccap_content_locked` trägt in `reason` den Sperrgrund nach R0-19 §3.2: `not_granted`, `pending`, `suspended`, `expired`, `revoked`, `partial_access` (Probezugang), `scheduled_release` (zeitversetzte Freigabe, dazu `details.available_at` in RFC 3339 UTC), `running_exam`, `prerequisite` (dazu `details.requires`) sowie `solution_not_released` (Lösungsmedien). Die Inhaltsfreigabe in Antworten (`gate.reason`) behält das Vokabular aus R0-08 §1.4 (`no_access`, `trial`, `drip`, `prerequisite`, `exam_running`); die Zuordnung steht in `Decision::LOCKED_REASONS` (PB-RV2-04).
- **Kurs-Validator:** `422 ccap_validation_failed` bzw. `409 ccap_validation_unacknowledged`, der Report steht in `details.report`.

## 4. Hooks (Präfix `course_captain_`)

| Hook | Art |
|---|---|
| `course_captain_account_deletion_protected` | filter |
| `course_captain_activity_progress_changed` | action |
| `course_captain_admin_menu_built_v1` | action |
| `course_captain_allow_unmoved_protected_file` | filter |
| `course_captain_assignment_file_scan` | filter |
| `course_captain_business_rule` | filter |
| `course_captain_cache_purge` | action |
| `course_captain_can_access` | filter |
| `course_captain_certificate_fallback_rendered` | action |
| `course_captain_certificate_renderers` | filter |
| `course_captain_certificate_template_v1` | filter |
| `course_captain_connector_health_thresholds` | filter |
| `course_captain_connector_settings_changed` | action |
| `course_captain_connector_status_changed` | action |
| `course_captain_country_profiles` | filter |
| `course_captain_csp_frame_hosts` | filter |
| `course_captain_enrollment_confirmation_text` | filter |
| `course_captain_explanations_available` | filter |
| `course_captain_external_access_sources` | filter |
| `course_captain_hardening_conflicts` | filter |
| `course_captain_hardening_limits` | filter |
| `course_captain_import_package_limit` | filter |
| `course_captain_internal_subscriber_handlers` | filter |
| `course_captain_internal_subscribers` | filter |
| `course_captain_loaded_v1` | action |
| `course_captain_mail_template_locales` | filter |
| `course_captain_media_mime_types` | filter |
| `course_captain_migration_fault` | action |
| `course_captain_notification_hold` | filter |
| `course_captain_outbound_mode` | filter |
| `course_captain_outbox_dead_lettered` | action |
| `course_captain_policy_changed` | action |
| `course_captain_private_dir` | filter |
| `course_captain_protected_file_sendfile` | filter |
| `course_captain_publish_guard_applies` | filter |
| `course_captain_purchase_sources` | filter |
| `course_captain_register_activities` | action |
| `course_captain_register_connectors_v1` | action |
| `course_captain_retention_days` | filter |
| `course_captain_risk_text` | filter |
| `course_captain_seo_indexable` | filter |
| `course_captain_settings_hints_v1` | filter |
| `course_captain_settings_register_fields_v1` | filter |
| `course_captain_settings_risks` | filter |
| `course_captain_settings_roles_html` | filter |
| `course_captain_settings_roles_save` | filter |
| `course_captain_settings_roles_tab` | filter |
| `course_captain_settings_rules` | filter |
| `course_captain_settings_transfer_providers` | filter |
| `course_captain_trusted_media_hosts` | filter |
| `course_captain_uninstall` | action |

Wichtige Verträge:
- `course_captain_loaded_v1` (Action, stabil; Argument `CourseCaptain\Contract\Api`). Erweiterungen registrieren sich erst danach.
- `course_captain_admin_menu_built_v1` (Action, stabil, R0-19 §4.2; E-832): Beschreibung in Abschnitt 7.5; R3-08 nutzt sie als Andockpunkt für Pro-Screens (Notenbuch, Tutorbewertung).
- `course_captain_cache_purge` (Action; `{scope, ids, urls}` nach Veröffentlichung oder Archivierung eines Kurses).
- `course_captain_internal_subscribers` (interne Outbox-Abonnenten; intern).
- `course_captain_settings_register_fields_v1` (Filter, stabil, SET-CC-01; Merkmal `settings.fields.v1`): Andockpunkt für Add-on-Felder des Einstellungsregisters. Rückgabe `array<string, array>` mit Schlüsseln `pro.<tab>.<feld>[.<unterfeld>]` (Kleinbuchstaben, Ziffern, `_`) und derselben Felddefinition wie im Kern (`type` aus `bool|int|page_id|enum|set|slug|string|text|color|email|url|ip_list|host_list|object`, `default`, optional `cap` `settings|admin`, `privacy` `public|internal|personal|secret`, `export` `true|false|never_env`, Typregeln `min`, `max`, `nullable`, `values`, `fields`, `strict`). Verworfen werden: andere Präfixe (Kernfelder sind nie ersetzbar), unbekannte Typen, ein `default`, der die eigene Prüfung nicht besteht, Objekte/Closures irgendwo in der Definition; `side_effects` werden geleert. Gelesen über `SettingsSchema::addon_fields()` (Ergebnis mit zusätzlichem `tab`). Der Kern speichert, zeigt, exportiert oder löscht diese Werte **nie** (Speicher, Oberfläche und Lizenzlogik bleiben im Add-on, R0-39).
- `course_captain_settings_hints_v1` (Filter, stabil, SET-CC-01, E-346 S1/S5; Merkmal `settings.hints.v1`): Hinweiszeilen am Ende eines Einstellungs-Tabs. Liste von `{id, tab, title, text, link}`; `id` `[a-z0-9_]{1,40}` (erste Registrierung gewinnt, max. 100), `tab` einer der Tabs der Einstellungsseite (auch `roles`), `title` ≤ 80 und `text` ≤ 300 Zeichen (reiner Text, bereits übersetzt), `link` leer, `https://…` oder eine Seite dieser Verwaltung. Alle anderen Schlüssel werden verworfen, Einträge mit Nicht-Text-Werten ganz. Die Kernliste ist leer (S5). Darstellung als graue Textzeile ohne Feld mit „Ausblenden“ (admin-post `ccap_settings_hint_dismiss`, Nonce `ccap_settings_hint_dismiss_<id>`); ausgeblendete IDs je Person und Website in der User-Option `course_captain_hints_dismissed` (Deinstallations-Manifest).
- Einstellungsdatei und Add-on-Felder (SET-CC-01): Ein Abschnitt `pro` gehört dem Add-on (eigener `TransferProvider` mit Schlüssel `pro` über `course_captain_settings_transfer_providers`) und wird ihm unverändert übergeben. Ohne diesen Anbieter lässt der Import den Abschnitt, Tabs `pro.<tab>` und `pro.*`-Schlüssel in Kern-Tabs unberührt und meldet sie unter `addon` (Hinweis `addon_kept`) statt als „unbekannt“.
- `course_captain_can_access` (Filter bei jeder Lernzugriffsentscheidung M-02; `bool $allowed, int $user_id, string $course_uid, string $scope, Decision $decision`; darf nur einschränken, E-84).
- `course_captain_settings_transfer_providers` (Filter, experimentell; `list<CourseCaptain\Settings\TransferProvider>`; zusätzliche Abschnitte der Einstellungsdatei neben `tabs`, z. B. Mailvorlagen; eingebaut `locks` und `roles`). Einstellungs-CLI: `wp course-captain settings list|get|set|export|import|reset` (Handbuch `docs/EINSTELLUNGEN.md`).
- `course_captain_country_profiles` (Filter, experimentell, SET-CC-07): Länderprofile `DE`, `AT`, `CH`, `EU`, `OTHER` aus `assets/data/country-profiles.json`; Rückgabe `array<ID, array<schlüssel, {value, legal?, reviewed?, open?}>>`. Schlüssel: bestehende Registerfelder `<tab>.<feld>` (nur exportierbare, nicht personenbezogene; nie `general.country_profile`) oder WordPress-Werte `wp.WPLANG`, `wp.timezone_string`, `wp.date_format`, `wp.time_format`, `wp.start_of_week`; `open.<name>` nur als Platzhalter mit `value: null` und `open: "E<n>"` (offene Inhaber-Entscheidung) oder `open: "operator"` (legt der Betreiber fest, z. B. `open.age_limit` → `enrollment.min_age`, E-386). `value: null` ohne `open` = kein Vorschlag (übersprungen). `legal: true` ohne `reviewed: true` erscheint als „ungeprüft“ mit Hinweis Rechtsprüfung. Vorschläge werden nie still übernommen: Vergleich Vorher/Nachher in Setup-Schritt 1 und Tab Allgemein, Übernahme je Wert oder alle (admin-post `ccap_country_profile_apply`, Nonce, `ccap_manage_settings`; WordPress-Werte nur mit `manage_options`; Werte mit Risiko-Bestätigung werden übersprungen), Audit `country_profile_applied` (Vorher/Nachher je Schlüssel), gewähltes Profil in `general.country_profile` (Export/Import).
- `course_captain_protected_file_sendfile` (Filter, experimentell, E-377, MED-016; `?array $headers` (Standard `null`), `string $path` (absoluter, geprüfter Pfad im geschützten Ordner), `array $media` (Zeile `ccap_media`)): erst nach der Rechteprüfung aufgerufen. Ein Header-Array wie `['X-Accel-Redirect' => '/protected/…']` (nginx `internal`-Location) oder `['X-Sendfile' => $path]` wird mit den Inhalts-Headern gesendet (Status 200, ohne `Content-Length`/`Content-Range`, Bereiche beantwortet der Webserver), PHP sendet dann keinen Inhalt. Ungültige Namen/Werte (Zeilenumbrüche) und Inhalts-Header (`Content-Type`, `Content-Disposition`, `Cache-Control`, CSP, `nosniff`) aus dem Filter werden verworfen; ohne gültigen Header streamt PHP wie bisher. Keine Einstellung.
- **Connector-Vertrag v1** (R3-01, E-430…E-434; Merkmal `connectors.v1`; Namensraum `CourseCaptain\Connector`, alle `@api`, stabil): Andockpunkt für Partner-Connectoren (WooCommerce, Voucher Captain, Mitgliedschaften – die Connectoren selbst liefert der Kern nicht). Ohne registrierten Connector ändert sich am Verhalten nichts.
  - `course_captain_register_connectors_v1` (Action, stabil; einmal je Request direkt nach `course_captain_loaded_v1`; Argument `ConnectorRegistry $registry`). `$registry->register( Connector $c )` liefert einen an diese ID gebundenen `ConnectorClient` oder `WP_Error ccap_validation_failed` (`reason`: `invalid_id`, `duplicate_id`, `invalid_capabilities`); eine abgelehnte Registrierung wirft nie und erscheint in der Diagnose.
  - Interface `Connector`: `id()` (`^[a-z0-9][a-z0-9-]{0,47}$`), `label()`, `version()`, `contract_range()` (z. B. `>=0.1 <2.0`, `^1.0`, `~1.2`; Klasse `ContractRange`), `detect_partner(): PartnerDetection` (`missing()`, `installed()`, `active( $version, $required = '' )`, `standalone()`; nur über dokumentierte Versions-APIs; `$required` = optionaler Partner-Versionsbereich in `ContractRange`-Syntax, z. B. `>=1.1.0 <2.0`: liegt die erkannte Version außerhalb, ist der Connector `active_incompatible/version_too_low` bzw. `version_too_high` mit Fehlerklasse `incompatible_contract`, `partner.required` = dieser Bereich, Befehle `ccap_incompatible_contract` mit `data.reason`, offene Zustellungen bleiben `pending` nach E-620; R3-19, E-660), `capabilities()` (`grant_source`, `event_subscriber`, `code_redeemer`, `flow_owner`), `health_check()` (`{ok, error_class?}`, ohne Personendaten). `GrantSourceConnector` ergänzt `grant_source_adapter(): GrantSourceAdapter` und `source_status_mapper(): SourceStatusMapper`; `EventSubscriber` ergänzt `subscribed_events()` (`['grant.*' => '1']`, Typ bzw. Präfix mit `*` → angenommener Schema-Major) und `handle( array $envelope )` (Envelope v1; `PermanentDeliveryError` = sofort `failed`, jede andere Exception = Wiederholung mit Backoff).
  - **Handshake und Zustände** (R0-19 §6, R0-34): Partner fehlt → `not_installed`, inaktiv → `inactive`, `contract_range()` passt nicht zu `COURSE_CAPTAIN_CONTRACT_VERSION` → `active_incompatible/connector_contract_mismatch` (Fehlerklasse `incompatible_contract`, Connector wird nie wieder aufgerufen), Ausnahme in der Erkennung → `failed/health_check_failed`, kompatibel → `active_compatible/not_enabled`; nach der Betreiberfreigabe `connected/ok`, `degraded/retries_pending|dead_letters_present`, `failed/dead_letter_threshold` (≥ 3 Dead-Letter in 60 min, E-311). Jeder Zustandswechsel feuert `course_captain_connector_status_changed( string $connector_id, string $from, string $to, ?string $error_class )` (Action, stabil; `$from` = `new` bei der ersten Erkennung) und schreibt Audit `integration_status_changed`. Erkennung bei jedem Statusaufruf und stündlich (`ccap_hourly`, Schritt `connectors`).
  - **Betreiberfreigabe** (Kap. 33): `ConnectorRegistry::enable( Actor $actor, string $id, array $privacy_tags = [] )`, `disable( Actor, $id, $reason )`, `test( Actor, $id )` (Cap `ccap_manage_integrations`; Connector-Akteure nie), `statuses( Actor )` (Cap `ccap_view_system_status`). Zusätzliche Event-Klassen `learning_progress`, `assessment_result`, `certificate` nur mit Freigabe (E-120); `personal_ref`/`access_state` sind mit der Freigabe dabei. Abschalten nimmt nichts zurück. Audit `integration.enabled`/`integration.disabled`. WP-CLI `wp course-captain integrations enable <id> [--privacy-tags=a,b]`, `integrations disable <id> [--reason=…]`, `integrations test <id>`; Admin „Systemstatus → Integrationen“ mit Bereich „Connectors“ (Vertrag, letzte angenommene Kommunikation mit Correlation-ID, letzter Fehler, Aktionen).
  - **Befehle** `ConnectorClient::command( array $command ): array|WP_Error` (wirft nie). Envelope v1: `command` (`grant.create`, `grant.revoke`, `grant.suspend`, `grant.resume`, `source.sync`), `schema_version` (`1.x`; anderer Major → `ccap_incompatible_contract`), `idempotency_key` (`^[A-Za-z0-9][A-Za-z0-9._:\-]{7,63}$`, eindeutig je Connector), optional `correlation_id`/`causation_id` (UUID; ohne Angabe neu erzeugt), `object_version` (Quellrevision, int ≥ 0), `occurred_at`, `payload` mit `source_type` (nur der eigene des Adapters, sonst `ccap_source_not_allowed`; nie `manual`, `group_seat`, `free_enrollment`), `source_reference` (≤ 191) und je Befehl `user_id`, `course_id` oder `course_uid`, `module_id?`, `source_line?`, `scopes?`, `duration_days?`, `renewal_mode?`, `reason_code?` (`[a-z0-9_]{1,64}`). Ergebnis `{success, code, replayed, command, idempotency_key, correlation_id, grant_uids[] …}` mit `code` `created|duplicate|updated|unchanged|stale`. Gleicher Schlüssel + gleicher Inhalt → gespeichertes Ergebnis mit `code: duplicate`, `original_code`, `replayed: true`, ohne Wirkung; anderer Inhalt → `ccap_idempotency_conflict` (409); dauerhaft abgelehnte Befehle werden als derselbe Fehler wiederholt, wiederholbare (`retryable: true`, z. B. `ccap_temporarily_unavailable` bei Quellfehlern, `ccap_request_in_progress`) laufen beim nächsten Aufruf erneut. Ein Befehl mit kleinerer `object_version` als der neueste verarbeitete derselben Quelle (`source_type:source_reference`) wird mit `code: stale` ohne Wirkung quittiert. Fehler tragen `data.status`, `data.error_class`, `data.retryable`, `data.correlation_id`. Ohne Freigabe `ccap_feature_unavailable` (`reason: not_enabled|partner_inactive`). Alle Ereignisse eines Befehls (Outbox, `ccap_grant_event`) tragen seine `correlation_id`/`causation_id`, Akteur `connector:<id>`.
  - **Abfragen** `ConnectorClient::query( string $query, array $args ): array|WP_Error` (`schema_version` 1.0): `contract` (Vertrag, Befehle, Zustand), `grants` (`source_reference`; nur Grants der eigenen Quelle: `grant_uid`, `status`, `course_id`, `module_id`, `source_line`, `valid_from`, `valid_until`, `user_ref`; additiv seit R3-06, Merkmal `connectors.source_groups.v1`, E-687: `groups[]` = quellgebundene Platzgruppen derselben Referenz mit `group_uid`, `source_line`, `status`, `seats`, `occupied` (aktive und offene Einladungen), `owner_ref` (`user:<id>` oder `null`), `valid_from`, `valid_until`, `source_revision`, `targets[{course_id, module_id, scopes}]` – frisch gelesen, kein Zugriff auf Course-Tabellen nötig; im Kern `GroupService::find_by_source( $source_type, '{reference}:{line}' )`, intern, kein `@api`), `command` (`idempotency_key`; Zustand eines eigenen Befehls).
  - **Soll-Grants** (`SourceStatusMapper::desired_grants()`, Pull-Weg `source.sync`; E-482, E-503): `target_status` `active|pending|suspended|expired|revoked|failed` (`failed` beendet nur einen bestehenden Grant, z. B. `pending_confirmation` nach Zeitablauf; nie Neuanlage, `revoked` auf einem `failed`-Grant ändert nichts); ein unbekannter Quellstatus liefert `no_change` (nichts ändern, K-02). Optional je Soll-Grant: `reactivate: true` – `active` auf einem beendeten (`expired`/`revoked`) Grant legt eine neue Quellrevision an (E-29, Grund `reactivated`) statt `ignored`; `sync_valid_until: true` – die Quelle führt das Ende selbst, `valid_until` (auch `null`) wird auf `active`/`suspended`-Grants übernommen (Grant-Event `extended`, Outbox `grant.extended`), außer ein Betreiber hat das Ende per Verlängerung gesperrt. Ein beendeter Grant wird nie erneut beendet (`expired`/`revoked` darauf ändert und protokolliert nichts).
  - **Rücknahme nur bestimmter Widerrufe und Quell-Gruppen** (R3-02, E-462; optional, additiv): `reactivate_after` (Liste von Gründen) – `reactivate` erneuert nur einen Grant, dessen `revocation_reason` in der Liste steht (z. B. `item_refunded`), ein manueller oder fremder Widerruf wird nie von der Quelle aufgehoben; `reactivate_reason` – Grund der neuen Revision (Standard `reactivated`, z. B. `refund_reversed`). Ergebnisschlüssel `groups` – platzbasierte Positionen einer Quelle als Gruppe statt Grant (`source_line`, `owner_user_id`, `name`, `seats`, `targets`, `target_status` `active|suspended|revoked`, `reason_code`, `valid_until`, `reactivate`); der Reconciler wendet sie über `GroupService::sync_source_group()` an (Gruppenschlüssel `source_type` + `{reference}:{source_line}`, Anlage beim ersten `active`, Plätze nach R0-09 §4.4 reduziert, Status an die Seat-Grants weitergereicht, Besitzerwechsel mit Audit, beendete Gruppe nur mit `reactivate` als neue Revision). Ohne die Schlüssel bleibt das Verhalten unverändert.
  - **Ausgehende Events** über die bestehende Outbox: verbundene `EventSubscriber` erhalten Zustellungen `connector:<id>` (at-least-once, Reihenfolge nach `object_version`, Backoff/Dead-Letter wie intern). Vom Betreiber abgeschaltete Connectoren haben keinen Handler, offene Zustellungen enden als `skipped/disabled`. Ein freigegebener Connector, der gerade nicht austauschen kann (Add-on nicht geladen, Partner deaktiviert oder entfernt, nach einem Update `active_incompatible`), wird angehalten: offene Zustellungen bleiben `pending` bis zur Rückkehr, höchstens bis zur Aufbewahrungsgrenze (30 Tage, dann Dead-Letter `retention`); die Freigabe bleibt bestehen (R3-11, E-620).
  - **Code-Einlösung** (R3-04, E-500; R0-19 R-52, §3.4; E-279): Interface `CodeRedeemer extends GrantSourceConnector` mit `redeem_code( int $user_id, string $code, array $context ): array|WP_Error` (`$context`: `course_id`, `course_uid`, `correlation_id`; Erfolg `{status: redeemed|pending, code: created|duplicate, source_reference}`, Fehler mit `ccap_code_*`-Code, `data.status`, `reason`, `retry_after`, `partner_code`). Fähigkeit `code_redeemer` nur zusammen mit `grant_source` und dem Interface (sonst `invalid_capabilities`). Solange ein Redeemer registriert ist, gibt es die Route **`POST /me/codes/redeem`** (angemeldet, Cookie + `X-WP-Nonce`; `Idempotency-Key` UUID Pflicht, sonst 428; Body `{code (1–300), course_uid?}`; Antwort `{status: redeemed|pending, code: created|duplicate, grant_uids[], course_uid}`); ohne kompatiblen und freigegebenen Redeemer `404 ccap_feature_unavailable`. Rate-Limit `code_redeem` 10 je Konto und 30 je IP und Stunde, fail-closed (`503 ccap_temporarily_unavailable`, `reason: limiter_unavailable`, E-46). Nur `redeemed` wird zum Idempotenzschlüssel gespeichert (Wiederholung → `code: duplicate`); abgelehnte oder `pending`-Antworten geben den Schlüssel frei. Der Code wird nie gespeichert. Neue Katalogcodes (R0-19 §3.4): `ccap_code_invalid` (422, `reason: unknown|not_redeemable|insufficient_balance|invalid_request`), `ccap_code_expired` (410, `expired|voided`), `ccap_code_not_yet_valid` (422), `ccap_code_already_used` (409), `ccap_code_in_progress` (409, `retry_after`), `ccap_code_wrong_target` (422, `target_unavailable`), `ccap_code_not_allowed` (403), `ccap_partner_error` (502, `details.partner_code`); `ccap_rate_limited` mit `details.bucket = code_redeem`. Der Voucher-Captain-Connector selbst ist Pro (E-53) und liegt in captain-pro (`addons/course-captain-pro`).
  - Site-Health-Test `course_captain_connectors`, Systemstatus-Prüfung `connectors`, Abschnitt `connectors` im Diagnosepaket (IDs, Versionen, Zustände, letzte Annahme, letzter Fehler, Inbox-Zähler; nie Payloads, Personenbezug oder Ausnahmetexte).
  - **Monitoring und Support-Recovery** (R3-10, E-540…E-545): Gesundheit eines freigegebenen Connectors aus Schwellen (Filter `course_captain_connector_health_thresholds`, experimentell; Standard `consecutive_failures` 10, `failed_tests` 3, `dead_letters_per_hour` 3, `stale_minutes` 15). Vorrang: `failed/auth_failed` (letzter ausgehender Fehler `auth_failed`) > `failed/dead_letter_threshold` (≥ 3 neue Dead-Letter `dead`/`failed` in 60 min seit dem letzten erfolgreichen Test) > `failed/consecutive_failures` (ausgehende Fehler in Folge: Zustellungen, Tests, Connector-Aufrufe; eingehende Befehlsfehler zählen nicht) > `failed/health_check_failed` (3 Tests in Folge) > `degraded/paused_by_admin` > `degraded/dead_letters_present` > `degraded/queue_stale` (nie versuchte Zustellungen älter als 15 min und letzter Erfolg älter) > `degraded/retries_pending`. Ein pausierter oder `failed` Connector wird vom Dispatcher übersprungen (`ConnectorRegistry::halted_subscribers()`; Zustellungen bleiben `pending`, Befehle laufen weiter); ein erfolgreicher Verbindungstest beendet die Fehlerserie und startet das Dead-Letter-Fenster neu. `status()` enthält zusätzlich `paused` und `health` (nur Zähler und Zeiten). Dienst `CourseCaptain\Ops\ConnectorRecovery`: `failures()` (#22; nur Metadaten: Event-Typ, Event-ID, Correlation-ID, Fehlerklasse, Versuche, Zeiten, „Person betroffen“ ja/nein – nie Payload, Fehlertext, `user_ref`, Objekt-ID), `retry()` (#20; einzeln oder alle, höchstens 1 000, höchstens 5 manuelle Wiederholungen je Zustellung, gleiche Event-ID), `discard()` (#20 + #23, Begründung ≥ 10 Zeichen, `skipped/discarded`), `pause()` (#20, Begründung)/`resume()`, `reconcile()` (#20 + #23; fragt den `GrantSourceAdapter` des Connectors nach dem Snapshot einer Quellreferenz oder von bis zu 200 bekannten Referenzen je Lauf und wendet ihn über den `GrantReconciler` an; Cursor `next` = interne Grant-ID). Fremde Zustellungs-IDs → `ccap_not_found`; unzulässiger Zustand → `ccap_integration_state_invalid` (409). Admin: Systemstatus → Integrationen → „Zustand und fehlgeschlagene Ereignisse“ (`connector=<id>`), Nonce je Aktion und Connector. CLI `wp course-captain integrations health|failures|retry|discard|pause|resume|reconcile <id>`. Alarmierung: Hinweis im Admin (failed, Pause > 7 Tage, Dead-Letter > 24 h), Site Health mit Dead-Letter-Zahl, Mail an die Website-Administration beim Wechsel nach `failed`, gebündelt höchstens einmal je 24 h, ohne Personendaten; Ausgangsmodus `off` und Haltemodus senden nichts.
  - **Vertragskompatibilität** (R3-12, E-580…E-584): öffentlicher **Ereigniskatalog** `CourseCaptain\Event\EventCatalog` (Version 1.0, `@api`): nur Katalogtypen erreichen Connectoren (`assignment.*` bleibt intern); Snapshots `docs/api/events.v1.json` (Envelope-Felder, Datenklassen, je Typ Schema-Version, Objekttyp, `privacy_tags`, Pflicht-/optionale Payload-Schlüssel, Stabilität) und `docs/api/event-envelope.v1.schema.json` (JSON Schema 2020-12). `EventCatalog::validate( $envelope )` liefert Vertragsverstöße, `EventCatalog::evolution( $vorher, $nachher )` Bruch-/Additivbefunde. **Evolution:** Minor nur additiv – Abonnenten MÜSSEN unbekannte Felder ignorieren; Befehle werden mit jedem `1.x` und unbekannten Feldern angenommen, ein anderer Major ist `ccap_incompatible_contract`; Bruch (Major) = Typ/Schlüssel entfernen, Pflicht → optional, Objekttyp ändern, Datenklasse hinzufügen; ein neuer Major läuft bis Fristende (§1) parallel. **Zustellkontext:** Interface `ContextAwareSubscriber extends EventSubscriber` mit `handle_delivery( array $envelope, DeliveryContext $context )`; `DeliveryContext` (`delivery_id` stabil über Retry und Replay, `event_id`, `subscriber_id`, `attempt`, `manual_retries`, `is_redelivery()`). **Webhook-Signatur** (nur Vertrag und Testvektoren, Transport ist Pro): `docs/api/webhook-signature.v1.json` (`X-CC-Signature: t=<unix>,v1=<hex>`, HMAC-SHA256 über `<t>.<Body>`, ±300 s, Rotation, `X-CC-Event-Id`, `X-CC-Delivery-Id`). **Replay** `ConnectorRecovery::replay( Actor, $id, $since, $types, $include_delivered, $reason, $after = 0, $request_key = '' )` (#20 + #23, Begründung): legt fehlende Zustellungen an und setzt `failed|dead|skipped` auf `pending`, zugestellte nur mit `$include_delivered`; immer dieselbe `event_id`; nicht freigegebene Datenklassen → `skipped/privacy_not_granted`; höchstens 10 000 je Lauf, Cursor `next`; nicht bei Pause. Audit `deliveries_replayed`. `ConnectorRegistry::delivery_decision( $id, $type, $tags )` (`deliver|privacy_not_granted|not_subscribed|not_enabled`). CLI `wp course-captain integrations replay <id> --since=<datum> [--types=grant.*,…] [--include-delivered] --reason=<text> --yes [--after=<cursor>]`. Öffentlicher Hook `course_captain_event_v1` und Pull-API bleiben Pro (E-580); `supports('events.v1')` bleibt `false`.
  - **Suite-Providerstatus** (R3-16, E-585…E-587): `CourseCaptain\Ops\ProviderStatus::all( Actor, $detected_only = true )` und `::one( Actor, $id )` (#22; Connector-Akteure nie) liefern je Partner/Connector das Schema `ProviderStatus` 1.0: `provider_id`, `label`, `kind`, `state`, `state_reason`, `state_label`, `state_since`, `checked_at`, `contract {course, connector_range, partner, partner_version, required, compatible}`, `connector {version, capabilities}`, `opt_in`, `paused {since, by_role}`, `last_accepted_event {at, event_type, event_id, schema_version, correlation_id}`, `last_inbound {at, command, schema_version, result, correlation_id}`, `last_error {at, error_class, error_code, error_id, correlation_id}`, `queue {pending, retry_wait, dead_letters}`, `privacy {class}`, `partner_reported` (immer `null`: kein Partner-Status wird gelesen); `skipped {count_30d, by_reason}` nur mit #20. Nur Daten des Kerns, nie Partner-Tabellen/-Optionen, Payloads, Personenbezug oder Fehlertexte. Gleicher Datensatz in REST `GET /integrations` (`{schema_version, contract_version, items[]}`, `filter=all` zeigt auch nicht installierte Partner) und `GET /integrations/{connector}` (`no-store, private`; 401/403/404 im Fehlerformat), in `wp course-captain integrations providers [--all] [--format=json]` und im Systemstatus → Integrationen → „Suite-Providerstatus“. Status-Audit `integration_status_changed` höchstens einmal je Connector und Zielzustand in 10 min (Kontext `suppressed`; die Action feuert weiter bei jedem Wechsel). Verbindungstest aus dem Admin höchstens 10-mal je Connector und Stunde (`429 ccap_rate_limited`, `bucket: integration_action`; CLI ausgenommen).
  - **Übernahme nativer Abläufe und Fallback** (R3-17, E-640…E-646; Merkmal `connectors.flow_owner.v1`): Fähigkeit `flow_owner` nur zusammen mit `event_subscriber` und dem Interface `FlowOwnerConnector extends Connector, EventSubscriber` mit `owned_flows(): array<string, string>` (Ablauf → Ablauf-Major `1`, z. B. `['mail.access_granted' => '1']`; sonst `invalid_capabilities`). **Geschlossene Liste** `FlowOwnership::FLOWS` (Version 1): `mail.access_granted` (`access.changed`), `mail.access_expired` (`grant.expired`), `mail.seat_claimed` (`seat.claimed`), `mail.course_completed` (`course.completed`), `mail.grading_completed` (`exam.reevaluated`). Alles andere bleibt **immer** beim Kern (`FlowOwnership::NATIVE_ONLY` mit Grund: Einladung mit Einlöse-Token, Pflichtmitteilungen zu Zertifikat/Versuch, Aufgaben-Mails mit internen Ereignissen, Test- und Betriebsmails, Grant-Zustände, Fortschritt, Zertifikatsausstellung, Aufbewahrung). Unbekannte, native oder fremde Majors werden ignoriert (`invalid_key`, `unknown_flow`, `native_only`, `incompatible_flow_version`, `not_wired_yet`) und angezeigt, nie als Registrierungsfehler. **Wirksam** ist eine Übernahme nur, solange (1) der Betreiber sie für genau diesen Connector angenommen hat (`FlowOwnership::accept( Actor, $id, $flow )` / `withdraw( Actor, $id, $flow|'*' )`, Cap `ccap_manage_integrations`, Audit `integration.flow_accepted`/`integration.flow_withdrawn`; ein Ablauf hat höchstens einen Übernehmer, sonst `409 ccap_conflict`; `ccap_integration_state_invalid` mit `reason`, wenn der Connector ihn gerade nicht übernehmen kann), (2) der Connector registriert, kompatibel, freigegeben, nicht pausiert und nicht `failed` ist, den Ablauf mit Major 1 erklärt und das auslösende Ereignis erhält (Abo und Datenklassen). Abschalten des Connectors beendet alle Annahmen; Abwesenheit (abgelaufene Lizenz, Add-on deaktiviert), Inkompatibilität oder Partner inaktiv lassen die Annahme stehen, wirken aber nativ. **Je Vorgang:** der Kern unterdrückt seine Mail erst, wenn der Connector den Vorgang mit `ConnectorClient::claim_flow( string $flow, string $event_id, string $decision = 'take'|'decline' )` beansprucht hat (Ergebnis `{schema_version: "1.0", flow, event_id, outcome, owner: connector|course|null, correlation_id}`; `outcome` `claimed`/`already_claimed` = der Connector handelt, `native` = der Kern hat gehandelt oder handelt, `declined`, `no_action`; Fehler `ccap_invalid_param` (400, auch `reason: event_mismatch`), `ccap_not_found` (404), `ccap_integration_state_invalid` (409, `reason` = Blocker oder `not_accepted`), `ccap_internal_error` (500, `retryable`); wirft nie, idempotent). Beanspruchung und nativer Versand bewegen dieselbe Zeile `ccap_notification` per CAS aus `queued`/`retry_wait` – genau einer handelt. Bis dahin wartet die Zeile als `retry_wait/handover_pending` (Prüfung alle 300 s, kein Versuch gezählt); der Kern sendet selbst, sobald der Übernehmer nicht mehr wirksam ist, keine Zustellzeile hat, seine Zustellung `failed`/`dead`/`skipped` endete, ablehnt oder nach 3 600 s nicht beansprucht hat (`reason_code` der gesendeten Zeile `fallback:<grund>`); beanspruchte Zeilen stehen als `suppressed/handed_over` mit `lock_owner = connector:<id>`. Diagnose: `ownership_claims[]` im Providerstatus (`{flow, state: proposed|accepted|rejected, since, by_role, effective, reason}`, R0-34), Bereich „Übernahme von Course-Captain-Abläufen“ in der Connector-Detailseite (Formulare nur mit #20, Annahme mit Bestätigung, Nonce je Aktion und Connector), Admin-Hinweise `ccap_flow_handover`/`ccap_flow_fallback` (E-259), CLI `wp course-captain integrations flows <id> [--accept=<flow>|--withdraw=<flow>] [--format=json]`. Option `course_captain_flow_handover` (nicht autoload, Deinstallations-Manifest). **Reserviert, nicht umgesetzt:** Befehle `course.enroll`/`course.revoke` (F-24, E-570, E-646) kommen erst mit einem MINOR der Suite-Spezifikation.
  - **Connector-Einstellungen und Partnerdiagnose** (R3-14, R0-04 K-11, R0-27 SET-127; Merkmale `connectors.settings.v1`, `connectors.diagnostics.v1`): optionale Interfaces ohne Fähigkeitsschlüssel. `ConfigurableConnector extends Connector` mit `settings_fields(): array` (Schlüssel `^[a-z][a-z0-9_]{0,39}$` → `type` aus `bool|int|enum|set|string|text|email|url|host_list`, `default`, `label`, optional `description`, `min`, `max`, `values`, `labels`, `secret`; höchstens 30 Felder; ungültige Definitionen werden verworfen und auf der Seite genannt). Der Kern zeigt die Felder auf der Connector-Seite unter Systemstatus → Integrationen **nur, solange der Connector registriert ist**, prüft sie mit den Regeln des Einstellungsregisters (ein ungültiges Feld lehnt alles ab: `ccap_invalid_param` mit `data.fields`; nicht gesendete Felder behalten ihren Wert), speichert sie in der Option `course_captain_connector_settings` (nicht autoload, bleibt ohne Connector erhalten, Deinstallation löscht sie), schreibt Audit `integration.settings_changed` mit den geänderten Schlüsseln ohne Werte und feuert `course_captain_connector_settings_changed( string $connector_id, list<string> $changed )` (Action, experimentell). Lesen: `CourseCaptain\Connector\ConnectorSettings::values( $id )`; Schreiben `::save( Actor, $id, array )` nur mit `ccap_manage_integrations` (#20; CLI ja, Connector-Akteure nie), Formular mit Nonce je Connector (`ccap_integration_settings_<id>`). Geheimnisse (`secret`, nur Typ `string`) liest der Kern ausschließlich aus der Konstante `COURSE_CAPTAIN_<ID>_<SCHLÜSSEL>` (E-87), speichert und zeigt sie nie. `DiagnosticConnector extends Connector` mit `diagnostics(): list<{id, status: good|recommended|critical, label, detail?}>`: höchstens 20 Prüfungen, Klartext gekürzt, auf der Connector-Seite als „Partnerdiagnose“; im Diagnosepaket nur `partner_checks[]` mit `id`/`status` und `settings_keys[]`; eine Ausnahme wird zu einer kritischen Zeile `diagnostics_failed` ohne Meldungstext.
  - **Admin-Diagnose der Integrationen** (SUITE-109/SEAM-105, E-740…E-744): `CourseCaptain\Ops\IntegrationHelp` (intern) übersetzt jede Fehlerklasse des Connector-Vertrags (`incompatible_contract`, `not_configured`, `auth_failed`, `timeout`, `network`, `rate_limited`, `partner_error`, `validation`, `hold_mode`, `internal`, `retention`, `conflict`, `not_allowed`; Unbekanntes = `internal`) in Bezeichnung, Erklärung, nächsten Schritt und Retry-Hinweis (`auto`, `after_fix`, `never`) und nennt je Zustand den nächsten Schritt; angezeigt im Suite-Providerstatus, auf der Connector-Detailseite (Abschnitt „Letzter Fehler“, Spalte Fehlerklasse) und in `wp course-captain integrations health <id>` (Zeilen `Last error:`, `What to do:`, `Next step:`). REST unverändert (Klassencodes bleiben maschinenlesbar). **Supportexport je Integration** (R0-34 §5): `Diagnostics::integration( Actor, $id )`/`export_integration( Actor, $id )` (Cap `ccap_view_system_status`, unbekannte ID `ccap_not_found`), admin-post `ccap_ops_integration_export` mit Nonce `ccap_ops_integration_export_<id>`, WP-CLI `wp course-captain diagnostics --integration=<id> [--output=<datei>]`. Inhalt: `manifest` (`scope: integration`, `provider_id`, Prüfsummen), `versions`, `environment`, `health` (nur H-25, H-26, H-28, H-34, `connectors`) und genau ein Eintrag `integrations[]` = Providerstatus-Datensatz + `last_success`/`last_failure` (Referenzen mit maskierten E-Mail-Adressen, gescrubbt), `help {next_step_for, error_class, retry}`, `failures[]` (höchstens 50, nur Metadaten wie `ConnectorRecovery::failures()`), `status_history[]` und `actions_history[]` (je höchstens 20 Audit-Einträge zur Integration: Aktion, Zeit, Akteurtyp, Zähler/Klassen/Rollen aus einer Allowlist; **nie** Begründungstext, Personen, IDs-Listen). Höchstens 1 MB, `failures[]` wird zuerst gekürzt (`failures_truncated`). Audit `diagnostics_exported` am Objekt `integration`. Verbindungstest (IA-02) schreibt jetzt Audit `integration_tested` (`ok`, `error_class`).
- `course_captain_csp_frame_hosts` (Filter, experimentell; `list<string> $hosts` ohne Schema: weitere Hosts für `frame-src` der Content-Security-Policy des Lernbereichs, SET-CC-10; ungültige Hostnamen werden verworfen).

Einstellungen dieses Standes (Register `SettingsSchema`, SET-CC-04/-09/-10/-16/-18/-22/-23): `display.logo_id` (int, nicht exportiert), `display.accent_color` (`#rrggbb` oder leer; Kontrast zu Weiß ≥ 4,5:1, sonst Feldfehler `contrast`), `display.button_labels` (`enroll`, `complete`, `start_exam`, `submit_exam`, je ≤ 40 Zeichen, leer = übersetzter Standard), `display.require_transcripts` (bool, Standard aus; VAL-144 Hinweis bzw. Blocker), `display.accessibility_page_id` (Seite, Link im Fuß des Lernbereichs), `advanced.log_level` (`error|warning|info|debug`, Standard `warning`, `info`/`debug` fallen nach 7 Tagen zurück, nie exportiert), `advanced.error_log_days` (1–365, 30), `advanced.debug_file_days` (1–30, 7). `privacy.csp_mode` (`enforce|report_only`) wirkt jetzt als Header `Content-Security-Policy` bzw. `Content-Security-Policy-Report-Only` auf allen Seiten des Lernbereichs. Videoaktivität: neue Einstellungen `transcript` (Text ≤ 100 000 Zeichen) und `transcript_url` (https). Mailtexte: Admin-Seite `admin.php?page=course-captain-mail-texts` (admin-post `ccap_mail_text`, `ccap_mail_text_export`), Exportformat `{format: "course-captain-mail-templates", format_version: 1, templates: {<typ>: {<locale>: {subject, body_html, body_text}}}}`.

Einstellungen SET-CC-06/-08 (Register `SettingsSchema`, keine REST-Routen, keine neuen Hooks): Feldtyp `url` (absolute `http`/`https`-Adresse mit Host, ≤ 2000 Zeichen, ohne Leerzeichen und ohne Zugangsdaten; leer erlaubt; Feldfehler `url`), auch für Add-on-Felder. `general.legal_links` (Objekt `imprint`, `terms`, `withdrawal`, `privacy`, je `url`, Standard leer, Markierung `legal_review`; keines ist Pflicht; `privacy` leer = Datenschutzseite von WordPress): Links im Fuß des Lernbereichs (`<nav aria-label>` mit Liste) und im Fuß aller Mails, nur wenn gesetzt; Mail-Platzhalter `{{imprint_url}}`, `{{terms_url}}`, `{{withdrawal_url}}` für alle Mailarten, `{{privacy_policy_url}}` folgt jetzt `general.legal_links.privacy`; nicht gesetzte Links werden zu leerem Text. Zertifikate: `certificates.default_validity_days` (1–3650 oder `null` = unbegrenzt; nur Nachweise ohne eigene Gültigkeit), `certificates.expiry_notice_days` (1–365, 30; Hinweis „recertify“ in `GET /me/certificates`), `certificates.paper_format` (`a4|letter`), `certificates.language` (`site|learner|fixed`) und `certificates.fixed_locale` (installierte Sprache, Feldfehler `locale`). Neue Zertifikate speichern `valid_until`, `locale.ui` und das optionale Snapshot-Objekt `layout {paper, language}` (Snapshot `format_version` bleibt 1); ausgestellte Zertifikate ändern sich nicht.

Einstellungen SET-CC-03/-07/-08/-17 (E-383…E-386, Register `SettingsSchema`): `enrollment.withdrawal_consent` (bool, Standard aus), `enrollment.withdrawal_consent_text` (Text ≤ 1000, leer = Standardtext), `enrollment.min_age` (1–99 oder leer = keine Grenze) – alle drei mit `legal_review = 'unreviewed'` (Markierung „ungeprüft – Rechtsprüfung“ im Formular und im Handbuch). `certificates.number_scheme` (SET-CC-08): Umsetzung von main, siehe Abschnitt Nummernschema unten (E-820…E-824). Selbstanmeldung (`POST /courses/{course}/enrollment` und Formular im Kursraum): ist eine Bestätigung verlangt, braucht eine neue Einschreibung `confirm_withdrawal` bzw. `confirm_min_age` (truthy), sonst `422 ccap_validation_failed` mit `reason: confirmation_required` und `errors {confirm_withdrawal|confirm_min_age: required}`; gespeichert in `ccap_grant.meta.confirmations.<withdrawal|min_age> {confirmed_at, text, version (sha256: + 16 Hex des Texts), locale[, min_age]}`, Audit `grant.self_enrolled` mit `confirmations {art: version}`, Datenexport-Gruppe `cc-enrollment-confirmations`.
- `course_captain_enrollment_confirmation_text` (Filter, experimentell, SET-CC-03/-17): `string $text, string $kind ('withdrawal'|'min_age'), int $course_id, string $context ('enrollment'|'checkout')`; Rückgabe der angezeigte und gespeicherte Text (leer oder kein String = Kerntext). Ein Shop-Add-on zeigt damit seinen Kassentext oder liest den Kerntext über `EnrollmentConfirmations::text( $kind, $course_id, 'checkout' )`; der Kern enthält keinen Kassen-Code.

## 5. Shortcodes und Blöcke

| Kennung | Art | Hinweis |
|---|---|---|
| `[ccap_protected course="ID"]…[/ccap_protected]` | Shortcode | geschützter Abschnitt; `[course_captain_protected]` ist ein veralteter Alias |
| `[ccap_learning_link]` | Shortcode | Link in den Lernbereich |
| `[ccap_access]` | Shortcode | Zugangsstatus |
| `[ccap_privacy_request]` | Shortcode | Self-Service-Formular für Export-/Löschantrag (angemeldet; Bestätigung per Mail, GET zeigt nur den Bestätigungsknopf) |
| `course-captain/course-catalog` | Block (`apiVersion` 3, `version` 1.1.0) | dynamisch; `orderBy` leer (Vorgabe) = Website-Einstellung `display.catalog_sort`, Karteninhalt nach `display.card_elements` |
| `course-captain/learning-link` | Block (`apiVersion` 3, `version` 1.0.0) | dynamisch |
| `course-captain/certificate-verify` | Block (`apiVersion` 3, `version` 1.0.0) | Verifikationsformular |

## 6. Geplant (nicht Teil des aktuellen Vertrags)

- `Idempotency-Key`-Header (CT-04)
- JSON-Schema je Route mit `x-cc-stability`
- UUID-Pfadparameter für Autorenrouten (derzeit numerische IDs)
- WP-CLI `wp course-captain …`
- PHP-API `course_captain_<verb>_<objekt>_v1()`
- öffentliche Event-Hooks `course_captain_event_v1`, Pull-API und Webhook-Transport (Pro, E-38, E-580); Katalog, Evolutionsregeln, Zustellkontext und Signaturvertrag (R3-12) sowie der Connector-Vertrag v1 (R3-01) sind oben beschrieben

## 7. Erweiterungsnähte P2 (Zertifikatsnummern, Zertifikatsvorlagen, Ergebnisse, Grant-Ereignisse 1.1, Admin-Menü)

Neutrale Andockpunkte des Kerns für Erweiterungen (z. B. Notenbuch K-05 und Zertifikatsdesigner K-06 von Course Pro). Der Kern enthält keine Pro-Funktion; ohne Erweiterung ändert sich nichts. Entscheidungen E-820…E-834 (`docs/r0/ENTSCHEIDUNGEN.md`), Nachweis `docs/r3/P2-pro-seams-nachweis.md`. Der Vertrag bleibt `0.1.0` (Vorabversion); jede Naht ist über `Api::supports( $merkmal )` abfragbar (E-833):

| Merkmal | Naht |
|---|---|
| `certificates.number_scheme.v1` | Einstellung `certificates.number_scheme`, Klasse `CertificateNumber` |
| `certificates.template.v1` | Filter `course_captain_certificate_template_v1`, Klasse `CertificateTemplate` |
| `results.v1` | `Api::results()` → `CourseCaptain\Contract\Results` |
| `events.catalog.1_1` | Ereigniskatalog 1.1 (`grant.*` mit `course_uid`, `reason`) |
| `connectors.grant_query.v1` | Connector-Abfrage `grant` |
| `admin.menu_built.v1` | Action `course_captain_admin_menu_built_v1` |

### 7.1 Zertifikatsnummern (SET-CC-08, E-384)

Einstellung `certificates.number_scheme` (Zeichenkette, höchstens 40 Zeichen, Standard leer). Leer = bisherige Nummer `CC-XXXX-XXXX` aus der Zertifikats-UID. Platzhalter: `{SEQ}` genau einmal (laufende Nummer), `{SEQ:n}` mit n = 1…9 füllt mit Nullen auf mindestens n Stellen auf (längere Nummern werden nie gekürzt), `{YEAR}` höchstens einmal (Ausstellungsjahr in der Zeitzone der Website; mit `{YEAR}` beginnt die laufende Nummer jedes Jahr bei 1). Übrige Zeichen nur `A–Z a–z 0–9 . _ / # -`. Ungültige Muster lehnt das Speichern mit Regel `number_scheme` ab.

- Vergabe in der Ausstelltransaktion: Zählerzeile `ccap_counter` (`certificate_no` bzw. `certificate_no:<Jahr>`) wird zuerst gesperrt (`SELECT … FOR UPDATE`) und erhöht; parallele Ausstellungen warten, ein Rollback gibt die Nummer zurück (keine Lücken durch Fehler). `ccap_certificate_number` hält Nummer ↔ Zertifikat mit eindeutigen Schlüsseln (Nummer, Zertifikat, Zähler+Folgenummer). Vorhandene Nummern (z. B. nach Musterwechsel) und Nummern im alten Format `CC-XXXX-XXXX` werden übersprungen.
- Die Nummer steht im versiegelten Snapshot (`display_id`); Korrekturen übernehmen sie, Widerruf und Löschung geben sie nie frei. Bereits ausgestellte Zertifikate behalten ihre Nummer; Prüfung (Token/UID) unverändert.
- PHP: `CertificateNumber::valid( $schema )`, `format( $schema, $jahr, $folge )`, `example( $schema )`, `uid_of( Database, $nummer )` (stabil ab Merkmal `certificates.number_scheme.v1`).

### 7.2 Zertifikatsvorlagen-Naht (K-05/K-06)

Filter `course_captain_certificate_template_v1( ?array $vorlage, array $kontext )` (stabil). Kontext: `course_id`, `course_uid`, `evidence_type`, `locale` (keine Personendaten). Gefragt wird nur bei der Erstausstellung, vor der Transaktion; Korrektur, Prüfung, Widerruf und alte Zertifikate fragen nie (sie behalten `template_uid`, `version`, `kind`, `definition_hash` und Spalte `template_version`).

Antwort (sonst `null` = Basisvorlage des Kerns):

| Schlüssel | Pflicht | Regel |
|---|---|---|
| `template_uid` | ja | UUID (klein) |
| `version` | ja | int ≥ 1 |
| `kind` | ja | `^[a-z][a-z0-9_-]{1,31}$`, nicht `base`; zugleich Schlüssel im Renderer-Slot `course_captain_certificate_renderers` |
| `definition` | ja | Array, kanonisches JSON ≤ 64 KiB; der Kern speichert nur `definition_hash` = `sha256:` + SHA-256 des kanonischen JSON |
| `definition_hash` | nein | wenn angegeben, muss es dem berechneten Wert entsprechen |
| `fields` | nein | Liste ≤ 20 `{key, label}`; `key` nur aus der Whitelist, `label` ≤ 80 Zeichen |
| `issuer_name`, `footer_text`, `signature_label` | nein | Text ≤ 120 / 500 / 120 Zeichen (leerer Aussteller = Basisvorlage) |
| `logo_id`, `signature_image_id` | nein | Medien-ID ≥ 0 |

Whitelist dynamischer Felder (`CertificateTemplate::FIELDS`): `holder_name`, `course_title`, `issuer_name`, `issued_on`, `valid_until`, `certificate_number`, `evaluated_on`, `score`, `score_percent`, `course_language`. Werte löst der Kern aus dem Snapshot auf (Ausstellung und jede Korrektur) und speichert sie als `fields[] {key, label, value}` im Snapshot. Logo und Unterschriftsbild werden beim Ausstellen eingefroren (`issuer.logo` bzw. `assets[] {role: "signature"}` mit `attachment_id`, `sha256` der Datei, `alt`); ein Renderer zeigt ein Bild nur, solange die Datei zum Hash passt. Eine ungültige Antwort, eine Ausnahme oder `null` ergeben die Basisvorlage; die Ausstellung scheitert nie am Filter. Ohne Renderer der `kind` zeigt der Kern denselben Snapshot im Standardlayout mit Hinweis.

### 7.3 Ergebnisse lesen (`Api::results()`, K-05)

`Results::page( Actor $betrachter, int $kurs, string $art, int $nach = 0, int $je_seite = 50 )` – nur lesend, keine Kopie. `$art` ∈ `quiz`, `exam`, `assignment`; Seiten 1…100, Keyset über `next_cursor` (älteste zuerst). Antwort `{schema_version: "1.0", course_id, course_uid, kind, items[], next_cursor}`.

- `quiz`: `{kind, result_id, lesson_id, user_ref, status, answered, correct, total, completed_at, last_activity_at}`
- `exam` (nur ausgewertete Sitzungen): `{kind, result_id, session_uid, rule_uid, user_ref, mode, evaluation_no, points_milli, max_points_milli, passed, submitted_at, evaluated_at}`
- `assignment` (eingereicht, zurückgegeben, bewertet; aktuelle Bewertung): `{kind, result_id, submission_uid, lesson_id, user_ref, submission_no, status, submitted_at, returned_at, graded_at, evaluation_no, points_milli, max_points_milli, passed}`

Rechte je Aufruf und Kurs: `ccap_view_reports` und nicht gesperrt; Personal mit websiteweitem Lernendenbereich sieht alle, zugewiesene Trainer nur Lernende ihrer Gruppen (Zuweisung für den ganzen Kurs = alle); sonst `ccap_forbidden` (403). Unbekannter Kurs `ccap_not_found` (404), ungültige Parameter `ccap_invalid_param` (422); Fehler als `CourseException`. Personenbezug nur `user_ref` (`user:<id>`); keine Namen, E-Mail-Adressen, Antworten, Texte, Dateien, Rückmeldungen oder Bewertenden. Zeiten UTC, Punkte in Tausendsteln.

Manuelle Bewertung: keine neue Naht (E-829). Erweiterungen nutzen die vorhandenen, richtliniengeprüften Dienste `AssignmentService::queue()/detail()/grade()` (M-10a, Idempotenzschlüssel, Audit) und `ExamSessions::regrade()` (E-74).

### 7.4 Grant-Ereignisse 1.1 und Abfrage `grant` (R3-07-Folge)

Ereigniskatalog `1.1` (`docs/api/events.v1.json`): `grant.*` mit `schema_version` `1.1`, Payload zusätzlich `course_uid` (UUID oder `null`) und `reason` (Grundcode des Übergangs oder `null`; nur Maschinencodes `[a-z][a-z0-9_.-]{0,63}`, Freitext wird zu `other`). Das Envelope trägt `course_uid` ebenfalls. Additiv nach den Evolutionsregeln; Abonnenten von `grant.*` = `1` erhalten die neuen Felder.

Connector-Abfrage `grant` (`ConnectorClient::query( 'grant', array( 'grant_uid' => $uid ) )`, Schema `1.0`): `{schema_version, grant: {grant_uid, status, course_uid, course_id, module_id, scopes, valid_from, valid_until, source_type, source_revision, reason, user_ref[, source_reference, source_line]}}`. Erlaubt für die eigene Quelle (Fähigkeit `grant_source` mit gleichem `source_type`; dann mit `source_reference`/`source_line`) und für Connectoren, denen `grant.*`-Ereignisse zugestellt würden (ohne Quellreferenz). Sonst dieselbe Antwort wie bei unbekannter UID: `ccap_not_found` (404, kein Orakel). Ohne gültige UID `ccap_validation_failed` (422); nicht freigegeben `ccap_feature_unavailable`.

### 7.5 Action `course_captain_admin_menu_built_v1` (stabil)

`do_action( 'course_captain_admin_menu_built_v1', string $eltern_slug )` auf `admin_menu` mit Priorität 100 (nach allen eigenen Untermenüs, diese ≤ 21), einmal je Menüaufbau und nur, wenn das Course-Captain-Menü für die angemeldete Person einen zugänglichen Eintrag hat. Erweiterungen hängen Seiten mit `add_submenu_page( $eltern_slug, … )` und eigener Capability an. Der Kern fügt dort nichts hinzu.

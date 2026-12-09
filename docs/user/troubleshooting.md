# Fehlerbehebung und Support-Runbook

Grundlage: R0-13 (Supportstufen, Runbooks RB-SUP-1…8), R0-35 §3.5/§3.6 (Forum, Sicherheitsmeldung). Geprüft gegen: `src/Rest/RestContract.php`, `src/Ops/{OpsScreen,OpsStatus,OpsCommand,HealthChecks,Monitor,Diagnostics,RepairService,MigrateCommand,RestoreCheck,Log}.php`, `src/Security/Hardening.php`, `src/Notification/NotificationService.php`, `src/Event/OutboxDispatcher.php`, `src/Kernel/CronHooks.php`, `src/Privacy/PrivacySettings.php`, `src/Activity/ExternalMedia.php`, `src/Storage/{Migrator,RateLimiter}.php` und die Fehlercodes in `src/` (Stand 08.12.2026).

## 1. Grundregeln für den Support

| Nr. | Regel |
|---|---|
| GR-1 | Auskünfte zu Zugängen, Versuchen und Daten nur an die E-Mail-Adresse des Kontos. |
| GR-2 | Nie Passwörter, Zahlungsdaten oder Ausweiskopien anfordern. |
| GR-3 | Korrekturen nur über Course-Captain-Funktionen (Admin-Seiten, WP-CLI `wp course-captain …`), **nie** per SQL, `wp option update` oder Tabellen-Editor. Nur so entstehen Ereignis, Protokoll und Cache-Invalidierung. |
| GR-4 | In Begründungen gehören Ticketnummer und Anlass, keine Gesundheits-, Passwort- oder Zahlungsdaten. Pflichtbegründungen haben mindestens 10 Zeichen. |
| GR-5 | Dem Lernenden nur die Wirkung nennen („Zugang ist bis … aktiv“), keine internen IDs fremder Objekte, keine Daten Dritter. |
| GR-6 | Eingangsdatum notieren; Datenschutzfristen (in der Regel ein Monat, vom Betreiber zu bestätigen) beachten. |
| GR-7 | Nach Fehlercode, Uhrzeit und `request_id` fragen. Jede Antwort der REST-API trägt den Header `X-Request-Id` (Format `req_<32 Hex-Zeichen>`), jede Fehlerantwort zusätzlich das Feld `request_id`. |

**Supportstufen** (R0-13 §1): 0 Selbsthilfe (Lernende) · 1 Support (`ccap_support`: lesen, Lernsperre, Systemstatus, Protokoll) · 2 Kursmanager (fachliche Korrekturen) · 3 Administrator (Technik, Wartung, Reparaturaktionen) · 4 Herstellersupport (kein Konto auf der Site, nur Fehlercodes/Versionen/Diagnosepaket ohne Personendaten).

**Empfohlene Reaktionszeiten** (keine Zusage des Herstellers): Stufe 1 werktäglich, Prüfungsabbrüche am selben Werktag, Sicherheitsvorfälle sofort.

## 2. Fehlercodes

Fehlerantworten der REST-API `course-captain/v1` enthalten einen stabilen Code `ccap_*`, den HTTP-Status und die Felder `type`, `title`, `status`, `detail`, `request_id`, `reason`, `retry_after`, `errors` und `details` (Format: [`docs/API.md`](../API.md) §3). Meldungen enthalten keine Stacktraces, SQL-Texte oder Pfade.

| Code | HTTP | Bedeutung | Was tun |
|---|---|---|---|
| `ccap_auth_required` | 401 | nicht angemeldet | anmelden; bei Cookie-Auth `X-WP-Nonce` mitsenden |
| `ccap_forbidden` | 403 | Recht fehlt | Rolle/Recht prüfen (§1 in [admin.md](admin.md)) |
| `ccap_not_found` | 404 | existiert nicht **oder** kein Recht (bewusst gleich) | Kennung prüfen; Rechte prüfen |
| `ccap_content_locked` | 403 | Inhalt gesperrt; das Feld `reason` nennt den Grund (`partial_access`, `scheduled_release`, `prerequisite`, `running_exam`, `not_granted`, `pending`, `suspended`, `expired`, `revoked`, `solution_not_released`), bei Drip/Voraussetzung zusätzlich `details.available_at` bzw. `details.requires`. Ohne Modulzugang kommt statt dessen die Policy-Ablehnung (401/403/404) | Zugang/Drip/Voraussetzung im Kursraum prüfen (RB-SUP-1) |
| `ccap_account_locked` | 403 | Lernsperre aktiv | Grund im Protokoll; Aufheben unter Lernende › Detail (K-12) |
| `ccap_invalid_param` | 400/409/422 | Parameter fehlt oder ungültig | Anfrage korrigieren |
| `ccap_validation_failed` | 422 | Validierung gescheitert (Einstellungen, Veröffentlichung mit Blockern, Zertifikat) | Feld- bzw. VAL-Liste lesen ([autoren.md](autoren.md) §6) |
| `ccap_validation_unacknowledged` | 409 | Warnungen beim Veröffentlichen nicht bestätigt | Warnungen bestätigen |
| `ccap_reason_required` | 422 | Pflichtbegründung fehlt oder ist kürzer als 10 Zeichen | Begründung eintragen |
| `ccap_conflict` | 409 | Zustand passt nicht (z. B. gleichzeitige Änderung) | neu laden, erneut versuchen |
| `ccap_settings_conflict` | 409 | Einstellungen wurden zwischenzeitlich geändert | neu laden |
| `ccap_idempotency_conflict` | 409 | gleicher Schlüssel, anderer Inhalt | neuen Schlüssel verwenden |
| `ccap_request_in_progress` | 409 | dieselbe Anfrage läuft noch | kurz warten |
| `ccap_duplicate` / `ccap_limit_reached` / `ccap_not_favorite` | 409/422 | Sammlungen: Name doppelt / mehr als 30 / Frage kein Favorit | – |
| `ccap_invalid_token` | 422 | Fragen-Token manipuliert, fremd oder älter als 2 h | Frage neu laden |
| `ccap_invalid_answer` | 422 | Lernantwort leer oder ungültig | – |
| `ccap_rate_limited` | 429 | Ratenlimit (§6) oder Anmeldesperre der Website-Härtung (RB-SUP-8); `retry_after` in Sekunden | warten |
| `ccap_exam_not_startable` | 422 | Prüfung nicht veröffentlicht/ungültig | Prüfungsregel prüfen |
| `ccap_exam_attempts_exhausted` | 422 | Versuchsgrenze oder Sperrfrist | Ein Zusatzversuch lässt sich in Course Captain nicht gewähren (siehe RB-SUP-2) |
| `ccap_exam_start_busy` | 409 | paralleler Start | erneut versuchen |
| `ccap_exam_running` | 409 | Aktion während laufender Prüfung nicht erlaubt | nach Abgabe |
| `ccap_exam_expired` | 410 | Frist (plus 5 s Kulanz) abgelaufen; Versuch wird ausgewertet | Ergebnis ansehen (RB-SUP-2) |
| `ccap_exam_already_submitted` / `ccap_exam_aborted` | 409 | Versuch bereits abgegeben / abgebrochen | – |
| `ccap_exam_invalid_answer` | 422 | Antwort passt nicht zum Fragetyp | – |
| `ccap_exam_answer_locked` | 422 | Freitextfrage: erst Musterantwort aufdecken | – |
| `ccap_exam_conflict` | 409 | Nachbewertung eines nicht ausgewerteten Versuchs | – |
| `ccap_rule_frozen` / `ccap_revision_frozen` | 409 | veröffentlichte Regel/Revision ist unveränderlich | neue Version anlegen |
| `ccap_activity_type_locked` | 409 | Activity-Typ nach Veröffentlichung nicht änderbar | neue Lektion |
| `ccap_bundle_invalid` | 422 | Bundle-Regel verletzt (Selbstbezug, verschachtelt) | – |
| `ccap_claim_used` / `ccap_group_full` / `ccap_group_busy` | 409 | Einladung bereits genutzt / Gruppe voll / Gruppe kurz gesperrt | Gruppenbesitzer lädt neu ein / Plätze erhöhen / erneut versuchen |
| `ccap_import_state` / `ccap_import_busy` / `ccap_import_failed` | 409/409/500 | Import im falschen Zustand / anderer Import läuft / Fehler | RB-SUP-4 |
| `ccap_media_type_forbidden` | 422 | Dateityp nicht erlaubt | – |
| `ccap_storage_unavailable` / `ccap_storage_move_failed` | 500 | geschützte Ablage fehlt oder nicht beschreibbar | Website-Zustand „protected storage“ (§4) |
| `ccap_temporarily_unavailable` | 503 | Zählerspeicher nicht erreichbar (fail-closed), z. B. bei der öffentlichen Zertifikatsprüfung, der Code-Einlösung, den Notizen oder der Anmeldung unbekannter Geräte (Härtung) | Datenbank prüfen |
| `ccap_maintenance` | 503 | Migration fällig; nur schreibende Anfragen, `Retry-After: 30` | warten; bleibt es, RB-SUP-7 |
| `ccap_requirement_*` | – | Systemvoraussetzung fehlt (nur Aktivierung/Admin-Hinweis) | [installation.md](installation.md) §1 |

Interner Zustand ohne HTTP-Antwort: `ccap_exam_snapshot_invalid` (Versuch `broken`, weil der Snapshot defekt ist). Der Systemstatus zählt solche Versuche in Prüfung H-30.

## 3. Wartungslauf und Hintergrundaufgaben

| Hook | Zweck |
|---|---|
| `ccap_hourly` | stündlich: Site-Identität, Zugangsablauf, Pending-Timeout (`enrollment.pending_grant_timeout_hours`, Standard 24 h), Einladungsablauf, Outbox-Aufräumen, Prüfungsfristen, Aufbewahrungsfristen, Mailversand, Import-Wächter, Medien-Quarantäne, Protokolldateien, Connectoren. Jeder Schritt läuft isoliert; ein fehlerhafter Schritt wird protokolliert (`cron_task_failed`), die anderen laufen weiter. |
| `ccap_outbox_dispatch` | stellt interne Ereignisse zu (Mails, Zertifikate, Cache, freigegebene Connectoren); plant sich nach, solange Arbeit da ist |
| `ccap_task_continue` | Fortsetzungen (Mailstapel, Import, Neuaufbau Fortschritt) |
| `ccap_migrate` | Datenbank-Migration |
| `ccap_privacy_export_generate` | erstellt Datenexporte im Hintergrund: Export-Anfragen aus Werkzeuge › Personenbezogene Daten exportieren und den eigenen Datenexport einer Person (`POST /me/data-exports`) |

Fehlt die stündliche Planung, wird sie bei der nächsten Admin- oder Cron-Anfrage neu angelegt (ohne Doppelplanung). Hängende Hintergrundaufgaben zeigt Course Captain › Systemstatus im Bereich *Hintergrundaufgaben* (Jobs).

**Interne Outbox:** Zustellversuche nach 1 min, 5 min, 15 min, 1 h, 6 h und dreimal 24 h; nach 8 Versuchen `dead` (Dead Letter, Aktion `course_captain_outbox_dead_lettered`). Offene Zustellungen werden nach `privacy.retention.outbox_event_days` (Standard 30 Tage) `dead`, vollständig zugestellte Ereignisse nach `privacy.retention.inbox_days` (Standard 90 Tage) gelöscht. Bei `COURSE_CAPTAIN_OUTBOUND = off` werden Zustellungen übersprungen (`skipped`), auch Zertifikate. Dead Letter erneut zustellen oder verwerfen: Course Captain › Systemstatus › Hintergrundaufgaben (Recht `ccap_run_maintenance`; Verwerfen nur mit Begründung und Bestätigung) oder `wp course-captain outbox status|retry|discard` (`--yes`, Verwerfen mit `--reason`). Zustellungen an Connectoren: `wp course-captain integrations failures|retry|discard|replay <connector>` bzw. Bereich *Integrationen* im Systemstatus.

## 4. Website-Zustand und Systemstatus

**Website-Zustand** (Werkzeuge › Website-Zustand) enthält diese Course-Captain-Prüfungen:

| Prüfung | Kritisch | Empfehlung | Abhilfe |
|---|---|---|---|
| Course Captain protected storage | Ordner fehlt, nicht beschreibbar oder ohne `.htaccess`/`index.php` | – | Schreibrechte von `uploads/course-captain` prüfen; auf nginx Direktzugriff auf `protected-*`/`packages-*` sperren oder `COURSE_CAPTAIN_PRIVATE_DIR` außerhalb des Webroots |
| Course Captain direct access to protected files | eine Testdatei in der geschützten Ablage ist direkt per URL abrufbar | Ergebnis unbekannt (keine Antwort) | Webserver-Regel ergänzen (wie oben); Systemstatus › *Ablage neu prüfen* |
| Course Captain maintenance | `ccap_hourly` nicht geplant | Schritte fehlgeschlagen (Liste) oder letzter Lauf älter als `advanced.cron_stale_warning_minutes` (Standard 180 min) | WP-Cron bzw. System-Cron prüfen; Fehler im Audit log (`cron_task_failed`) |
| Course Captain event delivery | – | Zustellungen mit Status `dead` | Ursache beheben (meist Mail/Ablage), dann im Systemstatus erneut zustellen (§3) |
| Course Captain database | Update fehlgeschlagen oder nach wiederholten Abbrüchen gestoppt; Datenbank neuer als der Code und nicht kompatibel | Update fällig oder läuft, Nacharbeiten im Hintergrund, Datenbank neuer, aber kompatibel | RB-SUP-7 |
| Course Captain site identity | – | Haltemodus nach Umzug, Kopie oder Restore | Admin-Hinweis bestätigen oder `wp course-captain identity confirm <same_place\|moved\|copy>` ([installation.md](installation.md) §3) |
| Course Captain mail delivery | ≥ 10 fehlgeschlagene Mails in 24 h oder Warteschlange > 1 h | einzelne Fehler oder ungültige Fangadresse | RB-SUP-5 |
| Course Captain compatibility | Namenskollision mit einem anderen Plugin, Datenbank-Query-Cache, Elementor-Element-Caching | einfache Permalinks, fehlendes `intl`, `DISABLE_WP_CRON` ohne System-Cron, übersetzbare Inhaltstypen in Polylang u. a. | Hinweis der Prüfung folgen |
| Course Captain website hardening | – | Härtung per Konstante abgeschaltet oder Anmeldelimit aus | RB-SUP-8 |
| Course Captain operating metrics | – | Betriebskennzahl über ihrer Schwelle | Systemstatus bzw. `wp course-captain metrics` |
| Course Captain connectors | – | ein freigegebener Connector ist gestört | Bereich *Integrationen* im Systemstatus ([integrationen.md](integrationen.md)) |

**Systemstatus** (Course Captain › System status, lesen mit `ccap_view_system_status`, Aktionen nur mit `ccap_run_maintenance`) zeigt die Prüfungen H-01…H-34 (u. a. H-02/H-03 Migration, H-25 Ausgangsmodus, H-26 Haltemodus und zurückgehaltene Mails, H-27/H-28 Outbox, H-29 hängende Zugänge, H-29a Zugänge aus Quellen, die nicht mehr liefern, H-30 defekte Prüfungsversuche, H-31 hängende Importe, H-33 `COURSE_CAPTAIN_SECRET_KEY`) und die Kompatibilitätsprüfungen. Bereiche: *Status*, *Hintergrundaufgaben*, *Integrationen*, *Diagnose*. Reparaturaktionen: Migration erneut versuchen, Ablage neu prüfen, Dead Letter erneut zustellen oder verwerfen, zurückgehaltene Mails freigeben oder verwerfen, Cache leeren, Connector freigeben/abschalten/testen. Jede Aktion steht im Audit log. Dieselben Daten liefert `wp course-captain status` (Exit-Code 1 bei Fehler).

**Health-Endpunkte:** `GET /course-captain/v1/health` und `/monitor` liefern anonym nur `ok` bzw. `error` (HTTP 200/503), Einzelprüfungen nur mit Header `X-CC-Monitor-Key` (Wert der Konstante `COURSE_CAPTAIN_MONITOR_KEY`) oder für Konten mit `ccap_view_system_status`. `GET /status` nur mit diesem Recht.

**Diagnosepaket:** Systemstatus › Diagnose bzw. `wp course-captain diagnostics` (eine Integration: `--integration=<id>`). Das Paket ist eine JSON-Datei nach Positivliste: Versionen, Prüfungen, Zähler, pseudonymisierte Kennungen; nie Namen, E-Mail-Adressen, IP-Adressen, Antworten, Inhalte, Geheimnisse oder absolute Pfade. Es darf an den Herstellersupport gehen (Stufe 4).

**Protokolldateien:** `advanced.log_level` (`error`, `warning` = Standard, `info`, `debug`) steuert, was in `<geschützte Ablage>/logs/` geschrieben wird (`cc-error-*.log`, `cc-debug-*.log`, nie öffentlich abrufbar). Eine Stufe über dem Standard fällt nach 7 Tagen im Stundenlauf von selbst zurück.

**Weitere Werkzeuge:** `wp course-captain audit verify` (Hash-Kette des Protokolls), `wp course-captain metrics` (Betriebskennzahlen), `wp course-captain backup-check` (nur lesend, nach einem Restore; [installation.md](installation.md) §6).

## 5. Caches und Page-Cache

- Alle Antworten von `course-captain/v1` und `wp/v2/ccap_*` senden `no-store, private` sowie `X-LiteSpeed-Cache-Control`, `X-Accel-Expires: 0`, `Surrogate-Control` und `CDN-Cache-Control`, auch bei Fehlern.
- Lernbereich, Nachweis-, Abmelde- und geschützte Seiten setzen `DONOTCACHEPAGE` und No-Cache-Header. Ein Seiten-Cache-Plugin oder CDN muss diese Signale beachten. Sonst `/lernen/*` und Seiten mit `[ccap_protected]` (veralteter Alias `[course_captain_protected]`) von Hand ausschließen.
- Objekt-Cache (Gruppe `course_captain`) wird über Generationen invalidiert, nach dem Commit der Transaktion. Zugangsentscheidungen werden nie dauerhaft zwischengespeichert. Ein Leeren des Objekt-Caches ist gefahrlos: Systemstatus › Hintergrundaufgaben › Cache leeren oder `wp course-captain cache flush` (optional `--user=<id>`, `--course=<id>`).
- Bekannte Grenze: Reale Proxy- und Page-Cache-Kombinationen sind nicht mit echten Plugins geprüft (NR1-10).

## 6. Ratenlimits

| Bereich | Grenze | Code |
|---|---|---|
| Lernantworten (Smarttrainer) | 60 je Minute und Person | `ccap_rate_limited` (Bucket `answer`) |
| Prüfungsstarts | `exams.starts_per_hour` (Standard 40) je Stunde und Person; Fortsetzen zählt nicht | `ccap_rate_limited` (`exam_start`) |
| Öffentliche Zertifikatsprüfung | 30 je Minute und IP | `ccap_rate_limited` (`verify`) |
| Notizen schreiben | 300 je Stunde und Person | `ccap_rate_limited` (`note_write`) |
| Dateien zu Aufgaben hochladen | 30 je Stunde, Person und Lektion | `ccap_rate_limited` |
| Gruppe beitreten | 10 je Stunde und Konto, 30 je Stunde und IP (Vorschau 60/120) | `ccap_rate_limited` |
| Zugangscode einlösen | 10 je Stunde und Konto, 30 je Stunde und IP | `ccap_rate_limited` |
| Datenschutzantrag, eigener Datenexport | je 5 am Tag und Person | `ccap_rate_limited` |
| Testmail | 5 je Stunde | `ccap_rate_limited` |
| Einladung neu senden | 3 je Einladung | `ccap_rate_limited` |
| Einstellungsimport, Export/Import der Mailtexte | je 10 je Stunde und Konto | `ccap_rate_limited` |
| Connector testen | 10 je Stunde und Connector | `ccap_rate_limited` |
| Anmeldung, Passwort-Reset, Registrierung (Website-Härtung, nur wenn aktiv) | `hardening.limits`, Standard z. B. 5 Fehlversuche je Konto und IP in 15 min | `ccap_rate_limited` (RB-SUP-8) |
| Health-/Monitor-Endpunkt | 60 je Minute und IP (bei Speicherausfall offen) | – |
| Informative Mails | 10 je Empfänger und 24 h (Pflichtmails werden verschoben, nicht verworfen) | Mailstatus `rate_limited` |
| Gruppeneinladungen | max(20, 2 × Plätze) je Gruppe und 24 h | Mailstatus `rate_limited` |

Die meisten Zähler liegen in der Tabelle `ccap_rate_limit`. Ist der Zählerspeicher nicht erreichbar, wird abgelehnt, nicht freigegeben (HTTP 503, je nach Bereich `ccap_temporarily_unavailable` oder `ccap_rate_limited`). Ausnahme: der Health-/Monitor-Endpunkt.

## 7. Runbooks

Format: **Symptom → Prüfen (nur lesend) → Ursache und Aktion → Eskalation → Abschluss.** Vorhandene Korrekturwerkzeuge: Lernende › Detail (Zugang erteilen, verlängern, aussetzen, fortsetzen, beenden; Lernstand zurücksetzen; Lernsperre), Gruppen (Einladung neu senden, Platz freigeben), Zertifikate (ausstellen, korrigieren, widerrufen), Systemstatus (Reparaturaktionen, §4). Alle mit Pflichtbegründung, wo der Katalog R0-13 §3 sie verlangt.

### RB-SUP-1 · Kein Zugang trotz Kauf oder Einladung
- **Symptom:** Kurs fehlt in „Mein Lernen“, Status „ausstehend“ oder „kein Zugang“, `ccap_content_locked`.
- **Prüfen:** Identität (GR-1); Zugangsliste unter Lernende (Kurs wählen) bzw. `GET /me/courses` der Person; Kurs veröffentlicht? Sperrgrund (`drip` mit Datum, `prerequisite`, `trial`); Lernsperre; Einladung abgelaufen (`enrollment.invite_valid_days`, Standard 30 Tage) oder Gruppe voll; Systemstatus H-29 (fehlgeschlagene oder seit über 24 h ausstehende Zugänge), Website-Zustand „maintenance“ und „event delivery“.
- **Aktion:** Drip/Voraussetzung → Erklärung, keine Korrektur. Einladung abgelaufen/Gruppe voll → Gruppenbesitzer lädt neu ein. `failed` nach Pending-Timeout → Quelle klären; stammt der Zugang von einem Connector, über *Integrationen* erneut zustellen oder abgleichen (`wp course-captain integrations retry|reconcile <connector>`). Eine eigene Aktion „Zugang erneut verarbeiten“ gibt es nicht. Letzter Ausweg: manueller Zugang unter Lernende mit Enddatum und Begründung (Kursmanager). Achtung, Doppelgrant-Risiko.
- **Eskalation:** viele Konten betroffen → Stufe 3 (Cron/Outbox); unklarer Fehlercode → Stufe 4 mit Versionen und Fehlercodes.
- **Abschluss:** Person sieht „aktiv“; Ticket mit Protokollverweis.

### RB-SUP-2 · Prüfung abgebrochen
- **Symptom:** Absturz, Verbindungsabbruch, „Zeit abgelaufen“, Fehler bei Abgabe.
- **Prüfen** (ohne Antworten einzusehen): Status des Versuchs (`in_progress`, `submitted`/`evaluated`, `expired`, `cancelled`, `broken`), Start, Frist, Fehlercode und Uhrzeit, Wartungslauf (Fristauswertung), Systemstatus H-30.
- **Aktion:** `in_progress` und Frist läuft → Person setzt fort (gleicher Versuch, Antworten bleiben). Ausgewertet ohne Störung → Ergebnis erklären. `broken` → Stufe 3 behebt die Ursache. Selbst abgebrochen → zählt, wenn die Prüfung das vorsieht. **Nicht vorhanden:** Zusatzversuch (K-09), Nachauswertung eines defekten Versuchs (K-07) und Verwerfen eines Versuchs (K-08). Bei einer belegten technischen Störung bleibt nur, die Versuchsgrenze der Prüfung in einer neuen Version der Prüfungsregel anzupassen.
- **Eskalation:** mehrere `broken` derselben Prüfung → Stufe 3, Prüfung bis zur Klärung nicht veröffentlichen; Produktfehler → Stufe 4.

### RB-SUP-3 · Zertifikat falsch
- **Prüfen:** Course Captain › Certificates (Detail): Nachweisansicht, Fassung (`revision_no`), Verifikationsstatus, zugrunde liegender Versuch.
- **Aktion:** Name/Druckfehler → *Korrigieren* (neue Fassung). Späterer Kurstitel anders → keine Änderung (Titel wie ausgestellt). Punkte falsch nach Nachbewertung → Korrektur mit „Nachweis aktualisieren“; bestanden → nicht bestanden erzeugt nur einen Prüfauftrag im Protokoll. Irrtum/Betrug → *Widerrufen* mit Kategorie (endgültig).
- **Eskalation:** Darstellungsfehler (Zeichen fehlen) → Stufe 3/4 mit Vorlagenversion.

### RB-SUP-4 · Import hängt
- **Prüfen:** Course Captain › Import content (Batch-Status `importing`/`activating`, Item-Fehler), Systemstatus H-31 (hängende Importe), Wartungslauf, geschützte Ablage; läuft ein anderer Import (`ccap_import_busy`)? CLI: `wp course-captain import status <batch> --user=<id>`.
- **Aktion:** Objektfehler → Paket korrigieren und neu hochladen; abgebrochen → auf der Batch-Seite fortsetzen oder verwerfen bzw. `wp course-captain import run <batch> --user=<id>` (setzt fort) oder `import cancel`; veröffentlicht, aber fehlerhaft → Rollback (neuer Batch aus Paketkopie, Begründung). Bericht: `wp course-captain import report <batch>`. Nie Tabellen von Hand bereinigen (GR-3).

### RB-SUP-5 · Mails kommen nicht an
- **Prüfen:** Ausgangsmodus (`COURSE_CAPTAIN_OUTBOUND`; ohne Konstante außerhalb von `production` = `catch`, Mails gehen an die Fangadresse; Systemstatus H-25); Haltemodus (H-26, zurückgehaltene Mails); Website-Zustand „mail delivery“; Abmeldung der Person (informative Typen); Typ in `emails.types` abgeschaltet (`access_expired` ist standardmäßig aus); Ratenlimit; Mailstatus (`failed`, `unknown`, `held`, `suppressed`).
- **Aktion:** Konfiguration korrigieren; Testmail an die eigene Adresse (Einstellungen › Emails); zurückgehaltene Mails nach Klärung der Site-Identität im Systemstatus freigeben oder verwerfen; Zustellbarkeit (SPF/DKIM/DMARC, SMTP) beim Hoster prüfen. `unknown` **nicht** blind erneut senden (Doppelwirkung). Einen Knopf „Mail erneut senden“ gibt es nicht; Gruppeneinladungen lassen sich unter Gruppen neu senden.

### RB-SUP-6 · Verdacht auf Kontomissbrauch
- **Prüfen:** Zugangs- und Platzhistorie, auffällige Versuchsmuster (nur Status und Zeiten).
- **Aktion:** Lernsperre (Lernende › Detail, optional überall abmelden), Passwort-Reset durch die Person; Zugänge nicht widerrufen, solange der Fall offen ist.

### RB-SUP-7 · Website-Zustand rot / Wartungslauf steht / Migration fällig
- **Prüfen:** „maintenance“ (geplant? letzte Ausführung? fehlgeschlagene Schritte), `DISABLE_WP_CRON` ohne System-Cron, `ccap_maintenance` bei Schreibzugriffen, Systemstatus H-02/H-03 (Migration fällig bzw. nach wiederholten Abbrüchen gestoppt), Ablage. Migration nur anzeigen: `wp course-captain migrate --status`.
- **Aktion:** System-Cron einrichten (`wp cron event run --due-now` per Server-Cron); Ursache des fehlgeschlagenen Schritts im Audit log; Migration von Hand: Systemstatus › *Migration erneut versuchen* oder `wp course-captain migrate` (ohne Zeitbudget, Exit-Code 0 bei `done`, `none`, `skipped_locked`, `newer_compatible`). Keine Sperren oder Optionen von Hand löschen.

### RB-SUP-8 · Ausgesperrt durch Website-Härtung
- **Hintergrund:** Die Website-Härtung (Tab *Website hardening*) begrenzt Anmeldung, Passwort-Reset und Registrierung, kann XML-RPC abschalten und Sicherheits-Header setzen. Nichts davon wirkt, bevor der Tab einmal gespeichert wurde. Je Funktion gilt `auto` (wird bei einem erkannten Konflikt, etwa einem Sicherheits-Plugin mit eigenem Limit, nicht aktiv), `force` oder `off`. Gesperrte Anmeldungen melden neutral „Too many attempts …“ (`ccap_rate_limited`). Ein bekanntes Gerät (Cookie `ccap_device`, Gültigkeit `hardening.known_device_days`, Standard 180 Tage) wird nur über das Kontolimit gesperrt, nicht über die IP-Limits. Ist der Zählerspeicher defekt, werden unbekannte Geräte abgewiesen (`ccap_temporarily_unavailable`), bekannte Geräte nicht.
- **Prüfen:** Website-Zustand „website hardening“; `wp course-captain hardening status` (Zustand je Funktion); stammt die Sperre wirklich von Course Captain (Meldungstext, andere Sicherheits-Plugins)?
- **Aktion:** Zähler zurücksetzen: `wp course-captain hardening unlock` (löscht alle Zähler der Härtung, Audit `hardening_unlock_all`). Alle Funktionen abschalten: `wp course-captain hardening disable` (setzt alle Funktionen auf `off`, Audit `hardening_disable`). **Not-Aus ohne Anmeldung und ohne WP-CLI:** in `wp-config.php` `define( 'COURSE_CAPTAIN_HARDENING', 'off' );` eintragen. Dann registriert die Härtung keine Hooks mehr; der Website-Zustand meldet „Website hardening is switched off by constant“. Nach der Klärung die Konstante wieder entfernen.
- **Eskalation:** wiederholte Sperren vieler Konten → Stufe 3 (Angriff? Proxy-Konfiguration `privacy.trusted_proxies` prüfen, sonst teilen sich alle Besucher eine IP).

### Antwortvorlagen (Forum, Free)
- **Erstinstallation:** „Bitte nennen Sie PHP-, WordPress- und Datenbankversion sowie die Meldung bei der Aktivierung (Code `ccap_requirement_…`). Voraussetzungen: PHP 8.5, WordPress 7.0, empfohlen MariaDB 12.3/MySQL 9.7 mit InnoDB (ab MariaDB 10.6/MySQL 8.0 mit Warnung).“
- **Upgrade/Migration fehlgeschlagen:** „Bitte prüfen Sie Werkzeuge › Website-Zustand (Einträge ‚Course Captain‘) bzw. Course Captain › System status und ob schreibende Anfragen `ccap_maintenance` melden. Bitte keine Tabellen von Hand ändern. Nennen Sie uns die Version vorher und nachher.“
- **Restore:** „Stellen Sie Datenbank und `uploads/course-captain` gemeinsam aus demselben Zeitpunkt wieder her.“
- **Konflikt mit Cache-/Security-Plugin:** „Bitte schließen Sie `/lernen/*` und die REST-Route `course-captain/v1` vom Seiten-Cache aus und prüfen Sie, ob das Plugin `DONOTCACHEPAGE` beachtet.“
- **Übersetzung fehlt:** „Übersetzungen kommen über translate.wordpress.org; bitte Sprachpakete aktualisieren.“
- **Pro-Frage:** „Fragen zu Pro beantworten wir über den Pro-Supportkanal, nicht im Forum.“
- **Sicherheitsmeldung:** „Bitte keine Details im Forum. Melden Sie Sicherheitsprobleme vertraulich wie unten beschrieben.“

## 8. Bekannte Einschränkungen (Stand 1.0.0-dev)

- Zertifikatsmails (`certificate_issued`, `certificate_corrected`, `certificate_revoked`), Mails zu verworfenen/annullierten Versuchen und zu Übertragungen sind als Typen registriert, werden aber nicht versendet.
- Zusatzversuch, Nachauswertung und Verwerfen eines Prüfungsversuchs (K-07…K-09) gibt es nicht; ebenso keinen Knopf „Mail erneut senden“ und keine Aktion „Zugang erneut verarbeiten“.
- Mit einfachen Permalinks („Einfach“) nutzen Lernbereich, Nachweis-, Abmelde- und Dateilinks Abfrage-Adressen (`?course_captain_app=…`) statt `/lernen/…`. Der Einrichtungsassistent meldet das als Blocker, der Systemstatus als Warnung.
- `COURSE_CAPTAIN_SECRET_KEY` wird nur im Systemstatus (H-33) geprüft; die Schlüssel leitet Course Captain heute aus den WordPress-Salts ab.
- Das Diagnosepaket gibt es nur als JSON-Datei; eine forentaugliche Textfassung fehlt.

## 9. Forum-Regeln (WordPress.org, Stufe 4)

1. Nie nach Zugangsdaten, Admin-Konten, Datenbankdumps oder Personendaten fragen; kein Konto auf der Site des Betreibers.
2. Free-Support findet im Forum statt. Pro-Fragen werden freundlich an den Pro-Kanal verwiesen.
3. Zur Diagnose im Forum nur Versionen, Fehlercodes, aktive Plugins und den Website-Zustand posten. Das Diagnosepaket (JSON, ohne Personendaten) nicht öffentlich posten, sondern nur auf Nachfrage an den Herstellersupport geben.
4. Sicherheitsfunde nie im Forum diskutieren; Beitrag an die Moderation melden und auf den Sicherheitsweg verweisen.
5. Bewertungen nicht beeinflussen.

## 10. Sicherheitsmeldungen

Sicherheitsprobleme bitte **nicht** öffentlich melden, sondern an die Sicherheitsadresse des Herausgebers. Die Adresse und `SECURITY.md` werden vor dem ersten Release ergänzt (offen, Angabe des Auftraggebers fehlt). Zielwerte nach Beschluss E-211/E-303: Erstreaktion ≤ 72 h, Korrektur kritisch ≤ 7 Tage, hoch ≤ 30 Tage. Korrekturen erscheinen als PATCH-Release mit Changelog-Zeile „Sicherheitsupdate:“ ohne Ausnutzungsanleitung. Bei kritischen Lücken wird das WordPress.org-Plugins-Team kontaktiert.

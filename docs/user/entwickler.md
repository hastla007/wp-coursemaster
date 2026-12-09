# Entwicklerübersicht: REST, Hooks, Ereignisse, Konstanten

> **Normative Referenz:** [`docs/API.md`](../API.md) (Routen, Fehlerformat, Hooks, Shortcodes, Blöcke, Connector-Vertrag, Erweiterungsnähte) und [`docs/API-CHANGELOG.md`](../API-CHANGELOG.md). Maschinenlesbar: `docs/api/routes.v1.json`, `docs/api/hooks.v1.json`, `docs/api/events.v1.json`, `docs/api/event-envelope.v1.schema.json`, `docs/api/webhook-signature.v1.json`; der Contract-Test `tests/integration/ApiContractTest.php` hält sie mit dem Code gleich. Einstellungen und ihre WP-CLI: [`docs/EINSTELLUNGEN.md`](../EINSTELLUNGEN.md). Diese Seite ist nur ein Einstieg und wiederholt keine Routen- oder Hook-Listen. Bei Widersprüchen gilt `docs/API.md`. Vertragsquelle ist R0-19. Geprüft gegen `src/` am 08.12.2026.

## 1. Versionshandshake

- Vertragsversion: `COURSE_CAPTAIN_CONTRACT_VERSION` = `0.1.0` (1.0.0 mit dem ersten Release). Funktionen `course_captain_contract_version()` und `course_captain_supports( string $feature )`; unbekannte Merkmale ergeben `false`. Die bekannten Merkmale stehen in `docs/API.md` (Kopf und §7).
- Erweiterungen registrieren sich auf `course_captain_loaded_v1` (Argument: `CourseCaptain\Contract\Api`), Connectoren direkt danach auf `course_captain_register_connectors_v1`. Bei fehlenden Systemvoraussetzungen und im Haltemodus nach erzwungener Netzwerkaktivierung feuern beide nicht. Der Haltemodus nach Umzug oder Kopie (Site-Identität) hält nur Mails zurück; die Hooks feuern dann normal.

## 2. REST-API `course-captain/v1`

- **Routen:** vollständige Tabelle mit Zugriff und Parametern in `docs/API.md` §2 (erzeugt aus `docs/api/routes.v1.json`).
- **Anmeldung:** Vertraglich zugesichert ist nur das WordPress-Cookie mit `X-WP-Nonce` (`wp_rest`), E-05. Andere Anmeldeverfahren des WordPress-Kerns (etwa Application Passwords) sind nicht Teil des Vertrags; eine Token-Anmeldung kommt erst mit einem beauftragten App-Client. Öffentlich (ohne Anmeldung) sind nur die Zertifikatsprüfung und die anonyme Kurzantwort von `/health` und `/monitor`.
- **Fehler:** einheitliches Format nach R0-19 §3.1 (`code`, `message`, `data.status`, `type`, `title`, `status`, `detail`, `request_id`, `reason`, `retry_after`, `errors`, `details`), siehe `docs/API.md` §3. Der Fehlerkatalog für Support und Betrieb steht in [troubleshooting.md](troubleshooting.md) §2.
- **Antwort-Header:** jede Antwort trägt `X-Request-Id` und `no-store, private` plus Proxy-/CDN-Header (§5 in [troubleshooting.md](troubleshooting.md)).
- **Admin-Formulare** (admin-post-Aktionen mit Nonce, z. B. Zertifikate ausstellen/korrigieren/widerrufen, Reparaturaktionen im Systemstatus) sind keine API; Erweiterungen nutzen die PHP-Dienste bzw. die Nähte aus `docs/API.md` §7.

## 3. WP-CLI

Alle Befehle unter `wp course-captain …`; Exit-Code 0 = ok, sonst 1 (bei `backup-check` 2 = Warnung).

| Befehl | Zweck | Quelle |
|---|---|---|
| `status`, `cache flush`, `outbox status\|retry\|discard`, `integrations …`, `diagnostics`, `backup-check`, `audit verify`, `metrics` | Betrieb, Reparatur, Diagnose ([troubleshooting.md](troubleshooting.md) §3–§4) | `src/Ops/OpsCommand.php` |
| `migrate [--status] [--format=json]` | Datenbank-Migration der aktuellen Site | `src/Ops/MigrateCommand.php` |
| `identity [status]`, `identity confirm <same_place\|moved\|copy>` | Haltemodus nach Umzug oder Kopie ([installation.md](installation.md) §3) | `src/Ops/IdentityCommand.php` |
| `settings list\|get\|set\|export\|import\|reset\|retention` | Einstellungen ([EINSTELLUNGEN.md](../EINSTELLUNGEN.md)) | `src/Settings/SettingsCommand.php` |
| `import status\|run\|cancel\|report <batch> --user=<id>` | Inhaltsimport fortsetzen, abbrechen, Bericht | `src/Import/ImportCommand.php` |
| `hardening status\|disable\|unlock` | Website-Härtung (RB-SUP-8 in [troubleshooting.md](troubleshooting.md)) | `src/Security/Hardening.php` |

## 4. Hooks, Shortcodes, Blöcke

Liste aller öffentlichen Hooks (Snapshot `docs/api/hooks.v1.json`) mit Art und den wichtigen Verträgen: `docs/API.md` §4. Shortcodes (`[ccap_protected]` mit veraltetem Alias `[course_captain_protected]`, `[ccap_learning_link]`, `[ccap_access]`, `[ccap_privacy_request]`) und Blöcke (`course-captain/course-catalog`, `course-captain/learning-link`, `course-captain/certificate-verify`): `docs/API.md` §5. Stabil sind die `_v1`-Hooks; alle übrigen gelten bis zur Freigabe als experimentell oder intern (`docs/API.md` §1). Interne Hooks wie `course_captain_internal_subscribers` sind keine Schnittstelle für Dritte.

**Lernbereich** (Pfad `general.learning_area_slug`, Standard `lernen`; mit einfachen Permalinks als Abfrage `?course_captain_app=<pfad>`): `kurs/<uid>`, `kurs/<uid>/lektion/<id>`, `kurs/<uid>/ueben[/<modus>]`, `pruefung/<id>`, `nachweise/`, `nachweise/<uid>`, `nachweis/<token>`, `benachrichtigungen/`, `gruppen[/<uid>]`, `notizen`, `code-einloesen`; Einladungslinks `?ccap_claim=<token>`. Geschützte Dateien: `/cc-file/<media_uid>/` (Range-Unterstützung, `private, no-store`).

## 5. Ereignisse

- **Intern** (Outbox, Envelope v1 in `ccap_outbox_event`): Kernabonnenten `cache`, `notification`, `certificates`; gespeichert wird ein Ereignis nur, wenn ein Abonnent existiert. Zustellung mit Lease, Reihenfolge je Objekt, Backoff bis 8 Versuche, dann `dead`.
- **Für Connectoren:** Der Connector-Vertrag v1 (`course_captain_register_connectors_v1`, Namensraum `CourseCaptain\Connector`) erhält Ereignisse aus dem öffentlichen Ereigniskatalog `CourseCaptain\Event\EventCatalog` (Snapshot `docs/api/events.v1.json`; `assignment.*` bleibt intern) über dieselbe Outbox, nur für vom Betreiber freigegebene Connectoren. Einzelheiten: `docs/API.md` §4 „Connector-Vertrag v1“ und §7.4. Anleitung mit lauffähigem Beispiel-Connector und Datenflussbild: [`docs/sdk/README.md`](../sdk/README.md).
- **Nicht im Free-Kern:** öffentlicher Ereignis-Hook `course_captain_event_v1`, Pull-API und Webhook-Transport (Pro, E-38, E-580).

## 6. Konstanten

In `wp-config.php` setzbar:

| Konstante | Wirkung |
|---|---|
| `COURSE_CAPTAIN_PRIVATE_DIR` | Basisordner der geschützten Ablage (außerhalb des Webroots empfohlen); Filter `course_captain_private_dir` |
| `COURSE_CAPTAIN_OUTBOUND` | `on` / `catch` / `off` für Mails und interne Zustellungen; ohne Konstante `on` nur bei `WP_ENVIRONMENT_TYPE = production`, sonst `catch` |
| `COURSE_CAPTAIN_MAIL_CATCH_ADDRESS` | Fangadresse im Modus `catch` (sonst `admin_email`) |
| `COURSE_CAPTAIN_HARDENING` | `'off'` = Not-Aus der Website-Härtung: keine Härtungs-Hooks, unabhängig von den Einstellungen |
| `COURSE_CAPTAIN_MONITOR_KEY` | Schlüssel für Einzelprüfungen von `/health` und `/monitor` (Header `X-CC-Monitor-Key`; `?key=` wird ignoriert) |
| `COURSE_CAPTAIN_PRIVACY_JOURNAL_DIR` | Ordner außerhalb des Backups für den Journal-Kopf der Zustandsepoche; nur damit erkennt Course Captain einen Restore am gleichen Ort |
| `COURSE_CAPTAIN_SECRET_KEY` | wird im Systemstatus (H-33) und im Diagnosepaket nur als gesetzt/leer gemeldet; die Schlüssel leitet Course Captain heute aus den WordPress-Salts ab |

Nur lesen (vom Plugin gesetzt): `COURSE_CAPTAIN_VERSION`, `COURSE_CAPTAIN_CONTRACT_VERSION`, `COURSE_CAPTAIN_MIN_PHP`, `COURSE_CAPTAIN_MIN_WP`, `COURSE_CAPTAIN_FILE`, `COURSE_CAPTAIN_DIR`. Nur für die Testsuite: `COURSE_CAPTAIN_TESTING` (schaltet Testhilfen frei; auf echten Websites nie setzen).

## 7. Entwicklung und QA

`composer lint`, `composer analyse` (PHPStan), `composer test` (Unit), `composer test:integration`, `composer test:integration-ms`, `composer guard:free` (keine Updater/Lizenzclients in Free), `composer guard:textdomain`, `php tools/docs/settings-doc.php --check` (Einstellungshandbuch aktuell). Was die CI davon ausführt: [`docs/CI-MATRIX.md`](../CI-MATRIX.md). Präfixe: `ccap_` für Rollen, Rechte, Tabellen, Cron und Meta; `course_captain_` für Optionen und Hooks; Textdomain `course-captain`.

# Acme Course Connector – Beispiel für den Connector-Vertrag v1

Kleinstes lauffähiges Connector-Plugin für Course Captain (ID `acme-example`, Fähigkeit `event_subscriber`, dazu `ConfigurableConnector` und `DiagnosticConnector`). Erklärung, Installation auf einer Testseite und Checkliste: [SDK-Anleitung §2](../README.md#2-schnellstart-mit-dem-beispiel-connector).

- Nicht Teil des Course-Captain-ZIP (`docs/` ist `export-ignore` und in der Negativliste von `tools/release/check-zip.php`).
- `tests/integration/SdkExampleConnectorTest.php` lädt `acme-course-connector.php` und prüft Registrierung, Freigabe, Zustellung über die Outbox, Deduplizierung und Einstellungen; PHPStan prüft den Ordner (`phpstan.neon.dist`).
- Codestil prüfen: `vendor/bin/phpcs --standard=docs/sdk/example-connector/phpcs.xml.dist docs/sdk/example-connector` (eigenes Präfix `acme_course_connector`/`AcmeCourseConnector`, Textdomain `acme-course-connector`).
- Für ein eigenes Plugin: Namensraum, Präfix, Textdomain, Connector-ID und Option umbenennen.

# SUITE-111 / SEAM-110 · Dokumentationspaket, Betriebsrezepte und Leerzustände – Nachweis (Kern-Teil)

**Stand:** 09.12.2026 · **Branch:** `r14-c` (auf `8a1d8a1`)
**TODO:** SUITE-111 „Dokumentationspaket: SDK, Beispiel-Connector, API-Referenz, Datenfluss, Fehlerkatalog, Migration, Deinstallation, Datenschutz, Betriebsanleitung und CI-Matrix“ (Z. 786); SEAM-110 „Dokumentierte Betriebsrezepte, Screens/Leerzustände, Fehlerkatalog und Betreiberhandbuch“ (Z. 819, Duplikat).
**Quellen:** R0-19 (Vertragsflächen), R0-34 (Integrationsstatus, Support), R0-18 §1 (CI), R3-01/R3-10/R3-12/R3-14/R3-16/R3-17 (Connector-Vertrag), SUITE-109/SEAM-105 (`IntegrationHelp`). Keine neuen Entscheidungen, keine Codeänderung in `src/`.

## 1. Ergebnis in einem Satz

Die offenen Teile des Dokumentationspakets sind für den Free-Kern geliefert und gegen den Code abgesichert: SDK-Anleitung, lauffähiger Beispiel-Connector mit Integrationstest, Datenflussbilder, Betreiberhandbuch je Connector-Typ mit Fehlerkatalog, Betriebsrezepte und Leerzustände sowie die CI-Matrix; offen sind nur partnerspezifische Fehlerbilder, die die echten Partner-Plugins brauchen (captain-pro).

## 2. Lückenanalyse

| Teil | Vorhanden vorher | Jetzt |
|---|---|---|
| SDK | Vertrag normativ in `docs/API.md` §4, Einstieg `docs/user/entwickler.md` §5 | **neu** `docs/sdk/README.md`: Laden/Registrierung, Interface `Connector`, Fähigkeiten und optionale Interfaces (`ConfigurableConnector`, `DiagnosticConnector`, `ContextAwareSubscriber`, `FlowOwnerConnector`, `GrantSourceConnector`, `CodeRedeemer`), Handshake und Freigabe, Ereignisse (at-least-once, `event_id`, `object_version`, `PermanentDeliveryError`), Befehle und Idempotenz, Abfragen, `flow_owner`, Einstellungen/Geheimnisse, Fehlerkatalog-Verweise, Versionierung, Testmuster, Checkliste |
| Beispiel-Connector | – | **neu** `docs/sdk/example-connector/` (Plugin „Acme Course Connector“, ID `acme-example`: `EventSubscriber` + `ConfigurableConnector` + `DiagnosticConnector`, Deduplizierung, Reihenfolge, Einstellung, Geheimnis aus Konstante, `uninstall.php`, eigenes `phpcs.xml.dist`) |
| API-Referenz | `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/api/*` | vorhanden, verlinkt |
| Datenfluss | Text in API.md | **neu** `docs/sdk/datenfluss.md`: Überblick, eingehender Befehl, ausgehende Zustellung, Abgleich/Wiederherstellung, Übernahme einer Mail (fünf Mermaid-Diagramme) |
| Fehlerkatalog | REST-Codes `docs/user/troubleshooting.md` §2; Fehlerklassen nur im Code (`IntegrationHelp`) | **neu** `docs/user/integrationen.md` §3: 13 Fehlerklassen mit Anzeige, Bedeutung, Retry, nächstem Schritt; connector-spezifische `ccap_*`-Codes mit HTTP-Status |
| Migration | `docs/user/installation.md` §2.1, `docs/KOMPATIBILITAET.md` §2 | vorhanden, verlinkt |
| Deinstallation | `docs/user/installation.md` §6, `docs/user/datenschutz.md` §6 | vorhanden; Rezept BR-06 „Connector stilllegen“ ergänzt |
| Datenschutz | `docs/user/datenschutz.md` | vorhanden; Datenklassen der Connectoren in SDK §6 und Handbuch §5.4 |
| Betriebsanleitung je Connector | Zustände in API.md, Admin-Texte im Code | **neu** `docs/user/integrationen.md`: Orte (Admin-Seiten, Site Health, Protokoll, REST, CLI), 17 Zustandszeilen mit Anzeige und Maßnahme, Wiederherstellungsaktionen mit WP-CLI, Abschnitte WooCommerce, Voucher Captain, Mitgliedschaften, andere Captain-Plugins |
| Betriebsrezepte, Screens/Leerzustände (SEAM-110) | – | **neu** `docs/user/betrieb.md`: BR-01…BR-08, 23 Leerzustände der Admin-Seiten, grüne Systemstatus-Prüfungen, 4 Leerzustände im Lernbereich (alle Texte aus `src/` und der „Sie“-Übersetzung) |
| CI-Matrix | Zeilen in `docs/KOMPATIBILITAET.md` (`ci_rows`) | **neu** `docs/CI-MATRIX.md`: Auslöser, alle Jobs (J-01…J-17b) mit lokalem Gegenstück, DB-/Laufzeitzeilen, Lücken; `.github/` unverändert |

## 3. Absicherung (Tests)

| ID | Test | Nachweis |
|---|---|---|
| SDK-001 | `tests/integration/SdkExampleConnectorTest.php::test_SDK_001_example_registers_through_the_hook` | Plugin-Datei hängt sich an `course_captain_register_connectors_v1`; echte `ConnectorRegistry::boot()`; `active_compatible/not_enabled`; Felder und Prüfungen erreichen `ConnectorSettings`; Freigabe → `connected/ok`; Verbindungstest ok |
| SDK-002 | `…::test_SDK_002_example_receives_an_event_through_the_outbox` | vor der Freigabe nichts; nach der Freigabe `grant.*` über `OutboxDispatcher::dispatch()`; `last_success.kind = delivery`; Doppelzustellung und ältere `object_version` ohne Wirkung |
| SDK-003 | `…::test_SDK_003_settings_reach_the_connector` | gespeicherte Einstellung wirkt im Connector; Envelope ohne `event_id` → `PermanentDeliveryError` |
| – | `tests/unit/SdkDocsTest.php` (4 Tests) | jede in SDK-Anleitung, Datenfluss, Betreiberhandbuch, Betriebsrezepten und CI-Matrix genannte Klasse, Methode, Konstante existiert; jeder Hook, jede Option, jedes Recht, jede Tabelle und jeder `ccap_*`-Code steht als Literal in `src/` (Ausnahme `course_captain_event_v1`, als Pro in API.md geführt); relative Links lösen auf; Beispiel nicht im ZIP, von PHPStan geprüft |
| – | `tests/unit/UserDocsStateTest.php` | prüft jetzt auch `betrieb.md` und `integrationen.md` auf erledigte, aber noch als geplant geführte Aufgaben |

Nicht ausgeliefert: `docs/` ist `export-ignore` (`.gitattributes`) und in der Negativliste von `tools/release/check-zip.php`; der Free-Guard prüft nur `src`, `assets`, `blocks`, `templates`, `build`. `phpstan.neon.dist` analysiert zusätzlich `docs/sdk/example-connector`.

## 4. Offen (partnerabhängig)

- Shop-spezifische Fehlerbilder des WooCommerce-Connectors (HPOS, Block-Checkout, Teilerstattung) und die Zuordnungen der Mitgliedschafts-Brücken (MBR-001…MBR-010): brauchen die echten Partner-Plugins und die Pro-Connectoren; Dokumentation mit den Connectoren in captain-pro. Die TODO-Zeilen bleiben deshalb offen (`Stand 09.12.2026`).

## 5. Fragen an den Inhaber

1. `ConnectorRegistry` (Argument des stabilen Hooks), `ConnectorSettings::values()` (in API.md als Leseweg genannt), `PermanentDeliveryError` sowie `GrantSourceAdapter`/`SourceStatusMapper` (Namensraum `CourseCaptain\Access`) tragen kein `@api`-Tag, obwohl API.md sie als Vertragsteil beschreibt. Sollen sie vor 1.0.0 als `@api` markiert werden (und die beiden Access-Interfaces einen Alias im Namensraum `CourseCaptain\Connector` erhalten)?
2. Soll das SDK-Beispiel zusätzlich als eigenes ZIP (Entwickler-Download) gebaut werden, oder bleibt es reine Repository-Dokumentation?

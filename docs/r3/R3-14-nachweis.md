# R3-14 · Woo-/Voucher-Settings und Partnerdiagnose – Nachweis (Free-Kern-Teil)

**Stand:** 01.12.2026 · **Branch:** `r11-h` (auf `main` c3012be)
**DoD (TODO R3-14):** Nur bei vorhandenem Connector sichtbare Settings; Mapping, Failure-Recovery, Dedupe und Rechte geprüft.
**Nachweisform (TODO):** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe.
**Voraussetzungen:** R3-03 (Kern-Teil erledigt, Pro-Teil offen), R3-05 (erledigt), R1-36 (erledigt).
**Aufteilung (Inhaberentscheidung vom 30.11.2026, E-53):** WooCommerce- und Voucher-Connector sind Pro und liegen nur in `captain-pro` (`addons/course-captain-pro`). Der Kern liefert nach R0-04 **K-11** nur die Registries, in die ein aktiver Adapter seine Einstellungen und Diagnoseeinträge einträgt; ohne Adapter erscheint nichts (R0-27 **SET-127**, K43-50/K43-51).

| Teil | Ort | Inhalt | Stand |
|---|---|---|---|
| **Kern** (dieser Nachweis) | `src/Connector/`, `src/Ops/` | Einstellungsbrücke `ConfigurableConnector` und Partnerdiagnose `DiagnosticConnector` mit Anzeige auf der Connector-Seite, Validierung, Rechten, Nonce, Audit, Geheimnissen nur aus Konstanten, Diagnosepaket | **erledigt** |
| **Pro-Teil** | captain-pro | Woo-Felder (z. B. Preishinweis INV-C-075, Gastkauf, Erstattungsregel-Vorgabe), Voucher-Felder, Produkt-Mapping-UI (E-461/E-465), Mapping-Diagnose (INV-B-034, INV-D-017), Shop-Status/HPOS (BS-20, INV-D-039), Dispute-Geheimnisse (INV-B-105, E-87) – jeweils über die beiden Interfaces | **offen** (captain-pro muss die Interfaces implementieren) |

## 1. Ergebnis in einem Satz

Ein Connector kann jetzt Einstellungsfelder und Partnerprüfungen erklären; der Kern zeigt sie auf seiner Seite unter Systemstatus → Integrationen nur, solange der Connector registriert ist, prüft und speichert die Werte mit den Regeln des Einstellungsregisters, lässt nur Betreiber mit #20 schreiben, protokolliert geänderte Schlüssel ohne Werte, liest Geheimnisse nur aus `wp-config.php` und isoliert jeden Fehler des Connectors – Free ohne Connector bleibt unverändert.

## 2. Feld- und UI-Vertrag (Merkmale `connectors.settings.v1`, `connectors.diagnostics.v1`)

| Element | Vertrag |
|---|---|
| `ConfigurableConnector::settings_fields()` | Schlüssel `^[a-z][a-z0-9_]{0,39}$`; `type` ∈ `bool, int, enum, set, string, text, email, url, host_list`; Pflicht `default` (muss gültig sein), `label`; optional `description`, `min`, `max`, `values` (`enum`/`set`, ≤ 50, `^[a-z0-9_.-]{1,64}$`), `labels`, `secret` (nur `string`); ≤ 30 Felder; Objekte/Closures, unbekannte Typen, ungültige Vorgaben → verworfen und auf der Seite genannt |
| Anzeige | Abschnitt „Connector-Einstellungen“ auf der Connector-Seite, nur bei registriertem Connector; Formular nur mit #20 (`ccap_manage_integrations`), sonst schreibgeschützte Tabelle (#22); `label for`, `aria-describedby` für Beschreibungen, `fieldset`/`legend` für Mehrfachauswahl, Checkbox mit eigenem Label |
| Speichern | `admin-post` → `OpsScreen::process()` → `ConnectorScreen::process( 'integration_settings' )`: Nonce `ccap_integration_settings_<id>`, #20, ein ungültiges Feld lehnt alles ab (`ccap_invalid_param`, `data.fields`), nicht gesendete Felder behalten ihren Wert; Option `course_captain_connector_settings` (nicht autoload); Audit `integration.settings_changed` mit `keys` ohne Werte; Action `course_captain_connector_settings_changed( $id, $changed )` |
| Lesen | `ConnectorSettings::values( $id )` (Vorgabe, wenn nichts oder Ungültiges gespeichert ist); gespeicherte Werte bleiben erhalten, wenn der Connector fehlt oder einen Schlüssel nicht mehr erklärt |
| Geheimnisse | nur Konstante `COURSE_CAPTAIN_<ID>_<SCHLÜSSEL>` (E-87, erste Variante); kein Eingabefeld, Anzeige nur „in der wp-config.php gesetzt“ / „nicht gesetzt“, nie gespeichert, nie im Diagnosepaket |
| `DiagnosticConnector::diagnostics()` | `list<{id, status: good|recommended|critical, label, detail?}>`; ≤ 20 Einträge, Klartext ohne Markup (200/500 Zeichen); Abschnitt „Partnerdiagnose“; Ausnahme → eine kritische Zeile `diagnostics_failed` ohne Meldungstext |
| Diagnosepaket | `connectors.registered[].partner_checks[]` nur `id`/`status`, `settings_keys[]` ohne Werte |
| Deinstallation | Option in `UninstallManifest::OPTIONS` |

## 3. Dateien

| Datei | Änderung |
|---|---|
| `src/Connector/ConfigurableConnector.php` | **neu**: Interface |
| `src/Connector/DiagnosticConnector.php` | **neu**: Interface |
| `src/Connector/ConnectorSettings.php` | **neu**: Normalisierung, Werte, Speichern, Prüfungen |
| `src/Ops/ConnectorScreen.php` | Aktion `integration_settings`, Abschnitte „Partnerdiagnose“ und „Connector-Einstellungen“ |
| `src/Ops/OpsScreen.php` | Erfolgsmeldung `integration_settings_saved` |
| `src/Ops/Diagnostics.php` | `partner_checks`, `settings_keys` je Connector |
| `src/Ops/AuditView.php` | Beschriftung „Connector-Einstellungen geändert“ |
| `src/Contract/Api.php` | Merkmale `connectors.settings.v1`, `connectors.diagnostics.v1` |
| `src/Kernel/UninstallManifest.php` | Option `course_captain_connector_settings` |
| `tests/support/FakeConfigurableConnector.php` | **neu**: neutrales Test-Double |
| `tests/integration/ConnectorSettingsTest.php` | **neu**: CST-001…CST-010 |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/api/hooks.v1.json` | Vertragstext, Changelog, Hook-Snapshot (eine Action) |
| `languages/*` | 14 neue Texte, de_DE (du) und de_DE_formal (Sie) |

Kein Schemawechsel (bleibt 1.2.0), keine neue REST-Route.

## 4. Tests (`@group R3-14`)

| Test | Fall | positiv / negativ |
|---|---|---|
| CST-001 `hidden_without_connector` | SET-127: ohne Connector bzw. Connector ohne Interface keine Felder, keine Diagnose, Speichern `ccap_not_found`; gespeicherte Werte bleiben | negativ |
| CST-002 `form_rendered_while_registered` | Formular mit Labels, Beschreibung, Nonce je Connector, Vorgaben; Geheimnis ohne Eingabefeld; Merkmale gemeldet | positiv |
| CST-003 `save_audit_unchanged` | Speichern, nicht autoload, Audit nur Schlüssel, Action, zweites Speichern `unchanged`, Geheimnis nie gespeichert/angezeigt | positiv |
| CST-004 `invalid_values_rejected` | außerhalb `max`, SQL-artige Eingabe, unbekannter Enum-Wert, ungültige Adresse, `0` unter `min` → nichts gespeichert, nichts protokolliert | negativ |
| CST-005 `rights_and_nonces` | Support (#22) und Lernende `ccap_forbidden`; Nonce an Connector und Aktion gebunden; Connector-Akteur nie; #22 liest ohne Formular; CLI darf | negativ/positiv |
| CST-006 `values_survive_missing_connector` | Connector fehlt → Seite „nicht gefunden“, Werte bleiben; neue Version ohne Schlüssel → Schlüssel bleibt gespeichert; Deinstallationsliste | positiv |
| CST-007 `invalid_definitions_and_isolation` | falscher Schlüssel, Closure, unbekannter Typ, ungültige Vorgabe, ohne Label, Geheimnis ≠ `string` verworfen und genannt; Markup entfernt; Ausnahme isoliert, kein Meldungstext | negativ |
| CST-008 `secret_from_constant` | Konstante gelesen, Seite „gesetzt“, Wert weder auf der Seite noch im Diagnosepaket (eigener Prozess) | positiv |
| CST-009 `partner_diagnosis` | Normalisierung (ID, Status, Länge, 20er-Grenze), Markup und Personendaten nicht im Diagnosepaket, Ausnahme → `diagnostics_failed`, ohne Connector leer | positiv/negativ |
| CST-010 `set_and_list_fields` | Mehrfachauswahl mit Leer-Marker („nichts angehakt“), Hostliste je Zeile, nicht gesendet = behalten, unbekannter Wert abgelehnt | positiv/negativ |

## 5. Abbildung der DoD

| DoD-Teil | Kern (hier) | Pro (captain-pro) |
|---|---|---|
| Nur bei vorhandenem Connector sichtbare Settings | CST-001, CST-002, CST-006 | Woo-/Voucher-Felder über `ConfigurableConnector` |
| Mapping | Kernvertrag der Grant-Quellen und Platzgruppen (R3-02 SSG-001…006); Mapping-Diagnose als `DiagnosticConnector`-Eintrag möglich (CST-009) | Produktreiter und Mapping-Prüfung (E-461, E-465, INV-B-034) |
| Failure-Recovery | Connector-Seite mit Retry/Verwerfen/Pause/Reconcile/Replay (R3-10 MON-001…012, R3-12 EVC) | connector-spezifische Prüfungen |
| Dedupe | Inbox-Dedupe und Idempotenz (R3-01 CONN, R3-19 FES/FX-09) | Woo-Hook-Dedupe (WOO-1xx) |
| Rechte | CST-005 (#20/#22, Nonce, Connector-Akteur), MON-008 | – |

## 6. Security- und Accessibility-Review (Agent, keine Freigabe)

- **Security:** Schreiben nur mit #20 und Nonce je Connector und Aktion; Eingaben ausschließlich über `SettingsSchema::validate()` und Kürzung; Ausgaben mit `esc_html`/`esc_attr`/`esc_textarea`; Connector-Texte ohne Markup; keine Funktionscodes in Definitionen; Geheimnisse nie in Datenbank, HTML, Audit oder Diagnosepaket; Ausnahmen des Connectors über `ConnectorRegistry::guard()` ohne Meldungstext. Kein neuer öffentlicher Endpunkt.
- **Accessibility:** jedes Feld mit sichtbarem Label (`label for` bzw. `legend`), Beschreibungen per `aria-describedby`, native Steuerelemente, Tabellen mit `caption` und `scope`. Ein axe-Lauf auf der Connector-Seite mit Test-Connector steht aus (kein Playwright-Lauf in diesem Durchgang).
- **Freigabe:** durch die Inhaberin offen.

## 7. Offen

| Thema | Wohin |
|---|---|
| Woo-/Voucher-Felder, Mapping-UI, Shop-/HPOS-Diagnose, Dispute-Geheimnisse über die neuen Interfaces | captain-pro |
| Verschlüsselte Ablage von Geheimnissen in der Datenbank (E-87, zweite Variante) | Frage an die Inhaberin; bisher nur Konstanten |
| Connector-Einstellungen im Einstellungs-Export/-Import (`SettingsTransfer`) und WP-CLI | Folgeaufgabe, falls gewünscht |
| axe-Lauf der Connector-Seite | mit dem nächsten Playwright-Durchgang |

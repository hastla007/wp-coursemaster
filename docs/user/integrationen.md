# Betreiberhandbuch: Integrationen und Connectoren

Geprüft gegen: `src/Ops/{OpsScreen,ConnectorScreen,IntegrationStatus,IntegrationHelp,ProviderStatus,ConnectorRecovery,ConnectorAlerts,SourceReview,OpsCommand,Diagnostics}.php`, `src/Connector/{ConnectorRegistry,ConnectorHealth,ConnectorSettings,FlowOwnership}.php`, `src/Learner/CodeRedeemRoutes.php`, Übersetzungen `languages/course-captain-de_DE_formal.po` (Stand 09.12.2026).

> Für wen: Betreiberinnen und Betreiber einer Website, auf der Course Captain mit WooCommerce, Voucher Captain, einem Mitgliedschafts-Plugin oder einem anderen Captain-Plugin zusammenarbeitet. Technischer Hintergrund für Connector-Autoren: [`docs/sdk/README.md`](../sdk/README.md), Datenfluss: [`docs/sdk/datenfluss.md`](../sdk/datenfluss.md). Allgemeine Fehlercodes und Runbooks: [troubleshooting.md](troubleshooting.md). Leere Listen und Betriebsrezepte: [betrieb.md](betrieb.md).

**Grundsatz:** Course Captain liefert im Free-Kern keine Connectoren, nur den Andockpunkt. Die Connectoren für WooCommerce, Voucher Captain und Mitgliedschafts-Plugins kommen mit Course Captain Pro (captain-pro). Fehlt ein Connector oder fällt er aus, arbeitet Course Captain weiter: vorhandene Zugänge bleiben, nichts wird automatisch widerrufen.

## 1. Wo Sie was sehen

Die Oberfläche ist in Englisch geschrieben und übersetzt; hier stehen die englischen Bezeichnungen mit der deutschen Übersetzung („Sie“-Fassung).

| Ort | Inhalt | Recht |
|---|---|---|
| **Course Captain › System status › Integrations** (*Systemstatus › Integrationen*), Filter *Only detected* / *All known* („Nur erkannte“ / „Alle bekannten“) | erkannte Partner-Plugins mit Zustand, gefundener/benötigter Version, Vertrag und Datenschutzklasse | `ccap_view_system_status` |
| ebenda, Abschnitt *Suite provider status* („Suite-Providerstatus“) | je Partner/Connector: Zustand, Vertragsversion, letztes angenommenes Ereignis, letzter empfangener Befehl, letzter Fehler mit Correlation-ID | `ccap_view_system_status` |
| ebenda, Abschnitt *Connectors* („Connectoren“) | registrierte Connectoren mit Vertrag, letzter Annahme, letztem Fehler; Schaltflächen *Enable connector* („Connector freigeben“), *Disable connector* („Connector abschalten“), *Test connection* („Verbindung testen“); abgelehnte Registrierungen | Aktionen: `ccap_manage_integrations` |
| **Connector-Detailseite** (Link in der Connector-Zeile; Adresse `admin.php?page=course-captain-status&area=integrations&connector=<id>`) | *Health and failed events* („Zustand und fehlgeschlagene Ereignisse“) mit Schwellen, *Last error* („Letzter Fehler“) mit Erklärung und nächstem Schritt, *Partner diagnosis* („Partnerdiagnose“), *Connector settings* („Connector-Einstellungen“), *Takeover of Course Captain flows* („Übernahme von Course-Captain-Abläufen“), *Failed events* („Fehlgeschlagene Ereignisse“), *Repair* („Reparatur“), *Support export* („Supportexport“) | Lesen `ccap_view_system_status`; Aktionen `ccap_manage_integrations`, Massenaktionen zusätzlich `ccap_run_maintenance` |
| Werkzeuge › Website-Zustand, Test *Course Captain connectors* | Hinweis, wenn ein freigegebener Connector gestört ist, mit Dead-Letter-Zahl | – |
| Course Captain › System status, Prüfungen H-27/H-28 (Outbox) und H-29a (Prüfmarkierung „Quelle liefert nicht mehr“) | Zustellrückstau, Dead Letters, Zugänge fehlender Quellen ([admin.md](admin.md) §3) | `ccap_view_system_status` |
| **Course Captain › Audit log** (*Protokoll*), Bereich *ops* | Freigaben, Abschaltungen, Tests, Wiederholungen, Verwerfen, Pause, Abgleich, Replay, Übernahmen, Einstellungsänderungen (nur Schlüssel), Zustandswechsel | `ccap_view_audit_log` |
| REST `GET /course-captain/v1/integrations[/<id>]` | derselbe Datensatz wie der Suite-Providerstatus | `ccap_view_system_status` |
| WP-CLI `wp course-captain integrations …` | siehe §4 | Systemakteur |

**Admin-Hinweise:** Course Captain zeigt einen Hinweis, wenn ein Connector `failed` ist, länger als 7 Tage angehalten ist oder Dead Letters älter als 24 Stunden hat, und schickt beim Wechsel nach `failed` höchstens einmal je 24 Stunden eine Mail ohne Personendaten an die Website-Administration (nicht im Ausgangsmodus `off` und nicht im Haltemodus). Bei übernommenen Mails kommen die Hinweise `ccap_flow_handover` und `ccap_flow_fallback` hinzu.

## 2. Zustände

Die Spalte *State* zeigt eine deutsche Bezeichnung und den technischen Code `zustand/grund`.

| Code | Anzeige | Bedeutung | Was tun |
|---|---|---|---|
| `not_installed/not_found` | Nicht installiert | Partner-Plugin fehlt. Course Captain funktioniert ohne. | nichts |
| `inactive/plugin_inactive` | Deaktiviert | installiert, nicht aktiv; bestehende Zugänge bleiben, Zustellungen warten | Plugin unter *Plugins* aktivieren |
| `active_compatible/connector_missing` | Erkannt | Partner aktiv und kompatibel, aber kein Connector installiert | Connector (Course Captain Pro) installieren, wenn ein Austausch gewünscht ist |
| `active_compatible/no_exchange_planned` | Erkannt | Partner aktiv; Course Captain sendet ihm nichts (heute Affiliate Captain) | nichts |
| `active_incompatible/no_published_contract` | Kein Vertrag | Partner aktiv, aber noch ohne vereinbarten Austauschvertrag (Pass, Form, Workflow, Review Captain) | nichts; kommt mit einem späteren Release |
| `active_incompatible/version_too_low` / `version_too_high` / `contract_major_mismatch` | Nicht kompatibel | Partnerversion außerhalb des benötigten Bereichs | Partner-Plugin bzw. Course Captain oder Connector aktualisieren, dann *Verbindung testen*; wartende Ereignisse bleiben |
| `active_incompatible/connector_contract_mismatch` | Nicht kompatibel | Connector unterstützt die Vertragsversion von Course Captain nicht; er bleibt abgeschaltet | Connector oder Course Captain aktualisieren |
| `active_compatible/not_enabled` | Nicht freigegeben | Connector kompatibel, aber noch nicht freigegeben; kein Austausch | Datenschutzklasse und Ereignisse prüfen, dann *Connector freigeben* |
| `connected/ok` | Verbunden | freigegeben, tauscht Daten aus | nichts |
| `degraded/retries_pending` | Gestört | einzelne Ereignisse warten auf die nächste Wiederholung | abwarten; nur eingreifen, wenn es anhält |
| `degraded/dead_letters_present` | Gestört | Ereignisse nach 8 Versuchen nicht zugestellt (Dead Letter) | Ursache nach Fehlerklasse (§3) beheben, dann erneut zustellen oder verwerfen |
| `degraded/queue_stale` | Verzögert | Ereignisse warten länger als 15 min | WP-Cron bzw. Server-Cron prüfen ([troubleshooting.md](troubleshooting.md) §3) |
| `degraded/paused_by_admin` | Angehalten | Zustellung von Hand angehalten; Befehle des Connectors (z. B. Widerrufe) laufen weiter | so bald wie möglich *Zustellung fortsetzen*; wartende Ereignisse verfallen nach 30 Tagen |
| `failed/auth_failed` | Fehlgeschlagen | Partner lehnt Anmeldung/Schlüssel ab | Schlüssel in den Connector-Einstellungen bzw. in `wp-config.php` prüfen, dann *Verbindung testen* |
| `failed/dead_letter_threshold` | Fehlgeschlagen | mindestens 3 neue Dead Letters in 60 min | Ursache beheben, *Verbindung testen*; ein erfolgreicher Test startet die Zustellung wieder |
| `failed/consecutive_failures` | Fehlgeschlagen | 10 ausgehende Fehler in Folge | wie oben |
| `failed/health_check_failed` | Fehlgeschlagen | Verbindungstest 3-mal in Folge gescheitert oder Fehler in der Erkennung | wie oben; bei Bedarf Supportexport an den Support |

Ein `failed` oder angehaltener Connector bekommt keine Ereignisse; sie bleiben `pending`, bis er wieder läuft. Die Schwellen ändert nur ein Entwickler (Filter `course_captain_connector_health_thresholds`).

## 3. Fehlerklassen (Fehlerkatalog der Integrationen)

Die Detailseite zeigt unter *Letzter Fehler* und in der Liste *Fehlgeschlagene Ereignisse* eine Fehlerklasse mit Erklärung und nächstem Schritt. Der Retry-Hinweis sagt, ob eine Wiederholung hilft: **auto** (Course Captain wiederholt selbst), **nach Behebung** (erst Ursache beheben), **nie**.

| Klasse | Anzeige | Bedeutung | Retry | Nächster Schritt |
|---|---|---|---|---|
| `timeout` | Zeitüberschreitung | Partner hat nicht rechtzeitig geantwortet | auto | bei Häufung Auslastung des Partnersystems prüfen |
| `network` | Netzwerkfehler | Verbindung zum Partner nicht möglich | auto | hält es an: Erreichbarkeit des Partnersystems prüfen |
| `rate_limited` | Zu viele Anfragen | Partner nimmt vorübergehend nichts an | auto | nichts tun |
| `partner_error` | Partner meldet Fehler | Partner-Plugin oder Connector meldet einen Verarbeitungsfehler | auto | Correlation-ID im Protokoll des Partner-Plugins suchen; nach Behebung erneut zustellen |
| `hold_mode` | Zurückgehalten | Haltemodus der ganzen Website | auto | Website-Identität prüfen und Nachrichten freigeben ([installation.md](installation.md) §3) |
| `auth_failed` | Anmeldung fehlgeschlagen | Schlüssel abgelehnt | nach Behebung | Schlüssel prüfen/erneuern, Verbindung testen |
| `not_configured` | Einrichtung unvollständig | Pflichteinstellungen fehlen | nach Behebung | Connector-Einstellungen ergänzen, Verbindung testen |
| `incompatible_contract` | Nicht kompatibel | Versionen passen nicht zusammen | nach Behebung | Partner-Plugin oder Connector aktualisieren; wartende Ereignisse bleiben |
| `validation` | Daten abgelehnt | Partner hält die Daten für ungültig | nach Behebung | Ursache mit dem Support des Partner-Plugins klären, dann erneut zustellen oder verwerfen |
| `conflict` | Konflikt | Partner hat einen anderen Stand | nach Behebung | *Mit der Quelle abgleichen*, dann erneut zustellen |
| `not_allowed` | Nicht erlaubt | Partner erlaubt die Aktion nicht | nach Behebung | Rechte des Connectors im Partner-Plugin prüfen |
| `internal` | Interner Fehler | unerwarteter Fehler (auch jede unbekannte Klasse) | nach Behebung | *Supportexport herunterladen* und mit der Correlation-ID an den Support geben |
| `retention` | Zu lange gewartet | länger als die Aufbewahrungsfrist (30 Tage) gewartet | nie | verwerfen; ein *Replay* ab dem Datum stellt es erneut zu, solange das Ereignis noch gespeichert ist |

**Fehlercodes**, die Sie in Meldungen, im Protokoll oder bei Lernenden sehen können (Format und allgemeine Codes: [troubleshooting.md](troubleshooting.md) §2):

| Code | HTTP | Wo | Bedeutung |
|---|---|---|---|
| `ccap_integration_state_invalid` | 409 | Detailseite, CLI | Aktion im aktuellen Zustand nicht möglich (z. B. nicht freigegeben, angehalten, zu oft wiederholt; `reason` nennt den Grund) |
| `ccap_feature_unavailable` | 404 | Befehle des Connectors, Code-Einlösung | Connector nicht freigegeben oder Partner inaktiv (`reason: not_enabled|partner_inactive`); ohne Code-Einlöser gibt es die Einlöseroute nicht |
| `ccap_incompatible_contract` | 409 | Befehle des Connectors | Vertragsversion passt nicht |
| `ccap_source_not_allowed` | 403 | Befehle des Connectors | Connector wollte Zugänge einer fremden Quelle ändern |
| `ccap_idempotency_conflict` | 409 | Befehle des Connectors | gleicher Schlüssel mit anderem Inhalt (Fehler im Connector) |
| `ccap_conflict` | 409 | Übernahme von Abläufen | Ablauf hat schon einen anderen Übernehmer |
| `ccap_rate_limited` | 429 | Verbindungstest im Admin, Code-Einlösung | höchstens 10 Tests je Connector und Stunde (`bucket: integration_action`); Code-Einlösung 10 je Konto und 30 je IP und Stunde (`bucket: code_redeem`) |
| `ccap_reason_required` | 422 | Verwerfen, Anhalten, Replay | Begründung fehlt oder ist kürzer als 10 Zeichen |
| `ccap_code_*`, `ccap_partner_error` | 4xx/502 | Code-Einlösung (Lernende) | siehe §5.2 |

## 4. Wiederherstellung: Aktionen und WP-CLI

| Aktion (Detailseite) | WP-CLI | Wirkung |
|---|---|---|
| *Verbindung testen* | `wp course-captain integrations test <id>` | Verbindungstest ohne Personendaten; ein Erfolg beendet die Fehlerserie und startet die Zustellung wieder (Audit `integration_tested`) |
| *Erneut zustellen* / *Alle fehlgeschlagenen Ereignisse erneut zustellen* | `integrations retry <id>` | `failed`/`dead` → erneut, dieselbe Ereignis-ID; höchstens 1 000 je Lauf, höchstens 5 manuelle Wiederholungen je Ereignis |
| *Verwerfen* / *Alle fehlgeschlagenen Ereignisse verwerfen* | `integrations discard <id>` | als verworfen markieren (`skipped/discarded`); Ereignis bleibt im Protokoll; Begründung ≥ 10 Zeichen, zusätzlich `ccap_run_maintenance` |
| *Zustellung anhalten* / *Zustellung fortsetzen* | `integrations pause <id>` / `integrations resume <id>` | Ereignisse warten (höchstens 30 Tage); Befehle des Connectors laufen weiter |
| *Mit der Quelle abgleichen* | `integrations reconcile <id>` | fragt den Connector nach dem Stand der Quelle (eine Referenz oder bis zu 200 je Lauf, „Fortsetzen“) und gleicht Zugänge an; nur Quell-Connectoren, zusätzlich `ccap_run_maintenance` |
| *Ereignisse erneut senden* | `integrations replay <id> --since=<datum> [--types=grant.*] [--include-delivered] --reason=<text> --yes` | stellt gespeicherte Ereignisse ab Datum erneut zu (höchstens 10 000 je Lauf); nicht bei angehaltener Zustellung; Begründung, zusätzlich `ccap_run_maintenance` |
| *Connector freigeben* / *Connector abschalten* | `integrations enable <id> [--privacy-tags=…]` / `integrations disable <id> [--reason=…]` | Freigabe bzw. Ende des Austauschs; Abschalten nimmt keine Zugänge zurück, offene Zustellungen enden als `skipped/disabled` und beendet alle angenommenen Übernahmen |
| *Supportexport herunterladen* | `wp course-captain diagnostics --integration=<id> [--output=<datei>]` | JSON für den Support ohne Namen, E-Mail-Adressen, Nutzer-IDs, Inhalte, Begründungen, Geheimnisse |
| – | `integrations status`, `integrations providers [--all] [--format=json]`, `integrations health <id>`, `integrations failures <id>`, `integrations flows <id>` | lesen |

## 5. Je Connector-Typ

### 5.1 WooCommerce (Quell-Connector, Pro)

- **Erkennung:** über die Konstante `WC_VERSION`; benötigt ab 8.0.0. Ohne Connector: „Erkannt“ (`active_compatible/connector_missing`).
- **Fähigkeit:** `grant_source` – Bestellpositionen werden zu Zugängen mit der Bestellung als Quelle; Änderungen der Bestellung (z. B. Erstattung) wirken nur auf die Zugänge dieser Quelle. Ein manueller oder fremder Widerruf wird nie durch die Quelle aufgehoben.
- **Typische Fehler:** `incompatible_contract` nach einem WooCommerce-Update außerhalb des Bereichs (`version_too_high`); `conflict` bei abweichendem Bestellstand; `partner_error`/`internal` bei Fehlern im Shop.
- **Shop deaktiviert oder entfernt:** Zustand „Deaktiviert“ bzw. „Nicht installiert“; kein Massenwiderruf. Zugänge, deren Quelle nicht mehr liefert, erscheinen je nach Einstellung in der Prüfmarkierung H-29a ([admin.md](admin.md) §3).
- **Wiederherstellung:** Ursache beheben → *Verbindung testen* → *Mit der Quelle abgleichen* (einzelne Bestellreferenz oder alle bekannten) → fehlgeschlagene Ereignisse *erneut zustellen*.
- *Stand 09.12.2026:* Shop-spezifische Fehlerbilder (HPOS, Block-Checkout, Teilerstattung) dokumentiert captain-pro mit dem Connector; sie lassen sich ohne das echte Partner-Plugin hier nicht nachweisen.

### 5.2 Voucher Captain (Code-Einlöser, Pro)

- **Erkennung:** Konstante `VCAP_VERSION`, benötigt ab 1.1.0; darunter „Nicht kompatibel“ (`version_too_low`, E-660), offene Zustellungen bleiben `pending`.
- **Fähigkeiten:** `grant_source` und `code_redeemer`. Solange ein kompatibler, freigegebener Einlöser registriert ist, können Lernende Codes im Lernbereich unter `code-einloesen` bzw. über `POST /me/codes/redeem` einlösen; sonst `404 ccap_feature_unavailable`.
- **Fehler bei Lernenden:** `ccap_code_invalid` (422), `ccap_code_expired` (410), `ccap_code_not_yet_valid` (422), `ccap_code_already_used` (409), `ccap_code_in_progress` (409, später erneut), `ccap_code_wrong_target` (422), `ccap_code_not_allowed` (403), `ccap_partner_error` (502), `ccap_rate_limited` (429, `code_redeem`), `ccap_temporarily_unavailable` (503, Zählerspeicher nicht erreichbar). Der Code selbst wird nie gespeichert.
- **Wiederherstellung:** bei `ccap_partner_error` die Correlation-ID im Protokoll von Voucher Captain suchen; nach einem Update *Verbindung testen*; fehlende Zugänge mit *Mit der Quelle abgleichen*.

### 5.3 Mitgliedschafts-Plugins (Quell-Connector, Pro)

- **Erkennung und Fähigkeit:** je Plugin eine Brücke in captain-pro (`grant_source`); im Free-Katalog steht kein Mitgliedschafts-Plugin, Zustände erscheinen erst mit registriertem Connector.
- **Besonderheit:** Die Quelle kann das Ende eines Zugangs selbst führen (`sync_valid_until`): Ändert sich das Ende der Mitgliedschaft, übernimmt Course Captain das Enddatum, außer ein Betreiber hat das Ende per Verlängerung gesperrt. Die Quelle kann Zugänge auch aussetzen (`suspended`) statt sie zu beenden; welcher Mitgliedschaftsstatus wozu führt, legt die jeweilige Brücke fest.
- **Wiederherstellung:** wie 5.1; nach Massenänderungen im Mitgliedschafts-Plugin *Mit der Quelle abgleichen* (Lauf mit Fortsetzen).
- *Stand 09.12.2026:* Plugin-spezifische Fehlerbilder und Zuordnungen dokumentiert captain-pro (MBR-001…MBR-010).

### 5.4 Andere Captain-Plugins und generische Suite-Connectoren

- **Ohne Connector:** Affiliate Captain wird über `WPAC_CONTRACT_VERSION` (Major 1) erkannt, Course Captain sendet ihm nichts („Erkannt“). Pass, Form, Workflow und Review Captain stehen bis zu einem vereinbarten Vertrag auf „Kein Vertrag“.
- **Mit Connector (Ereignisabonnent):** erhält nur abonnierte Ereignisse und nur die freigegebenen Datenklassen. Fehlt eine Freigabe (z. B. Lernfortschritt), werden Ereignisse beim Replay als `skipped/privacy_not_granted` gezählt; die Datenschutzklasse steht in der Spalte *Privacy class*.
- **Übernahme von Mails (`flow_owner`):** Ein Connector kann fünf Mails übernehmen (Zugang erteilt, Zugang abgelaufen, Platz angenommen, Kurs abgeschlossen, Bewertung abgeschlossen). Wirksam erst nach Ihrer Annahme im Bereich „Übernahme von Course-Captain-Abläufen“ (*Vom Connector ausführen lassen*). Ist der Connector nicht erreichbar, angehalten, `failed` oder antwortet nicht innerhalb einer Stunde, sendet Course Captain die Mail selbst (Hinweis `ccap_flow_fallback`). *Wieder durch Course Captain ausführen* nimmt die Annahme zurück.
- **Wiederherstellung:** Fehlerklasse lesen (§3), *Verbindung testen*, fehlgeschlagene Ereignisse erneut zustellen; fehlende Ereignisse nach einem längeren Ausfall mit *Ereignisse erneut senden* ab dem Ausfalldatum nachliefern.

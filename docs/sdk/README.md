# Connector-SDK: Anleitung für Connector-Autoren (Vertrag v1)

**Stand:** 09.12.2026 · **Gilt für:** Course Captain Free, Vertragsversion `COURSE_CAPTAIN_CONTRACT_VERSION` = `0.1.0` (mit dem ersten Release `1.0.0`), Merkmale `connectors.v1`, `connectors.settings.v1`, `connectors.diagnostics.v1`, `connectors.flow_owner.v1`, `connectors.source_groups.v1`.
**Geprüft gegen:** `src/Connector/*`, `src/Access/{GrantSourceAdapter,SourceStatusMapper}.php`, `src/Event/{EventCatalog,Outbox,OutboxDispatcher,PermanentDeliveryError}.php`, `src/Ops/{IntegrationHelp,ConnectorRecovery,ConnectorScreen,OpsScreen,OpsCommand}.php`, `src/Kernel/Plugin.php` (09.12.2026). Der Guard `tests/unit/SdkDocsTest.php` prüft, dass jede hier genannte Klasse, Methode, jeder Hook, jede Option und jeder Fehlercode im Code existiert.

> **Normativ ist [`docs/API.md`](../API.md) §4 „Connector-Vertrag v1“** (dazu §7.4 und [`docs/API-CHANGELOG.md`](../API-CHANGELOG.md)). Diese Anleitung erklärt den Weg dorthin, wiederholt aber keine vollständigen Feldlisten. Bei Widersprüchen gilt `docs/API.md`. Maschinenlesbar: [`docs/api/events.v1.json`](../api/events.v1.json), [`docs/api/event-envelope.v1.schema.json`](../api/event-envelope.v1.schema.json), [`docs/api/hooks.v1.json`](../api/hooks.v1.json), [`docs/api/webhook-signature.v1.json`](../api/webhook-signature.v1.json).

Weitere Teile des Dokumentationspakets:

| Thema | Ort |
|---|---|
| Datenfluss Grants, Ereignisse, Outbox, Connectoren (Mermaid) | [datenfluss.md](datenfluss.md) |
| Beispiel-Connector (lauffähiges Mini-Plugin) | [example-connector/](example-connector/) |
| Betreiberhandbuch Integrationen (Zustände, Fehler, Wiederherstellung je Connector-Typ) | [../user/integrationen.md](../user/integrationen.md) |
| Betriebsrezepte und Leerzustände der Admin-Seiten | [../user/betrieb.md](../user/betrieb.md) |
| CI-Matrix | [../CI-MATRIX.md](../CI-MATRIX.md) |
| Fehlercodes der REST-API | [../user/troubleshooting.md](../user/troubleshooting.md) §2 |
| Kompatibilitätsmatrix und Versionsfenster | [../KOMPATIBILITAET.md](../KOMPATIBILITAET.md) |
| Datenschutz, Deinstallation | [../user/datenschutz.md](../user/datenschutz.md), [../user/installation.md](../user/installation.md) §5–§6 |
| Entwicklerübersicht (REST, Hooks, WP-CLI, Konstanten) | [../user/entwickler.md](../user/entwickler.md) |

## 1. Was der Kern liefert und was nicht

- Der Free-Kern liefert den **Vertrag** (Interfaces im Namensraum `CourseCaptain\Connector`), die Registry, die Outbox-Zustellung, Befehle mit Idempotenz, Abfragen, Diagnose, Recovery und die Admin-Seiten. Er liefert **keinen** Connector (E-430). Die Connectoren für WooCommerce, Voucher Captain und Mitgliedschafts-Plugins liegen in captain-pro (`addons/course-captain-pro`).
- Ohne registrierten Connector ändert sich am Verhalten des Kerns nichts.
- Ein Connector liest und schreibt **nie** Course-Captain-Tabellen oder -Optionen direkt. Er nutzt nur die hier beschriebenen Wege: Ereignisse empfangen, Befehle senden, Abfragen stellen.
- Öffentliche Ereignis-Hooks (`course_captain_event_v1`), Pull-API und Webhook-Transport sind nicht Teil des Free-Kerns (Pro, E-38, E-580). `course_captain_supports( 'events.v1' )` bleibt `false`.

## 2. Schnellstart mit dem Beispiel-Connector

Der Ordner [`example-connector/`](example-connector/) ist ein vollständiges, kleines WordPress-Plugin („Acme Course Connector“, ID `acme-example`). Er empfängt `grant.*`-Ereignisse, entfernt Doppelzustellungen und hält nur Metadaten (Ereignis-ID, Typ, Schema-Version, Zeit, Correlation-ID) in der eigenen Option `acme_course_connector_state`. Er zeigt außerdem eine Einstellung, ein Geheimnis aus einer Konstante und zwei Partnerprüfungen.

| Datei | Inhalt |
|---|---|
| `acme-course-connector.php` | Plugin-Kopf (`Requires Plugins: course-captain`), hängt `Bootstrap::register()` an `course_captain_register_connectors_v1` |
| `src/Bootstrap.php` | lädt die Connector-Klasse erst im Callback, registriert sie und hält den `ConnectorClient` |
| `src/AcmeConnector.php` | `EventSubscriber`, `ConfigurableConnector`, `DiagnosticConnector` |
| `uninstall.php` | löscht die eigene Option (der Kern löscht nur seine eigenen Daten) |
| `phpcs.xml.dist` | WordPress Coding Standards mit eigenem Präfix und eigener Textdomain |

Ausprobieren auf einer Testseite:

1. Den Ordner `docs/sdk/example-connector/` nach `wp-content/plugins/acme-course-connector/` kopieren und das Plugin aktivieren.
2. **Course Captain › System status › Integrations** öffnen (deutsch: *Systemstatus › Integrationen*). Der Connector steht im Bereich *Connectors* als „Nicht freigegeben“ (`active_compatible/not_enabled`).
3. Freigeben (Schaltfläche *Enable connector* in der Zeile oder `wp course-captain integrations enable acme-example`). Danach `connected/ok`.
4. Unter **Learners** einen Kurs wählen und einer Person einen manuellen Zugang geben. Sobald der Wartungslauf die Outbox zustellt, zeigt die *Partnerdiagnose* des Connectors „Events in the log: 1“ oder mehr.

Das Beispiel wird **nicht** mit Course Captain ausgeliefert: `docs/` ist in `.gitattributes` `export-ignore` und steht in der Negativliste von `tools/release/check-zip.php`; der Free-Guard (`tests/guards/free-guard.php`) prüft nur `src`, `assets`, `blocks`, `templates` und `build`. Damit das Beispiel nicht veraltet, lädt `tests/integration/SdkExampleConnectorTest.php` (SDK-001…SDK-003) die Plugin-Datei, registriert den Connector über die echte Registry und stellt ihm Ereignisse über die echte Outbox zu. PHPStan (Stufe 8) prüft den Ordner mit (`phpstan.neon.dist`).

## 3. Laden und Registrieren

Reihenfolge in jedem Request:

1. `plugins_loaded` (Priorität 20): Course Captain startet (`CourseCaptain\Kernel\Plugin::boot_instance()`).
2. Action `course_captain_loaded_v1` (Argument `CourseCaptain\Contract\Api`): Erweiterungen prüfen hier Version und Merkmale (`Api::supports()`, global `course_captain_supports()`).
3. Direkt danach einmal Action `course_captain_register_connectors_v1` (Argument `ConnectorRegistry`). Hier ruft der Connector `$registry->register( $connector )` auf.

Bei fehlenden Systemvoraussetzungen und im Haltemodus nach erzwungener Netzwerkaktivierung feuern beide Actions nicht. Ein Connector-Plugin muss deshalb ohne Course Captain still bleiben: Klassen, die Course-Captain-Interfaces implementieren, erst **im Callback** laden (wie `Bootstrap::register()` im Beispiel).

`ConnectorRegistry::register()` liefert einen an die ID gebundenen `ConnectorClient` oder `WP_Error` mit Code `ccap_validation_failed` und `reason` `invalid_id`, `duplicate_id` oder `invalid_capabilities`. Eine abgelehnte Registrierung wirft nie; sie steht im Systemstatus (Bereich *Connectors*) und im Diagnosepaket (`ConnectorRegistry::rejected()`).

## 4. Das Interface `Connector`

| Methode | Rückgabe | Regeln |
|---|---|---|
| `id()` | `string` | stabil, `^[a-z0-9][a-z0-9-]{0,47}$` (`ConnectorRegistry::ID_PATTERN`), z. B. `woocommerce` |
| `label()` | `string` | bereits übersetzt |
| `version()` | `string` | SemVer des Connectors |
| `contract_range()` | `string` | unterstützte Vertragsversionen in `ContractRange`-Syntax: `>=0.1 <2.0`, `^1.0`, `~1.2` |
| `detect_partner()` | `PartnerDetection` | `missing()`, `installed()`, `active( $version, $required = '' )`, `standalone()`; nur über dokumentierte Versions-APIs des Partners (Konstante, Funktion), nur lesend, ohne Partner-Hooks |
| `capabilities()` | `list<string>` | Teilmenge von `ConnectorRegistry::CAPABILITIES`, siehe §5 |
| `health_check()` | `array` | `{ok: bool, error_class?: string}` ohne Personendaten; läuft beim Verbindungstest |

Jeder Aufruf in den Connector läuft über `ConnectorRegistry::guard()`: eine Ausnahme erreicht nie einen Kernablauf, sie wird als Fehler des Connectors protokolliert.

## 5. Fähigkeiten und optionale Interfaces

| Fähigkeit | Interface | Bedingung | Wofür |
|---|---|---|---|
| `event_subscriber` | `EventSubscriber` (optional `ContextAwareSubscriber`) | – | Ereignisse aus der Outbox empfangen (§7) |
| `grant_source` | `GrantSourceConnector` mit `grant_source_adapter(): CourseCaptain\Access\GrantSourceAdapter` und `source_status_mapper(): CourseCaptain\Access\SourceStatusMapper` | – | Zugänge aus einer Quelle (Bestellung, Gutschein, Mitgliedschaft) per Befehl anlegen und per Abgleich heilen (§8) |
| `code_redeemer` | `CodeRedeemer` | zusätzlich `grant_source` | Zugangscodes über `POST /me/codes/redeem` einlösen (API.md §4 „Code-Einlösung“) |
| `flow_owner` | `FlowOwnerConnector` | zusätzlich `event_subscriber` | eine Kern-Mail übernehmen (§10) |
| – | `ConfigurableConnector` | ohne Fähigkeitsschlüssel | Einstellungsfelder auf der Connector-Seite (§11) |
| – | `DiagnosticConnector` | ohne Fähigkeitsschlüssel | Partnerprüfungen auf der Connector-Seite (§11) |

Passt eine Fähigkeit nicht zum Interface, lehnt die Registry mit `invalid_capabilities` ab.

## 6. Handshake, Zustände und Betreiberfreigabe

Bei jedem Statusaufruf und stündlich (`ccap_hourly`) prüft der Kern den Connector:

```
Partner fehlt                → not_installed
Partner inaktiv              → inactive
Vertragsbereich passt nicht  → active_incompatible/connector_contract_mismatch (nie wieder aufgerufen)
Partnerversion außerhalb     → active_incompatible/version_too_low | version_too_high
Ausnahme in der Erkennung    → failed/health_check_failed
kompatibel                   → active_compatible/not_enabled
nach der Freigabe            → connected/ok, degraded/…, failed/…
```

Jeder Wechsel feuert `course_captain_connector_status_changed( $connector_id, $from, $to, $error_class )` und schreibt Audit `integration_status_changed`. Die vollständige Liste der Zustandsgründe und Gesundheitsschwellen steht in API.md §4 („Handshake und Zustände“, „Monitoring und Support-Recovery“), die Bedeutung für Betreiber in [../user/integrationen.md](../user/integrationen.md) §2.

**Freigabe:** Ein kompatibler Connector tauscht erst Daten aus, wenn eine Person mit `ccap_manage_integrations` ihn freigibt (`ConnectorRegistry::enable( Actor, $id, $privacy_tags )`, Admin oder `wp course-captain integrations enable <id> [--privacy-tags=a,b]`). Mit der Freigabe erhält er die Datenklassen `personal_ref` und `access_state` (`ConnectorRegistry::BASE_PRIVACY_TAGS`); `learning_progress`, `assessment_result` und `certificate` (`ConnectorRegistry::GRANTABLE_TAGS`) nur, wenn der Betreiber sie zusätzlich freigibt (E-120). Abschalten (`ConnectorRegistry::disable()`) nimmt nichts zurück: vorhandene Zugänge bleiben, offene Zustellungen enden als `skipped/disabled`.

## 7. Ereignisse empfangen

```php
public function subscribed_events(): array {
	return array( 'grant.*' => '1' ); // Typ oder Präfix mit * => angenommener Schema-Major
}

public function handle( array $envelope ): void {
	// 1. Doppelzustellung? event_id schon verarbeitet → return.
	// 2. Ältere object_version als zuletzt gesehen → return.
	// 3. Partner aufrufen. Unbekannte Felder ignorieren.
}
```

- **Ereigniskatalog:** nur öffentliche Typen aus `CourseCaptain\Event\EventCatalog` erreichen Connectoren (`EventCatalog::is_public()`; `assignment.*` bleibt intern). Typen, Schema-Versionen, Pflichtfelder und Datenklassen: [`docs/api/events.v1.json`](../api/events.v1.json) (Katalog 1.1). Heute: `access.changed`, `certificate.*`, `course.completed`, `exam.*`, `grant.*`, `group.*`, `seat.*`.
- **Envelope v1:** `event_id`, `event_type`, `schema_version`, `contract_version`, `source_plugin`, `occurred_at`, `object_type`, `object_id`, `object_version`, `course_uid`, `user_ref` (`user:<id>`), `actor_type`, `correlation_id`, `causation_id`, `privacy_tags`, `payload` u. a. (JSON Schema: [`event-envelope.v1.schema.json`](../api/event-envelope.v1.schema.json); Prüfung im Test: `EventCatalog::validate()`).
- **Zustellung:** at-least-once, je Objekt in `object_version`-Reihenfolge, Lease 60 s, Backoff 1 min, 5 min, 15 min, 1 h, 6 h, dann täglich; nach 8 Versuchen (`OutboxDispatcher::MAX_ATTEMPTS`) Dead-Letter `dead`. Offene Zustellungen werden höchstens 30 Tage gehalten (`OutboxDispatcher::OPEN_DAYS`, Einstellung `privacy.retention.outbox_event_days`), danach Dead-Letter mit Fehlerklasse `retention`.
- **Rückgabe:** normal zurückkehren = zugestellt. `CourseCaptain\Event\PermanentDeliveryError` werfen = sofort `failed` (Fehlerklasse `validation`), kein weiterer Versuch. Jede andere Ausnahme = Wiederholung mit Backoff (Fehlerklasse `partner_error`).
- **Pflicht für den Connector:** auf `event_id` deduplizieren, ältere `object_version` verwerfen, unbekannte Felder ignorieren (Minor-Versionen sind additiv). Ein Abo mit anderem Schema-Major erhält nichts (`ConnectorRegistry::delivery_decision()` = `not_subscribed`).
- **Zustellkontext:** wer die Zustell-ID braucht (stabil über Retry und Replay), implementiert `ContextAwareSubscriber::handle_delivery( $envelope, DeliveryContext $context )`; `DeliveryContext` hat `delivery_id`, `event_id`, `subscriber_id`, `attempt`, `manual_retries` und `is_redelivery()`.
- **Angehalten:** Ist der Connector vom Betreiber pausiert, `failed`, nicht geladen, sein Partner inaktiv oder nach einem Update `active_incompatible`, bleiben Zustellungen `pending` bis zur Rückkehr (höchstens bis zur Aufbewahrungsgrenze); die Freigabe bleibt (R3-11, E-620).
- **Webhooks:** Die Signatur `X-CC-Signature` ist als Vertrag mit Testvektoren beschrieben ([`webhook-signature.v1.json`](../api/webhook-signature.v1.json)); der Transport selbst ist Pro.

## 8. Befehle senden und Idempotenz (`grant_source`)

Ein Quell-Connector meldet Änderungen seiner Quelle als Befehl über den bei der Registrierung erhaltenen Client:

```php
$result = $client->command(
	array(
		'command'         => 'grant.create',           // grant.create|revoke|suspend|resume, source.sync
		'schema_version'  => '1.0',                    // jedes 1.x wird angenommen
		'idempotency_key' => 'order-4711-line-1-paid', // ^[A-Za-z0-9][A-Za-z0-9._:\-]{7,63}$, eindeutig je Connector
		'object_version'  => 3,                        // Quellrevision, steigt monoton
		'payload'         => array(
			'source_type'      => 'acme_order',        // nur der eigene des Adapters
			'source_reference' => 'order:4711',
			'source_line'      => '1',
			'user_id'          => 42,
			'course_uid'       => '…',
		),
	)
);
```

- `ConnectorClient::command()` wirft nie; Ergebnis `{success, code, replayed, …}` mit `code` `created|duplicate|updated|unchanged|stale` oder `WP_Error`.
- **Gleicher Schlüssel, gleicher Inhalt** → gespeichertes Ergebnis mit `code: duplicate`, `replayed: true`, ohne Wirkung. **Gleicher Schlüssel, anderer Inhalt** → `ccap_idempotency_conflict` (409). Läuft derselbe Befehl noch → `ccap_request_in_progress` (wiederholbar).
- **Reihenfolge:** Ein Befehl mit kleinerer `object_version` als der zuletzt verarbeitete derselben Quelle (`source_type:source_reference`) wird mit `code: stale` ohne Wirkung quittiert. Der Connector kann Befehle also gefahrlos wiederholen.
- Fehler tragen `data.error_class`, `data.retryable` und `data.correlation_id`. Ohne Freigabe `ccap_feature_unavailable`; fremder Quelltyp `ccap_source_not_allowed`; anderer Schema-Major `ccap_incompatible_contract`.
- **Abgleich (Pull):** Für `source.sync` und für die Reparatur „Abgleich mit der Quelle“ (`ConnectorRecovery::reconcile()`) liest der Kern über `GrantSourceAdapter::snapshot( $reference )` den Stand der Quelle und bildet ihn mit `SourceStatusMapper::desired_grants()` auf Soll-Zugänge ab. Ein unbekannter Quellstatus muss `no_change` ergeben (nichts ändern). Rücknahme nur bestimmter Widerrufe (`reactivate_after`), Quell-Gruppen (`groups`) und `sync_valid_until`: API.md §4 „Soll-Grants“.
- Alle Ereignisse eines Befehls tragen seine `correlation_id` und den Akteur `connector:<id>`; damit lässt sich ein Vorgang im Protokoll und im Supportexport verfolgen.

## 9. Abfragen

`ConnectorClient::query( $query, $args )` (Schema 1.0, nur eigene Daten):

| Abfrage | Argument | Ergebnis |
|---|---|---|
| `contract` | – | Vertrag, erlaubte Befehle, eigener Zustand |
| `grants` | `source_reference` | Zugänge der eigenen Quelle (`grant_uid`, `status`, `course_id`, `valid_until`, `user_ref` …) und quellgebundene Platzgruppen `groups[]` (Merkmal `connectors.source_groups.v1`) |
| `command` | `idempotency_key` | Zustand eines eigenen Befehls |

## 10. Abläufe übernehmen (`flow_owner`)

Ein `FlowOwnerConnector` erklärt mit `owned_flows()` Abläufe aus der geschlossenen Liste `FlowOwnership::FLOWS` (heute fünf Mails: `mail.access_granted`, `mail.access_expired`, `mail.seat_claimed`, `mail.course_completed`, `mail.grading_completed`, jeweils Major `1`). Alles in `FlowOwnership::NATIVE_ONLY` bleibt immer beim Kern. Wirksam wird eine Übernahme erst, wenn der Betreiber sie für genau diesen Connector annimmt (`FlowOwnership::accept()`, Admin-Bereich *Takeover of Course Captain flows* / „Übernahme von Course-Captain-Abläufen“, CLI `wp course-captain integrations flows <id> --accept=<flow>`).

Je Vorgang beansprucht der Connector das auslösende Ereignis mit `ConnectorClient::claim_flow( $flow, $event_id, 'take' )`. Erst dann schweigt der Kern. Beansprucht er nicht innerhalb von 3 600 s (`FlowOwnership::GRACE`), lehnt ab oder fällt aus, sendet der Kern selbst (Fallback). Ergebnisse und Fehler: API.md §4 „Übernahme nativer Abläufe und Fallback“.

## 11. Einstellungen und Partnerdiagnose

- `ConfigurableConnector::settings_fields()`: Schlüssel `^[a-z][a-z0-9_]{0,39}$` → `type` (`bool|int|enum|set|string|text|email|url|host_list`, `ConnectorSettings::TYPES`), `default`, `label`, optional `description`, `min`, `max`, `values`, `labels`, `secret`; höchstens 30 Felder. Ungültige Definitionen verwirft der Kern und nennt sie auf der Seite (`ConnectorSettings::inspect()`).
- Der Kern zeigt die Felder nur, solange der Connector registriert ist, prüft und speichert sie in der Option `course_captain_connector_settings` und feuert `course_captain_connector_settings_changed( $connector_id, $changed )`. Der Connector liest sie mit `ConnectorSettings::values( $id )`.
- **Geheimnisse** (`secret: true`, nur Typ `string`) speichert der Kern nie; er liest sie aus der Konstante `COURSE_CAPTAIN_<ID>_<SCHLÜSSEL>` (`ConnectorSettings::constant_name()`, E-87), im Beispiel `COURSE_CAPTAIN_ACME_EXAMPLE_API_KEY`.
- `DiagnosticConnector::diagnostics()`: höchstens 20 Prüfungen `{id, status: good|recommended|critical, label, detail?}` ohne Personendaten; Anzeige als *Partner diagnosis* / „Partnerdiagnose“. Wirft der Connector, zeigt der Kern eine kritische Zeile `diagnostics_failed`.

## 12. Fehlerkatalog

Zwei Ebenen, beide stabil:

1. **Fehlerklassen des Connector-Vertrags** (Spalte *Fehlerklasse* im Admin, `data.error_class` in Befehlsfehlern, `health_check()['error_class']`): `incompatible_contract`, `not_configured`, `auth_failed`, `timeout`, `network`, `rate_limited`, `partner_error`, `validation`, `hold_mode`, `internal`, `retention`, `conflict`, `not_allowed`; Unbekanntes wird `internal`. Bezeichnung, Erklärung, nächster Schritt und Retry-Hinweis kommen aus `CourseCaptain\Ops\IntegrationHelp` (intern). Tabelle für Betreiber: [../user/integrationen.md](../user/integrationen.md) §3. Ein Connector meldet in `health_check()` die passende Klasse, z. B. `auth_failed` bei abgelehntem Schlüssel, `not_configured` bei fehlender Einstellung.
2. **REST- und Befehlscodes** `ccap_*` (Format R0-19 §3.1, API.md §3): allgemeine Codes in [../user/troubleshooting.md](../user/troubleshooting.md) §2; connector-spezifisch `ccap_validation_failed` (Registrierung), `ccap_feature_unavailable`, `ccap_incompatible_contract`, `ccap_source_not_allowed`, `ccap_idempotency_conflict`, `ccap_request_in_progress`, `ccap_integration_state_invalid` (409, Recovery/Übernahme im falschen Zustand), `ccap_conflict`, `ccap_partner_error` (502) und die Codes der Code-Einlösung `ccap_code_invalid`, `ccap_code_expired`, `ccap_code_not_yet_valid`, `ccap_code_already_used`, `ccap_code_in_progress`, `ccap_code_wrong_target`, `ccap_code_not_allowed`.

## 13. Versionierung und Kompatibilität

- **Vertragsversion des Kerns:** `COURSE_CAPTAIN_CONTRACT_VERSION` (heute `0.1.0`, mit dem ersten Release `1.0.0`). `contract_range()` sollte beide abdecken, z. B. `>=0.1 <2.0`. `ContractRange::satisfies()` und `ContractRange::valid()` helfen im eigenen Test.
- **Merkmale statt Versionsvergleich:** optionale Teile mit `course_captain_supports( 'connectors.settings.v1' )` usw. prüfen; unbekannte Merkmale ergeben `false`.
- **Evolution:** PATCH ohne Wirkung, MINOR nur additiv (neue Felder, Typen, Befehle), MAJOR bricht alte Bereiche. Abkündigung frühestens nach zwei MINOR plus sechs Monaten (E-570); ein neuer Major läuft bis Fristende parallel. `EventCatalog::evolution()` meldet Bruch- und Additivbefunde zwischen zwei Katalogständen. Regeln und Tests: [../KOMPATIBILITAET.md](../KOMPATIBILITAET.md) §2, Änderungen: [`docs/API-CHANGELOG.md`](../API-CHANGELOG.md).
- **Partnerversion:** `PartnerDetection::active( $version, '>=1.1.0 <2.0' )` – außerhalb des Bereichs wird der Connector `active_incompatible/version_too_low` bzw. `version_too_high`, offene Zustellungen bleiben `pending` (E-660).
- **Eigene Version:** `version()` erscheint im Systemstatus, im Providerstatus (`GET /integrations/{connector}`) und im Supportexport; bei jedem Release erhöhen.

## 14. Testen

Muster aus den Kerntests (`tests/integration/ConnectorContractTest.php`, `SdkExampleConnectorTest.php`):

```php
ConnectorRegistry::reset();
add_action( 'course_captain_register_connectors_v1', array( Bootstrap::class, 'register' ) );
ConnectorRegistry::instance()->boot();                                  // feuert die Action einmal
ConnectorRegistry::instance()->enable( Actor::cli(), 'acme-example' );  // Betreiberfreigabe
// … Zugang anlegen, z. B. GrantService::current()->grant_manual( … )
OutboxDispatcher::current()->dispatch();                                // Outbox zustellen
```

Im Betrieb: `wp course-captain integrations status`, `integrations providers [--all]`, `integrations test <id>`, `integrations health <id>`, `integrations failures <id>`, `integrations replay <id> --since=<datum> --reason=<text> --yes` (Einzelheiten in [../user/integrationen.md](../user/integrationen.md) §4).

## 15. Checkliste für Connector-Autoren

- [ ] ID stabil und eindeutig, Vertragsbereich deckt `0.1` und `1.x` ab.
- [ ] Ohne Course Captain lädt das Plugin keine Klasse mit Course-Captain-Interfaces.
- [ ] Partnererkennung nur über dokumentierte Versions-APIs, nur lesend.
- [ ] `handle()` dedupliziert auf `event_id`, verwirft ältere `object_version`, ignoriert unbekannte Felder; `PermanentDeliveryError` nur für Fehler, die eine Wiederholung nicht behebt.
- [ ] Befehle mit stabilem `idempotency_key` und monotoner `object_version`; Wiederholung nach Fehler mit **demselben** Schlüssel.
- [ ] Keine Personendaten in `health_check()`, `diagnostics()`, Fehlermeldungen und Protokollen.
- [ ] Geheimnisse nur als `secret`-Feld aus der Konstante.
- [ ] Zusätzliche Datenklassen (Lernfortschritt, Ergebnisse, Zertifikate) nur abonnieren, wenn nötig; der Betreiber muss sie freigeben.
- [ ] Eigene Daten bei der Deinstallation löschen; Abschalten nimmt im Kern nichts zurück.
- [ ] Integrationstest wie `SdkExampleConnectorTest` gegen die unterstützten Course-Captain-Versionen.

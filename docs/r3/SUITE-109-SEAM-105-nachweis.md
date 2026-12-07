# SUITE-109 / SEAM-105 · Admin-Integrationsübersicht und Admin-Diagnose – Nachweis (Kern-Teil, Teilstand)

**Stand:** 07.12.2026 · **Branch:** `local/diag` (auf `main` c3012be)
**TODO:** SUITE-109 „Admin-Diagnose: Integrationsübersicht mit Zustand, Version, Vertrag, Test, Fehlerprotokoll, sicherem Retry und Supportexport“; SEAM-105 „Admin-Integrationsübersicht mit Partnerstatus, Kompatibilität, Diagnose, Wiederholung, Supportexport und hilfreichen Fehlermeldungen“.
**Quellkonzept:** R0-34 (§2 Datenvertrag, §3.3 Zustände und Texte, §4 Support-Aktionen IA-01…IA-09, ID-1…ID-7, §4.3 Audit, §5 Diagnose-Export je Integration), R0-13 §2.2 (Diagnosepaket), R0-07 (RBAC/IDOR), E-202 (kein Suite-Menü über Plugin-Grenzen), FLOW-006 (Suite-Dashboard zurückgestellt), E-688 (Maskierung). **Neue Festlegungen:** E-740…E-744 (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „SUITE-109/SEAM-105“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Die vorhandene Integrationsübersicht (R1-38, R3-01, R3-10, R3-12, R3-16, R3-17, R3-19) deckt Zustand, Version, Vertrag, Test, Fehlerprotokoll, sicheren Retry und Diagnose bereits ab; dieser Stand schließt die rein technischen Lücken – Fehlerklassen in Klartext mit nächstem Schritt und Retry-Hinweis (Admin und CLI, du/Sie), Supportexport **je Integration** nach R0-34 §5 ohne Personenbezug (Admin und CLI, auditiert, ≤ 1 MB) und das fehlende Audit des Verbindungstests – und dokumentiert, was auf die Inhaberin wartet.

## 2. Lückenanalyse

### 2.1 SUITE-109

| Teil | Vorhanden (Datei / Test) | Lücke → Stand |
|---|---|---|
| **Zustand** | `IntegrationStatus::all()`/`texts()` (8 Zustände, R0-34 §3.3), `ProviderStatus` 1.0 (REST `GET /integrations[/{id}]`, CLI `integrations providers`, Admin „Suite-Providerstatus“), Connector-Detailseite `ConnectorScreen::detail()` mit Gesundheit/Schwellen; Tests `ProviderStatusTest` PST-001/004/005, `OpsDashboardTest`, `ConnectorRecoveryTest` MON-001/002/009 | keine |
| **Version** | Partnerversion über dokumentierte Konstanten (`IntegrationStatus::probe()`), Connector-Version, Partner-Mindestversion im Handshake (R3-19, E-660, `version_too_low/high`); Tests `ConnectorCompatibilityTest`, PST-001 | keine |
| **Vertrag** | `contract {course, connector_range, partner, partner_version, required, compatible}` (R3-16), `ContractRange`, Ereigniskatalog (R3-12); Tests `ConnectorContractTest`, `ConnectorCompatibilityTest`, PST-001 | keine |
| **Test** | `ConnectorRegistry::test()` (IA-02) im Admin und `wp course-captain integrations test`, Rate-Limit 10/h (E-586, PST-007), erfolgreicher Test hebt `failed` auf (MON-001) | **Audit `integration_tested` fehlte** (R0-34 §4.3) → geschlossen (E-743, DIA-006) |
| **Fehlerprotokoll** | Liste fehlgeschlagener Ereignisse (nur Metadaten, `ConnectorRecovery::failures()`, MON-003), `last_error` mit Fehler-ID und Correlation-ID, Audit-Ansicht Bereich „ops“ (`AuditView`), Status-Audit mit Dämpfung (PST-006) | Zustands-/Aktionsverlauf je Integration für den Support → im Supportexport (E-742, DIA-004) |
| **sicherer Retry** | IA-04 `ConnectorRecovery::retry()`: Cap #20, Nonce je Aktion und Connector, `request_key` (ID-1), CAS-UPDATE nur aus `failed`/`dead` (ID-3; parallele Läufe wirken nicht doppelt), höchstens 5 manuelle Wiederholungen/1 000 Zeilen, nicht ohne Austausch (ID-7), Audit `delivery_retried`; Replay/Reconcile mit Named Lock (`ccap_resource_busy`); Tests MON-004/008/011, R3-12-Replay-Tests | keine; Regression DIA-008. Klassenbezogene Sperre (z. B. `validation`) = Änderung von IA-04 → **wartet auf Inhaber** (E-741); die Oberfläche sagt jetzt, wann ein Retry hilft |
| **Supportexport** | Gesamt-Diagnosepaket (R1-38, `Diagnostics::export()`, Abschnitt `connectors`, CLI `diagnostics`) | **Export je Integration (R0-34 §5) fehlte** → geschlossen (E-742, DIA-004/005/007) |

### 2.2 SEAM-105

| Teil | Vorhanden | Lücke → Stand |
|---|---|---|
| **Partnerstatus** | wie „Zustand“; `partner_reported` bleibt `null` (kein Partner-Status-API, R0-34 §2.6) | Partnerstatus aus Partner-APIs → **wartet auf Inhaber/Partner** (Datenaustausch mit Dritten) |
| **Kompatibilität** | Vertrags- und Versionsprüfung (s. o.), `Compatibility` (Konflikte mit anderen Plugins, Site Health, R1-30) | Kompatibilitätsmatrix in CI ist SEAM-108 (eigene Aufgabe) |
| **Diagnose** | Detailseite (Schwellen, Metriken, Pause), Site-Health-Test `course_captain_connectors`, Monitor, Alarmierung (R3-10), Gesamtpaket | Klartext-Diagnose je Fehlerklasse → geschlossen (E-740) |
| **Wiederholung** | wie „sicherer Retry“ | keine |
| **Supportexport** | wie oben | geschlossen (E-742) |
| **hilfreiche Fehlermeldungen** | Zustandstexte (`IntegrationStatus::texts()`), Aktionsmeldungen (`OpsScreen::notice()`) | **Fehlerklassen erschienen nur als Code, ohne nächsten Schritt** (R0-34 §3.3 „Allgemein“) → geschlossen: `IntegrationHelp` (E-740), Admin-Übersicht, Detailseite, CLI; de_DE „du“, de_DE_formal „Sie“ (DIA-001/002/003/007) |

### 2.3 Querschnitt

| Anforderung | Nachweis |
|---|---|
| Rechte/IDOR (R0-07) | Export: #22 nötig, Lernende/Connector/anonym `ccap_forbidden`, unbekannte oder ungültige ID `ccap_not_found`, Nonce je Integration (eine Nonce öffnet keine andere), kein `admin_post_nopriv`, Abweisungen ohne Export-Audit (DIA-005); Test nur #20 (DIA-006); Retry nur #20 (DIA-008); Bestand PST-002, MON-008 |
| Datenschutz | Export ohne Namen, E-Mail-Adressen, User-IDs, Payloads, Fehlertexte, Begründungen, Domain im Klartext (Kanarienwerte in DIA-004/007), Referenzen gescrubbt und E-688-maskiert, Audit-Verlauf nur Allowlist |
| Barrierefreiheit | Detailseite: jede Tabelle mit `caption`, jede Kopfzelle mit `scope`, Export-Knopf mit `aria-describedby` auf vorhandene Wirkungsbeschreibung, Überschriften `h3` je Abschnitt (DIA-003); Formmuster wie R3-10 |
| Multisite | je Site (Tabellen, Audit, Nonce der Site); nichts Netzwerkweites; die Tests laufen unverändert in der Multisite-Suite |
| Öffentliche Schnittstellen | nur additiv: CLI `diagnostics --integration=<id>`, Zusatzzeilen in `integrations health` (Text), admin-post `ccap_ops_integration_export`, Audit-Aktion `integration_tested` (`docs/API.md`, `docs/API-CHANGELOG.md`); REST, Hooks, Schema (1.2.0) und `src/Connector/*`-Verträge unverändert. Kein neues `FOR UPDATE` |

## 3. Dateien

| Datei | Änderung |
|---|---|
| `src/Ops/IntegrationHelp.php` | **neu:** Klartext je Fehlerklasse (`error()`: `label`, `text`, `next_step`, `retry`) und nächster Schritt je Zustand (`next_step()`) |
| `src/Ops/Diagnostics.php` | `integration()`, `export_integration()` (R0-34 §5), Audit-Verlauf mit Allowlist, Referenz-Redaktion |
| `src/Ops/OpsScreen.php` | admin-post `ccap_ops_integration_export` (`handle_integration_export()`, testbarer Kern `integration_export()`), `integration_export_form()`; Suite-Providerstatus mit übersetzter Fehlerklasse und nächstem Schritt |
| `src/Ops/ConnectorScreen.php` | „Nächster Schritt“, Abschnitt „Letzter Fehler“ (Klartext, Code, Retry-Hinweis, Fehler-/Correlation-ID), übersetzte Fehlerklasse in der Ereignisliste, Abschnitt „Supportexport“ |
| `src/Ops/OpsCommand.php` | `diagnostics --integration=<id>`; `integrations health` mit `Last error:`/`What to do:`/`Next step:` |
| `src/Connector/ConnectorRegistry.php` | `test()` schreibt `integration_tested` (privat `tested()`; Signatur unverändert) |
| `src/Ops/AuditView.php` | Bezeichnung für `integration_tested` |
| `tests/integration/IntegrationDiagnosticsTest.php` | **neu:** DIA-001…DIA-008 |
| `languages/*` | POT neu erzeugt, 57 neue Einträge in de_DE (du) und de_DE_formal (Sie), `.mo` neu gebaut |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/r0/ENTSCHEIDUNGEN.md` | Schnittstellen und E-740…E-744 |

## 4. Testkatalog

| ID | Inhalt |
|---|---|
| DIA-001 | jede der 13 Fehlerklassen mit Bezeichnung, Text, nächstem Schritt, Retry-Regel; Unbekanntes = `internal`; nächster Schritt je gestörtem Zustand, keiner bei `connected/ok` |
| DIA-002 | alle Texte in de_DE und de_DE_formal übersetzt, Anrede „du“ bzw. „Sie“ |
| DIA-003 | Detailseite und Übersicht: Bezeichnung + Code + nächster Schritt; Export-Formular für #22, keine Aktionen für #22; Caption/Scope/aria-describedby; keine Kanarienwerte |
| DIA-004 | Supportexport: Abschnitte, ein Eintrag, höchstens 50 Fehlerereignisse (Fixture > 50), Felder nur Metadaten, Verlauf ohne Begründung, A-Feld `skipped` nur mit #20, Referenz `grant.create:<email> user:<id>`, Audit am Objekt `integration`, Partner ohne Connector exportierbar |
| DIA-005 | Rechte und IDOR des Exports (PHP und admin-post), keine Audit-Einträge bei Abweisung, nur angemeldet |
| DIA-006 | Audit `integration_tested` (Person und CLI, Erfolg und `auth_failed`), kein Audit bei Rate-Limit, #22 darf nicht testen |
| DIA-007 | CLI `diagnostics --integration`, unbekannte ID Exit 1, Hilfezeilen in `integrations health`, JSON-Format unverändert |
| DIA-008 | Retry: #22 abgewiesen, gleicher `request_key` = gleiches Ergebnis ohne zweite Wirkung und ein Audit, nach Abschalten `ccap_integration_state_invalid` |

## 5. Wartet auf Inhaber (nicht gebaut)

1. **Gemeinsames Suite-Dashboard** über Plugin-Grenzen (FLOW-006, E-202) – Produktentscheidung.
2. **Partnerstatus aus Partner-APIs** (`partner_reported`, R0-34 §2.6) – braucht dokumentierte Status-APIs der Partner und eine Datenaustauschfreigabe.
3. **Retry je Fehlerklasse sperren** (z. B. `validation`, `retention`) – Änderung des beschlossenen IA-04 (E-741).
4. **Automatische Übermittlung des Supportexports** an einen Support-Dienst – Weitergabe an Dritte; heute nur Download durch den Betreiber.
5. **Pro-Teil** (echte Connectoren in captain-pro, R3-06/E-686) und **Kompatibilitätsmatrix in CI** (SEAM-108).

**Technisch offen, ohne Inhaberentscheidung:** ein Browserlauf (axe, `tools/qa/e2e/a11y-checks.js`) für die Connector-Detailseite; heute nur HTML-Prüfungen in DIA-003.

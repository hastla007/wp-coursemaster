# P2 · Neutrale Kern-Nähte für Pro und Zertifikatsnummern – Nachweis

**Stand:** 07.12.2026 · **Branch:** `local/p2-seams` (auf `main` 989d116)
**TODO:** SET-CC-08 (Nummernschema, Z. 938 – abgehakt); Vermerke ohne Haken bei „Gradebook/Notenbuch“ (Z. 663) und „Visuellen Zertifikatsdesigner prüfen“ (Z. 667), beides Pro-Funktionen.
**Quellen:** E-384 (Inhaberin 25.11.2026, Q2: Nummernschema „frei einstellbar mit Platzhaltern `{YEAR}` `{SEQ}`“), R0-19 (Vertrag, Hooks, §4.2 Admin), R0-08 (Notenbuch „nicht doppelt zur Lernhistorie speichern“), R0-07 (RBAC/IDOR), R0-17 (Datenschutz), R3-07-Folge aus captain-pro (`grant.*` mit `course_uid`/`reason`, Abfrage „Grant per UID“). **Neue Festlegungen:** E-820…E-834 (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „P2“). Vertrag: `docs/API.md` §7, `docs/API-CHANGELOG.md`. Clean Room (E-01).

## 1. Ergebnis in einem Satz

Der Kern vergibt Zertifikatsnummern nach einem frei einstellbaren Schema (eindeutig, idempotent, nebenläufig sicher, alte Nummern unverändert) und bietet vier neutrale, abfragbare Nähte für Erweiterungen – Zertifikatsvorlagen, Ergebnis-Lese-API, Grant-Ereignisse 1.1 mit Abfrage `grant`, Admin-Menü-Action –, ohne selbst eine Pro-Funktion zu enthalten.

## 2. Umfang und Umsetzung

| Teil | Umsetzung (Datei) | Tests |
|---|---|---|
| **SET-CC-08 Nummernschema** | Einstellung `certificates.number_scheme` (`SettingsSchema`, Regel in `SettingsRules`, Feld in `SettingsFields`/`SettingsForm`, Handbuch `docs/EINSTELLUNGEN.md`); `src/Certificate/CertificateNumber.php`; Vergabe in `CertificateService::issue_evidence()` (Zähler zuerst gesperrt, Nummer beim Anlegen); Schema 1.3.0 mit `ccap_counter`, `ccap_certificate_number` (E-824) | `CertificateNumberTest` (Format/Validierung, Einstellungsregel, Ausstellen/Korrigieren/Widerrufen/Löschen/Musterwechsel, Kollisionen und Jahreszähler, Rollback und eindeutige Schlüssel, parallele Ausstellung mit pcntl), `CertificateTest`, `SettingsRegisterAuditTest`, `SchemaTest`, `ContractBumpMatrixTest` |
| **Vorlagen-Naht K-05/K-06** | `src/Certificate/CertificateTemplate.php` (Filter `course_captain_certificate_template_v1`, Whitelist `FIELDS`, `normalize()`, `frozen_image()`, `resolve_fields()`); Snapshot: `template{template_uid, version, kind, definition_hash}`, `issuer.logo{attachment_id, sha256, alt}`, `assets[] {role: signature}`, `fields[] {key, label, value}`; Korrektur löst Felder neu auf | `CertificateTemplateSeamTest` (Rückfall ohne Antwort, Einfrieren inkl. späterer Dateiänderung, Versionen/Korrektur/Prüfung/Widerruf, 9 ungültige Antworten, Darstellung mit und ohne Erweiterung) |
| **Ergebnis-Lese-API** | `src/Contract/Results.php`, `Api::results()` | `ResultsApiTest` (alle Arten, Keyset-Seiten, Trainer-Gruppen, IDOR über Kurs-ID, Lernende/Gäste/gesperrtes Personal 403, unbekannter Kurs 404, ungültige Parameter 422, keine Namen/E-Mails/Antworten/Feedback) |
| **Manuelle Bewertung** | geprüft, **keine neue Naht** (E-829): `AssignmentService::queue()/detail()/grade()` und `ExamSessions::regrade()` sind öffentlich, richtliniengeprüft, idempotent und auditiert | Bestand (`AssignmentTest`, Prüfungstests) |
| **`grant.*` 1.1** | `EventCatalog` 1.1, `GrantService::outbox()` (`course_uid`, `reason`, Envelope `course_uid`), `GrantService::course_uid()`, `GrantService::public_reason()`; `docs/api/events.v1.json`, `docs/api/event-envelope.v1.schema.json` | `EventContractTest` (EVU-003 Evolution gegen Katalog 1.0 = additiv), `GrantSeamTest`, `ConnectorContractTest` CONN-008, `ConnectorCompatibilityTest` |
| **Abfrage `grant`** | `QueryService::grant()` | `GrantSeamTest` (eigene Quelle mit Referenz, Abonnent ohne Referenz, fremde Quelle = 404 wie unbekannt, nicht freigegeben, ungültige UID) |
| **Admin-Menü-Action** | `EditorScreens::menu_built()` (Priorität 100) | `AdminMenuSeamTest` (einmal, nach den eigenen Untermenüs, Trainer nur mit Berichten, nicht ohne Menü) |
| **Merkmale** | `Api::supports()` (E-833) | in den Testdateien je Naht |

## 3. Anforderungen im Einzelnen

| Anforderung | Nachweis |
|---|---|
| Nummernschema frei einstellbar mit `{YEAR}`/`{SEQ}` (E-384) | Einstellung mit `{SEQ}`, `{SEQ:n}`, `{YEAR}`; ungültige Muster abgelehnt (Formular, CLI, Import über dasselbe Register) – `test_format_and_validation`, `test_setting_rule` |
| eindeutig | eindeutige Schlüssel auf Nummer, Zertifikat und Zähler+Folgenummer; belegte Nummern und das alte Format werden übersprungen – `test_collisions_are_skipped_and_counters_per_year`, `test_rollback_gives_the_number_back_and_unique_keys` |
| idempotent | wiederholte Ausstellung derselben Evidenz zieht keine Nummer – `test_numbers_issue_correct_revoke_and_scheme_change` |
| nebenläufig sicher | Zählerzeile als erste Sperre der Ausstelltransaktion (`FOR UPDATE`), Rollback gibt die Nummer zurück – `test_rollback_…`; echte Parallelität `test_parallel_issuance_unique_numbers` (6 Prozesse, braucht pcntl) |
| vorhandene Nummern unverändert | ohne Schema bleibt `CC-XXXX-XXXX` und nichts wird gespeichert; alte Zertifikate behalten Snapshot und Hash; Musterwechsel betrifft nur neue Zertifikate; Korrektur, Widerruf und Löschung geben keine Nummer frei |
| Prüfung unberührt | Token-/UID-Prüfung unverändert, zeigt die Nummer aus dem Snapshot; `CertificateTest` grün |
| Vorlagen: UID/Version/Art/Hash, Logo/Signatur eingefroren, Feld-Whitelist, Standard-Renderer als Rückfall | `CertificateTemplateSeamTest` |
| alte Zertifikate behalten `template_version` | `test_versions_correction_verification_and_revocation` |
| Ergebnisse: Rechte je Kurs, IDOR, keine Kopie, Personenbezug nur Referenz | `ResultsApiTest`; die API liest nur aus Kerntabellen |
| `grant.*` mit `course_uid` und `reason`, Katalog-Minor 1.1, Snapshot/Evolution | `EventContractTest` EVU-003, `docs/api/events.v1.json`, `GrantSeamTest` |
| Abfrage „Grant per UID“, auf Quelle/Rechte begrenzt, IDOR | `GrantSeamTest::test_grant_query_scope_idor` |
| Action `course_captain_admin_menu_built_v1` | `AdminMenuSeamTest`, `docs/api/hooks.v1.json` |

## 4. Datenschutz und Sicherheit

- Neue Tabellen sind Klasse „system“ (`PrivacyService`): `ccap_certificate_number` enthält nur Nummer, Zertifikats-UID, Zählername und Folgenummer, keine Person.
- Vorlagen-Kontext ohne Personendaten (`course_id`, `course_uid`, `evidence_type`, `locale`); der Kern speichert die Vorlagendefinition nicht, nur ihren Hash.
- Ergebnis-API und Abfrage `grant`: Personenbezug nur `user_ref`; Rechte je Aufruf; fremde Grants antworten wie unbekannte (kein Orakel).
- `reason` in Ereignissen nur als Maschinencode; Freitext (Begründungen von Admins) wird zu `other` und verlässt den Kern nie.

## 5. Prüfläufe (PHP 8.5, MariaDB)

| Lauf | Ergebnis |
|---|---|
| Unit (`phpunit.xml.dist`) | 294 Tests, 4007 Assertions, grün (2 übersprungen, Bestand) |
| Integration Single-Site, volle Suite (einmal) | 960 Tests, 4 Fehlschläge – alle Folgen der gewollten Versionssprünge: `ProviderStatusTest` PST-001 (Grant-Envelope jetzt `1.1`), `UpgradeCompatibilityTest` UPG-005 und `DowngradeE90Test` E90-002 (simuliertes „neueres Schema“ war 1.3.0 = jetzt aktuell, angehoben auf 1.4.0/1.5.0, Prüfaussage unverändert), `SettingsDockingPointsTest` P6 (neue Hooks in der Hook-Tabelle von `docs/API.md`). Nach den Korrekturen diese vier Dateien und `CertificateNumberTest` einzeln grün; 64 übersprungen (pcntl u. a., Bestand plus `test_parallel_issuance_unique_numbers`) |
| Integration Multisite (betroffene Dateien) | `CertificateNumberTest`, `CertificateTemplateSeamTest`, `CertificateTest`, `ResultsApiTest`, `GrantSeamTest`, `AdminMenuSeamTest`, `ConnectorContractTest`, `ProviderStatusTest`, `SchemaMultisiteTest`, `SettingsRegisterAuditTest`, `UpgradeCompatibilityTest`, `DowngradeE90Test`, `ApiContractTest`, `SettingsDockingPointsTest` grün |
| PHPCS (geänderte Dateien), PHPStan Level 8 | grün |
| Free-Guard (+ Selbsttest), Textdomain-Lint (I18N-005 u. a.) | 0 Befunde |
| i18n | POT neu erzeugt (4 neue Texte), de_DE (du) und de_DE_formal (Sie) vollständig, `.mo` neu |

## 6. Offen

- **Parallele Ausstellung (`test_parallel_issuance_unique_numbers`)** braucht pcntl/posix; lokal ohne pcntl übersprungen, läuft in CI (setup-php enthält pcntl). Die Sperrlogik ist zusätzlich durch Rollback-/Schlüsseltests abgedeckt.
- **Vertragsversion** bleibt `0.1.0` (E-833); `Api::features()` wurde bewusst nicht geändert (Merge mit dem Zweig der Einschreibung, der diese Zeile ändert).
- **Pro-Teil** (Notenbuch K-05, Zertifikatsdesigner K-06) ist nicht Teil des Kerns; die TODO-Zeilen 663/667 bleiben offen.
- Review durch zweite Person vor Merge (AG-05).

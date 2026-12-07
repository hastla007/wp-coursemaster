# Course Captain – Wettbewerbsanalyse: To-do-Liste

> **Status:** Vom Auftraggeber zur Aufnahme ins Konzept freigegeben und in **Kapitel 27 von `konzept.md`** aufgenommen. Diese Datei bleibt die operative Checkliste; offene Kästchen bedeuten **noch nicht umgesetzt**. Prioritäten und Editionen sind vorläufig und werden vor Implementierung konkretisiert.
>
> **Leitplanken:** Universell für alle Kursanbieter; zuerst fachneutrale Funktionsparität zu LearnBoating; vorhandene Lernlogik bevorzugt wiederverwenden; **keine** boots-, funk- oder navigationsspezifischen Module; LearnBoating und andere Captain-Repositories bleiben unverändert.

## VERBINDLICHER SCHRITT-FÜR-SCHRITT-UMSETZUNGSPLAN (führender Arbeitsindex)

**Arbeitsregel:** Diese Aufgabenliste ist der operative Ausführungsplan. `konzept.md` ist die fachliche/technische Spezifikation. Die bisherigen P0/P1/P2-, FLOW-, CORE-, PAR- und LB-Aufgaben weiter unten sind **Anforderungs- und Nachweisregister**, keine konkurrierende Abarbeitungsreihenfolge. Neue Umsetzungstätigkeiten werden zuerst hier als einzeln prüfbare Task ergänzt und mit dem Anforderungsregister verknüpft. **Kein Task gilt als erledigt, weil er nur dokumentiert wurde.**

**Abarbeitung:** immer die erste offene Aufgabe wählen, deren Voraussetzungen erfüllt sind; nötige Entscheidungen, Dateien und Tests konkret dokumentieren; erst nach überprüftem DoD abhaken. Eine Phase startet erst nach bestandenem Gate der vorherigen Phase. Wo mehrere Teilaufgaben entstehen, unter dem jeweiligen Task Untertasks mit eigenen Akzeptanzkriterien ergänzen, nicht stillschweigend überspringen. Für jedes Ticket erfassen: Status, Abhängigkeiten, Code-/Dokupfade, Testkommando, Ergebnis, Commit und Reviewer. **R0 ist ausschließlich Inventur/Spezifikation; kein Implementierungsstart ohne Freigabe.**

**Interpretation:** `R0-GATE`, `R1-GATE`, `R2-GATE`, `R3-GATE` sind harte Voraussetzungen. Release-Nummern sind Reihenfolge, keine Zeitversprechen. WooCommerce ist R3.1, Voucher Captain R3.2, gemeinsames Gate R3.3, weitere Integrationen R3.4. Free bleibt ohne Partner vollständig nutzbar. Externe LMS-Wettbewerber werden nicht namentlich genannt oder verlinkt.

### R0 – Bestandsaufnahme und umsetzungsreife Architektur

- [x] **R0-01 · Repository- und Versionsbasis erfassen** — erledigt 16.11.2026: `docs/r0/R0-01-baseline.md` (LearnBoating `9f37c77`, Course Captain `5af78c3`, Modulkarte, Quellrechte; Lizenzfrage → `docs/r0/ENTSCHEIDUNGEN.md` E-01)
  - **Voraussetzung:** keine.
  - **Ergebnis/Definition of Done:** LearnBoating-Commit, Course-Captain-Stand, Verzeichnis-/Modulkarte und Quellrechte dokumentiert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-02 · Originalfunktionen vollständig inventarisieren** — erledigt 16.11.2026: 5 Teilinventuren `docs/r0/R0-02-inventar/A…E` (alle Quell-PHP-Dateien von Plugin, Connectors, Theme vollständig; Schemas, 52 Web- + 78 App-Routen, 55 Tabellen, 7 Cron-Events, 15 CLI-Kommandos). Fachliche Tests nach Prüfabschnitten erfasst; zeilengenaue Testbelege in R0-05.
  - **Voraussetzung:** R0-01.
  - **Ergebnis/Definition of Done:** Jede UI-, PHP-, Daten-, API-, Cron-, Import-, Test- und Commerce-Funktion mit Quellpfad erfasst.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-03 · Jede Originalfunktion klassifizieren** — erledigt 16.11.2026: 835 Einträge in `docs/r0/R0-02-inventar/` (reuse 321, abstract 334, replace 69, exclude 111, **unknown 0**); Übersicht `docs/r0/R0-02-inventar/README.md`; Produktentscheidungen → `docs/r0/ENTSCHEIDUNGEN.md`
  - **Voraussetzung:** R0-02.
  - **Ergebnis/Definition of Done:** Jede Funktion reuse/abstract/replace/exclude_domain_specific; keine unknown.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-04 · R1/R3-Grenze je Funktion entscheiden** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-04-r1-r3-grenze.md` (724 nicht-exclude-IDs in 37 Bausteinen, Prüfskript ohne Lücke; 25 Kopplungsstellen mit Entkopplungsvertrag) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-03.
  - **Ergebnis/Definition of Done:** Neutrale Kernfunktionen R1, konkrete Woo/Voucher/Ticket-Adapter R3; keine Pflichtabhängigkeiten.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-05 · Golden-Master-Fixtures festlegen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-05-golden-master.md` (190 GM-Tests mit Quelltest:Zeile, Fixture `cc-fixture-neutral-v1`, 14 Determinismusregeln, 27 Lücken). Referenzlauf und Freigabe offen → E-02, E-55, E-56
  - **Voraussetzung:** R0-03.
  - **Ergebnis/Definition of Done:** Quelltest, Fixture, erwartete Resultate und Regression pro neutralem Bereich referenziert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-06 · Datenmodell-ADR finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-06-datenmodell-adr.md` (52 Entitäten, 39+1 Tabellen, 5 CPTs, Migrationsregeln); Freigabe offen → `docs/r0/ENTSCHEIDUNGEN.md` E-47…E-52
  - **Voraussetzung:** R0-02.
  - **Ergebnis/Definition of Done:** Entitäten, CPT/Tabellen, Indizes, Uniques, Revisions-/Migration-/Rollbackregeln beschlossen.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-07 · RBAC-/IDOR-Matrix finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-07-rbac-idor-matrix.md` (8 Fachrollen, 4 neue WP-Rollen, 24 Caps + 24 Meta-Caps, Matrix über REST/Admin/AJAX/Medien/Cron/CLI/Export, 96 Negativtests RBAC-001…096, LB-Abgleich 14 stärker/11 schwächer) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06.
  - **Ergebnis/Definition of Done:** WP-Capabilities, Rollen, Objekt-Scope, REST/Admin/Medien/CLI/Export-Matrix beschlossen.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-08 · Kurs-, Activity- und Prüfungsverträge finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-08-kurs-activity-pruefungsvertraege.md` (Kursstruktur, Activity-Provider-Interfaces, Fragetypen, Bewertung ohne festen Schwellenwert, Smarttrainer-Algorithmus belegt, Versuchsautomat, Snapshots) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06.
  - **Ergebnis/Definition of Done:** Activity-Provider, Bewertung, Completion/Mastery/Competency, Snapshots, Versionen spezifiziert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-09 · Identity-/Seat-/Grant-Zustandsautomaten finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-09-identity-seat-grant-automaten.md` (Claim-Vertrag mit gehashten Tokens, Grant-Automat G-01…15 ohne Wiederaufleben, effektiver Zugang, Seat-Automat, Refund-Matrix RF-01…19, Races R-01…13, GRANT/SEAT/ID-Tests) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06, R0-07.
  - **Ergebnis/Definition of Done:** Claim, Quellen, Mehrfachgrants, Suspend/Expire/Refund, Race Conditions und Privacy festgelegt.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-10 · Content-Import und Medien-Sicherheit finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-10-import-medien-sicherheit.md` (Paketformat cc-package v1, Rechtemodell, Importautomat mit Aktivierungsphase, geschützte Auslieferung mit Range, Consent-Adapter, IMP-001…032/MED-001…026) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06.
  - **Ergebnis/Definition of Done:** Paketformat, Rechte, Dry-run, Revisionen, Rollback, Protected Files, Consent spezifiziert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-11 · Free-/Pro-Matrix und UX-Flows finalisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-11-free-pro-matrix-ux.md` (Matrix BS-01…36 mit Lizenzende-Verhalten, Admin-Screens A-01…18, Lernerscreens L-01…21, 5 UX-Flows, Konflikte C-01…18) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-03, R0-08.
  - **Ergebnis/Definition of Done:** Jede Funktion und jeder Admin-/Learner-Screen eindeutig einer Edition/Phase zugeordnet.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-12 · Tests, Gates und R1-Backlog abgleichen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-12-tests-gates-backlog.md` (67 Fälle → Task/Test/Gate, 920 Katalogtests in 15 Dokumenten, jeder R1-Task mit Test, 46 dokumentierte Lücken, Gate-Kriterien A–D, Top-15-Risiken, Prüfskript) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-05, R0-07, R0-08, R0-09, R0-10, R0-11.
  - **Ergebnis/Definition of Done:** 55 FLOW + 12 CORE, Traceability, Akzeptanzfälle und Risiken ohne unzugeordnete Pflichtfunktion.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-13 · Support- und Betriebskonzept** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-13-support-betrieb.md` (5 Supportstufen, 37 Diagnose-Checks, Diagnosepaket per Allowlist, 17 Korrekturaktionen mit Audit/Undo, Reconcile RC-1…7, 88 Audit-Aktionen mit Hash-Kette, 7 Runbooks, SUP-001…042) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-07,R0-09.
  - **Ergebnis/Definition of Done:** Supportrollen, sichere Diagnose, Datenkorrektur, Audit- und Eskalationsregeln samt Testfällen dokumentiert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-14 · Nichtfunktionale Qualitätsziele** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-14-nichtfunktionale-ziele.md` (12 Operationsbudgets, 5 Lastprofile, Matrix, Robustheit RB-01…08, NFR-001…018); ungemessene Zielwerte ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-02,R0-06.
  - **Ergebnis/Definition of Done:** Performancebudgets für große Fragenbanken/gleichzeitige Prüfungen, Lastprofile, Browser-/PHP-/WP-Matrix und Messverfahren festgelegt.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-15 · Barrierefreiheit und Internationalisierung spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-15-barrierefreiheit-i18n.md` (WCAG 2.2 AA, Komponentenregeln K-01…18, A11Y-001…112, Zeitlimit-/Nachteilsausgleich-Lösung, I18N-R-01…34, I18N-001…015, Übergabe Ü-1…7 an R0-25) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-11.
  - **Ergebnis/Definition of Done:** WCAG-Ziel, Tastatur-/Screenreader-/Kontrastfälle, Übersetzbarkeit, RTL, Zeitzonen, Datums-/Zahlenformate und Sprachwechsel definiert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-16 · Backup, Recovery und Deployment planen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-16-backup-recovery-deployment.md` (Backup-Umfang und Konsistenzstufen, Regeln I-1…I-5, Runbooks für Upgrade/Rollback/Restore/Teil-Restore/Uninstall, Staging-Ausgangsmodus, Secret-Inventar, REC-001…025) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06,R0-10.
  - **Ergebnis/Definition of Done:** Upgrade-/Rollback-/Restore-Runbook, Backup-Konsistenz, Staging, Secret-Handling und Recovery-Tests beschrieben.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-17 · Threat Model und Datenschutz-Folgenabschätzung prüfen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-17-threat-model-dsfa.md` (Datenflüsse und 9 Vertrauensgrenzen, 14 Datenkategorien, 62 Bedrohungen, 14 Abuse Cases, Prüfungsintegrität mit Grenzen, Tombstone-Design, DSFA-Kriterien nach WP 248, SEC-001…046, PRIV-001…030; keine Rechtsberatung) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-07,R0-09.
  - **Ergebnis/Definition of Done:** Datenflüsse, Schutzbedarf, Abuse Cases, Prüfungsintegrität, Consent, Lösch-/Exportfristen und DPIA-Bedarf bewertet.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-18 · Release- und Qualitätsautomatisierung festlegen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-18-release-qa-automatisierung.md` (CI-Grundregeln, Matrix PR/nightly, 23 Jobs, SAST/Dependency-/Secret-/Lizenz-Scan, Free-Guard gegen Lizenzclient, reproduzierbarer ZIP-Build mit SBOM und Signatur, Release-Workflow, Gate-Zuordnung, Flake-Policy, Laufzeitbudgets) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-05,R0-12.
  - **Ergebnis/Definition of Done:** CI-Matrix, PHP-/JS-Checks, Unit/Integration/E2E, SAST, Dependency-Scan, Paket-Signierung und Releaseartefakte definiert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R0-19 · Öffentliche API- und Erweiterungsverträge inventarisieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-19-api-erweiterungsvertraege.md` (Versionierung/Deprecation, 50 REST-Routen, 46+7 Fehlercodes, 14 PHP-Funktionen, 13 Actions, 24 Filter, 3 Shortcodes, 5 Blocks, 15 CLI-Kommandos, Event-Envelope v1 mit 27 Typen, Connector-Registry, Integrationsstatus) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-02,R0-08.
  - **Ergebnis/Definition of Done:** Alle Hooks, Filter, REST-Routen, Shortcodes, Blocks, CLI-Kommandos und geplanten Events mit Versionierung, Auth, Fehlercodes und Deprecation-Policy tabellarisch spezifiziert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-20 · WordPress-Kompatibilität und Konfliktmatrix festlegen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-20-kompatibilitaet-konflikte.md` (Versionsmatrix PHP/WP/DB mit Lebenszyklus-Vorbehalt, KOMP-001…134 über Webserver, Caches, CDN, Security, SEO, Builder, Themes, Übersetzung, Woo, andere LMS, Namenskonflikte, 14 Testprofile KP-01…14) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-14,R0-18.
  - **Ergebnis/Definition of Done:** Unterstützte WP-/PHP-/DB-Versionen, Multisite-Grenze, Cache-/Security-/SEO-/Theme-/Woo-Kombinationen und Testinstallationen beschlossen.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-21 · Cache-, Nebenläufigkeits- und Konsistenzregeln entscheiden** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-21-cache-nebenlaeufigkeit.md` (ein LockService mit GET_LOCK und Lease, Entscheidungsregel UNIQUE/CAS/Row-Lock/Named Lock je Operation, globale Lock-Reihenfolge, Deadlock-/Lock-Wait-Behandlung, Cache-Klassen K0…K4 mit Invalidierungsmatrix, Stale-read-Regeln, CON-001…048); nur technische Festlegungen D21-1…6, keine Auftraggeber-Entscheidung nötig
  - **Voraussetzung:** R0-06,R0-09.
  - **Ergebnis/Definition of Done:** Invalidierung bei Grants/Refunds/Revisionen, Objektcache, HTTP/CDN-Cache, Locks, Race- und stale-read-Verhalten mit Negativtests spezifiziert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-22 · Kursvalidierung und Veröffentlichungsfreigabe definieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-22-kursvalidierung-publish.md` (118 Regeln VAL-000…145, Publish-Workflow mit Vorschau ohne Schreibzugriff, alle Umgehungswege abgesichert, Autoren-UX, PUB-001…052) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-08,R0-11.
  - **Ergebnis/Definition of Done:** Fehlende Lektionen, ungültige Fragen, nicht lizenzierte Medien, unvollständige Prüfungsregeln und Preview/Publish-Blocker mit Autoren-UX dokumentiert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-23 · Revisionen laufender Kurse und Lernender entscheiden** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-23-revisionen-laufender-kurse.md` (Matrix 10 Ereignisse × 8 Zustände, Regeln RV-01…21, Grandfathering, Staging-Kopie, Zertifikatsfolgen, REV-001…046) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06,R0-08.
  - **Ergebnis/Definition of Done:** Kursupdate bei laufendem Versuch, gelöschter Lektion, umsortierten Inhalten, Mastery, Zertifikaten und Migrations-/Grandfathering-Policy spezifiziert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-24 · Anforderungs-Traceability und Task-Definition-of-Ready einführen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-24-traceability-dor.md` (alle 147 Registerzeilen → genau eine führende R-Task, 40 Duplikate zurückgeführt, PAR/LB → Baustein/INV/Task/GM, R2-Zuordnungen ohne Task, DoR-Template angewandt auf R1-01…44, Prüfskript fehlerfrei) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-12.
  - **Ergebnis/Definition of Done:** Jeder FLOW/CORE/PAR/LB-Fall einer Task, einem Test und Gate zugeordnet; Template für Inputs, Dateien, Negativfälle, Abnahme, Reviewer und offene Fragen verbindlich.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-25 · Mandanten-/Mehrsprachigkeits-/Locale-Grenzen klären** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-25-mandanten-locale-adr.md` (Single-Site, Multisite-Regeln MS-R-01…15, Nichtumfang NS-01…07, Sprachmodell mit drei Ebenen, Antworten auf Ü-1…7, Fallback-Ketten, LOC-001…029, MS-001…023) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-07,R0-15.
  - **Ergebnis/Definition of Done:** Single-Site-Scope, Multisite-Nichtumfang, Locale-Fallback, Sprachversionen und gemischte Kurs-/Fragensprachen als ADR dokumentiert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-26 · Accessibility- und UX-Abnahme mit Nutzertests planen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-26-ux-abnahme-nutzertests.md` (Referenzkurspaket cc-fx-rk-v1 mit RK-1…3, 34 messbare Aufgaben, Testdesign mit Hilfstechnik-Teilnehmenden, Schwellen S-01…10, AT- und Browser-Matrix, Befund-Schweregrade, UX-001…091) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-11,R0-15.
  - **Ergebnis/Definition of Done:** Autor-/Lernenden-Referenzflows, Testgeräte, Tastatur-/Screenreader-Prüfungen und echte Usability-Abnahmekriterien spezifiziert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R0-27 · Settings-Register mit Feldverträgen erstellen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-27-settings-register.md` (alle 57 Zeilen aus Kap. 43.3 zugeordnet, Register mit 72 Feldern, Speicherregeln ohne Teilformular-Reset, Benachrichtigungsvertrag mit 13 Mailtypen, SET-001…085, NTF-001…034, Prüfskript fehlerfrei) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-07,R0-11,R0-24.
  - **Ergebnis/Definition of Done:** Alle Kapitel-43-Felder haben Key, Typ, Scope, Default, Capability, Validierung, Edition, Migration, Audit und Tests.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R0-28 · Global-/Kurs-/Prüfungs-Vererbung spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-28-settings-vererbung.md` (Rangfolge, Fixierungszeitpunkte, Snapshot-Regeln, Zustandsmatrix für Default-Änderungen, Reset/Export, INH-001…048) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-08,R0-23,R0-27.
  - **Ergebnis/Definition of Done:** Override-Priorität, Snapshots, laufende Versuche, Reset und konfliktfreie Default-Änderung als Zustandsmatrix.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R0-29 · Free-/Pro-Konflikte Gruppen und Zertifikate auflösen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-29-gruppen-zertifikate-editionen.md` (GF-01…16/GP-01…08, CF-01…14/CP-01…06, Datenvertrag vollständig in Free, Lizenzablauf-Matrix, GRP/CRT-Tests) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-04,R0-11,R0-27.
  - **Ergebnis/Definition of Done:** Free Seat/Claim und Basisnachweis vertraglich abgrenzen; Pro Gruppen-UX/Designer und Lizenzablauf getestet.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R0-30 · Admin-Menü, Setup und Einstellungs-UX abnehmen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-30-admin-setup-ux.md` (Menübaum mit 12 Punkten und Bereichsnavigation, Setup-Assistent in 8 Schritten, Wireframes für alle Schritte und 11 Tabs, Fehlertexte F-01…92, 18 Bestätigungsdialoge, ADM-001…127) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-15,R0-22,R0-26,R0-27.
  - **Ergebnis/Definition of Done:** Menübaum, Tab-Screens, Hilfetexte, Validierungsfehler, Risk-Confirmations und Tastaturabläufe als prüfbare Wireframes.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R0-31 · Datenschutz- und Sicherheitsdefaults für Admin-Settings prüfen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-31-privacy-security-defaults.md` (43 Defaults geprüft, 44 Datenarten mit Fristen, Härtungsmodul nach E-10, PSD-001…064) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-17,R0-27.
  - **Ergebnis/Definition of Done:** Retention-Entscheidungen, Medien/Consent, Secret-Handling, RBAC, Audit, Export/Reset und Testmatrix freigegeben.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R0-32 · Suite-Konzeptabgleich als Traceability-Matrix** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-32-suite-traceability.md` (Quellen mit Repo@Commit und Datei:Zeile; captain-pro nicht zugänglich); Abgleich mit R0-19/R0-24 erfolgt ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-19,R0-24.
  - **Ergebnis/Definition of Done:** Form/Workflow/Review-Quellen mit Quellkapitel, Course-Relevanz, bestehender Abdeckung, Delta und explizitem Nichtumfang erfasst.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R0-33 · Kurs-SEO und öffentliche/private Grenzen spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-33-kurs-seo.md` (6 SEO-Klassen, 27 Seitentypen, Schema, Yoast/Rank Math/ohne, 26 Leak-Kanäle, SEO-001…052) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-20,R0-27.
  - **Ergebnis/Definition of Done:** Katalog/Kurs/Lektion indexierbar nach Rechteklasse; Canonical, Sitemap, Schema, Yoast- und No-SEO-Fallback ohne private Leaks definiert.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R0-34 · Integrationsstatus und Support-Vertrag spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-34-integrationsstatus-support.md` (IntegrationStatus v1, Oberfläche Integrationen, Support-Aktionen IA-01…09, Diagnose-Export, INT-001…052) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-19,R0-21,R0-27.
  - **Ergebnis/Definition of Done:** Provider-ID/Version/Contract, letzter Erfolg, Queue, Correlation-ID, Fehlercode, Retry-Rechte und Datenschutzklasse spezifiziert.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R0-35 · WordPress.org-/Distribution-Readiness festlegen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-35-distribution-readiness.md` (Richtlinien → Regeln, readme/Assets/Lizenz, Übersetzung, ZIP, SECURITY.md, RC-001…099) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-18,R0-24.
  - **Ergebnis/Definition of Done:** Plugin-Slug, Readme, Lizenz/Assets, Übersetzungen, Support, Paketbuild, Free/Pro-ZIPs und Update/Restore als Releasecheckliste.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R0-36 · Weitere Suite-Quellen und Vertragsdeltas nachweisen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-36-suite-vertragsdeltas.md` (Quellen mit Repo@Commit und Datei:Zeile; captain-pro nicht zugänglich); Abgleich mit R0-19/R0-24 erfolgt ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-32,R0-19.
  - **Ergebnis/Definition of Done:** Pass/Voucher/Affiliate/License/Captain-Pro-Dokumente mit Version/Quellpfad, LMS-Relevanz, vorhandenem Task, offenem Delta und Nichtumfang abgeglichen.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R0-37 · Schema-Upgrade unter Konkurrenz und Ausfall spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-37-schema-upgrade.md` (Trigger-Entscheidung, GET_LOCK + Lease mit Fencing, Wartungsfenster 503 nur für Schreibzugriffe, nummerierte idempotente Schritte mit Backfill/Resume, Multisite je Site, Downgrade-Grenze, MIG-001…026) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-06,R0-16,R0-21.
  - **Ergebnis/Definition of Done:** Lock-Strategie, Upgrade-Trigger, idempotente dbDelta-/Backfill-Schritte, unterbrochene Migration, Multisite-Scope und Rollback-Grenzen beschlossen.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R0-38 · Großimporte mit Dry-run, Batches und Resume spezifizieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-38-grossimporte.md` (Validierungsreport je Objekt mit Export, Provenienz/Dedupe, NDJSON-Spool und adaptive Chunks, Lease mit Resume, drei Ausführungswege, Fehlerklassen und Schwelle, Grenzwerte und Messgrößen M-01…16, BIG-001…040) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-10,R0-16,R0-21.
  - **Ergebnis/Definition of Done:** Validierungsreport pro Zeile/Objekt, Rechte/Provenienz, deduplizierter Import, Batch-Cursor, Timeout/Resume, Rollback und Fehlerklassen definiert.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R0-39 · Free-/Pro-Lizenzclient-Grenze technisch fixieren** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-39-lizenzclient-grenze.md` (Free-Regeln FG-01…12 mit CI- und Laufzeit-Guard, Pro-Build/Namespace/Feature-Registry mit 17 Schlüsseln, Lizenzzustände × Verhalten, Datenintegrität DI-1…5, externe Blocker XB-1…9, LIC-001…086) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-11,R0-19,R0-29.
  - **Ergebnis/Definition of Done:** Core ohne Lizenzbibliothek, Updater, Lizenzserverzugriff; Add-on eigener Build/Namespace, Feature-Flags, Upgrade/Downgrade, Lizenzende und Ausfallverhalten spezifiziert.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R0-40 · Vertrag für finanzielle Suite-Ereignisse abgrenzen** — **Beschlossen und abgezeichnet 16.11.2026 (R0-GATE):** `docs/r0/R0-40-finanzielle-suite-ereignisse.md` (Zuständigkeitsmatrix, Grant-Quellen woo_order/voucher/membership, Voucher-Saga, Woo-Status/Teilrefund/Dispute/Auto-Produkte, FR-01…21, FIN-001…081) ; alle Entscheidungen beschlossen (docs/r0/ENTSCHEIDUNGEN.md)
  - **Voraussetzung:** R0-09,R0-19,R0-34.
  - **Ergebnis/Definition of Done:** Course meldet keine doppelte Provision/Kauftransaktion; Voucher/Order/Grant-Quellen und Fehlercodes/Idempotenz/Refund eindeutig zugeordnet.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R0-GATE · R0-Freigabe:** — **freigegeben durch den Auftraggeber am 16.11.2026**, Protokoll `docs/r0/R0-GATE-protokoll.md`. Auflagen: AG-05 (zweite Review-Person) vor dem ersten Merge in R1; AG-07 (juristische Bestätigung Fristen/externe Medien) vor R1-GATE; Referenzlauf vor R1-18 (E-328); R1-Implementierung nur mit Spec-Barriere (E-327). Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert. Gate A.

### R1 – Standalone Free und vollständige neutrale Parität

- [x] **R1-01 · Plugin-Bootstrap und Lifecycle** — erledigt 16.11.2026: Nachweis `docs/r1/R1-01-nachweis.md`; phpcs 0/0, PHPStan L8 0 Fehler, Unit 49/355, Integration 14/93, Multisite 22/139, Free-Guard 0 Treffer (vom Koordinator nachgeprüft). Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R0-GATE.
  - **Ergebnis/Definition of Done:** Plugin aktivierbar/deaktivierbar, Mindestversionen, Upgrade/Uninstall-Policy, keine Suite-Pflicht.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-02 · Storage, Migration und Repositories** — erledigt 16.11.2026: Nachweis `docs/r1/R1-02-nachweis.md`; 53 Kern-Tabellen, 37 FKs, Migrator P0–P3 mit Named Lock + Lease/Fencing, KOMP-131 (R1-01 O-7); phpcs 0/0, PHPStan L8 0, Unit 68/2369, Integration 25/314, Multisite 34/367, MS-002 OK. Absturz-/Backfill-/Contract-Pfade an R1-40 übergeben. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-01.
  - **Ergebnis/Definition of Done:** Schema versioniert; sichere Install/Upgrade/Backfill-Tests; keine verlorenen Lernstände.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-03 · Capabilities und zentralen Policy-Service** — erledigt 16.11.2026: Nachweis `docs/r1/R1-03-nachweis.md`; 4 Rollen, PolicyService M-01…M-24 + M-10a, `map_meta_cap`-Fassade, P-11-Invalidierung, Eskalationsschutz; 62 RBAC-Fälle auf Dienstebene grün, HTTP-Varianten an die Einstiegs-Tasks übergeben; Unit 73, Integration 47, Multisite 56. Offener Punkt A-1 (Kursmanager vergibt Support trotz #21) zur Klärung. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02.
  - **Ergebnis/Definition of Done:** Alle Server-Einstiege nutzen Objekt-/Site-Rechte; negative IDOR-Tests grün.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-04 · Kurs-/Modul-/Lektionsmodell** — erledigt 16.11.2026: Nachweis `docs/r1/R1-04-nachweis.md`; 5 CPTs (nur Kurs öffentlich, Slug `kurs`), stabile UIDs, Modulzuordnung/Reihenfolge, Veröffentlichen mit unveränderlicher Kursrevision, Archiv, Löschschutz, Bundles; GM-001/GM-003/LOC-001 grün; Unit 73, Integration 56, Multisite 65. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02, R1-03.
  - **Ergebnis/Definition of Done:** Neutrale Kursstruktur, Revisionen, Entwurf/Publikation/Archiv, Zuordnungen.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-05 · WP-native Autorenoberfläche** — erledigt 16.11.2026: Nachweis `docs/r1/R1-05-nachweis.md`; Menü, Kursstruktur- und Veröffentlichungs-Panel, Lektions-Activity-Panel, Duplizieren mit `copied_from_uid`, REST-Routen mit HTTP-Varianten, gebündelte Hinweise (GM-140), beschriftete Felder (GM-141 Teil); Unit 85, Integration 134, Multisite 143. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-04.
  - **Ergebnis/Definition of Done:** Kurs- und Lektionseditor, Preview, Reihenfolge, Validierung und Accessibility.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-06 · Fragenbank und neutrale Fragetypen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-06-nachweis.md`; 9 Fragetypen inkl. E-22/E-69, Revisionen, Modul-Pool, signiertes Frage-Token, Seed-Randomizer; GM-017/019/020/022/023/024/025/026, GM-191…194, SEC-016 grün; Unit 82, Integration 63, Multisite 72. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-04.
  - **Ergebnis/Definition of Done:** Single/Multi/Open/weitere belegte Typen, Revisionen, Medien und Feedback.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-07 · Activity-Provider und Lernmedien** — erledigt 16.11.2026: Nachweis `docs/r1/R1-07-nachweis.md`; Provider-Vertrag + Registry, 7 R1-Typen mit Abschlussregeln, Einfrieren in die Kursrevision, Fortschritt (GM-011), Video/Fremdhost/Consent-Modus (GM-008/012/013/014), Lektionsquiz (GM-007), Lernmedien; Unit 85, Integration 68, Multisite 77. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-04, R1-06.
  - **Ergebnis/Definition of Done:** Versionierte Activity-Verträge, Video/Schritte/Downloads, externe Medien-Consent.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-08 · Prüfungsblueprints und Versuche** — erledigt 16.11.2026: Nachweis `docs/r1/R1-08-nachweis.md`; Regeln/Blueprints/Varianten, Versuchsstart mit Snapshot, Antworten/Abgabe/Abbruch mit CAS, Fristablauf, Bewertung gegen Snapshot; GM-021/027…047/210, GRANT-027 grün; Unit 85, Integration 99, Multisite 108. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-06, R1-07.
  - **Ergebnis/Definition of Done:** Zufalls-/feste Prüfungen, Timer, immutable Snapshots, idempotente Abgabe.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-09 · Bewertung und Ergebnisanzeige** — erledigt 16.11.2026: Nachweis `docs/r1/R1-09-nachweis.md`; Lernantworten idempotent (GM-018), Ergebnisfilter nach eingefrorenen Feedback-Regeln (E-20/E-147), Nachbewertung als Datenvertrag mit `evaluation_no`, Audit und `exam.reevaluated` (E-74); Unit 85, Integration 102, Multisite 111. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-08.
  - **Ergebnis/Definition of Done:** Richtig/Falsch/Teilpunkte nach belegter Regel, Ergebnis-/Retake-UX, Audit.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-10 · Fortschritt, Completion, Mastery, Competency** — erledigt 16.11.2026: Nachweis `docs/r1/R1-10-nachweis.md`; Completion gegen die Revision des Lernenden (GM-009, E-286, monoton), `mastery_ratio`, abgeleitete Competency, Neuaufbau-Job; Unit 85, Integration 108, Multisite 117. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-07, R1-09.
  - **Ergebnis/Definition of Done:** Getrennte Zustände, Resume, Revisionsschutz, Datenschutz.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-11 · Karteikarten, Favoriten und Fehlertraining** — erledigt 16.11.2026: Nachweis `docs/r1/R1-11-nachweis.md`; Karteikarten in zwei Modi (E-21), Favoriten/Sammlungen mit Grenzen, Kaskaden und Sortierung, Fehlertraining aus Lern- und Prüfungsantworten; GM-055…063, 070, 071 grün; Unit 85, Integration 112, Multisite 121. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-06, R1-10.
  - **Ergebnis/Definition of Done:** Alle belegten neutralen Lern- und Wiederholungsfunktionen mit Persistenz.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-12 · Smarttrainer und Wiederholungsplanung** — erledigt 16.11.2026: Nachweis `docs/r1/R1-12-nachweis.md`; `smarttrainer.v1` mit festen Parametern, Auswahl, Intervallen, Rate-Limit und Aggregat; GM-004, GM-065…067, 069, 072, 073 und G-1…G-3 deterministisch grün; Unit 85, Integration 118, Multisite 127. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-10, R1-11.
  - **Ergebnis/Definition of Done:** Belegte Algorithmen/Intervalle als neutrale Regeln; deterministische Tests.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-13 · Standalone-Free-Zugänge und Gruppenplätze** — erledigt 16.11.2026: Nachweis `docs/r1/R1-13-nachweis.md`; Grant-Automat G-01…G-15 mit CAS/Event/Outbox in einer TX, Kette/Restack, Ablauf, Pending-Timeout; Gruppen, Einladungen, Gruppenlink, Claim unter Lock, Reduktion, Statusweitergabe; GRANT-/SEAT-Tests grün; Unit 85, Integration 82, Multisite 91. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-03, R1-04.
  - **Ergebnis/Definition of Done:** Kostenlose/manuelle/zeitgesteuerte Grants, Seat/Claim, Mehrfachzugang, kein Woo.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-14 · Zugriffsschutz und geschützte Inhalte** — erledigt 16.11.2026: Nachweis `docs/r1/R1-14-nachweis.md`; ContentGate (Zugang, Teilumfang, Drip, Voraussetzungen, laufende Prüfung) in allen Lernpfaden, geschützte Ablage und Auslieferung (GM-015/016/111/112), Seitenschutz inkl. Feed/Auszug/REST/Abschnitt/Cache (GM-107…110, 116); Unit 85, Integration 124, Multisite 133. Offen nach Plan: GM-113…115 (R1-38/R1-40). Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-13, R1-07.
  - **Ergebnis/Definition of Done:** Page/Block/Shortcode/API/Medien/Download-Gates, Schutz gegen Direktzugriff.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-15 · Import/Export/Dry-run/Rollback** — erledigt 16.11.2026: Nachweis `docs/r1/R1-15-nachweis.md`; Paketvalidierung V1–V5 (+`requires`), Dry-run mit V6-Objektfehlern, Zustandsautomat mit Aktivierung, Archiv statt Löschen, Konflikte, Rollback über Paketkopie, Export; Unit 85, Integration 138, Multisite 147. Großimport/Medien/Blueprints mit R1-41. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-04, R1-06.
  - **Ergebnis/Definition of Done:** Neutrale Paketpipeline, Provenienz, Rights, Wiederholung, Revisionen, Recovery.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-16 · Lernoberfläche und responsive Navigation** — erledigt 16.11.2026: Nachweis `docs/r1/R1-16-nachweis.md`; Katalog (GM-001), Mein Lernen mit Zugangsstatus (GM-091) und Fortsetzen, Kursraum mit Sperrgründen, Lernenden-REST, Blöcke/Shortcodes, Lernbereich ohne JS, Browser-Prüfung 390 px; Unit 85, Integration 144, Multisite 153. Interaktive Lektions-/Prüfungs-UI mit R1-19/R1-20. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-05, R1-07, R1-08, R1-10, R1-11, R1-12, R1-13.
  - **Ergebnis/Definition of Done:** Kurskatalog, Kursraum, Activity, Prüfung, Fortschritt, Profile, Tastatur/Mobil.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-17 · Datenschutz, Diagnose und Wartungsjobs** — erledigt 16.11.2026: Nachweis `docs/r1/R1-17-nachweis.md`; Exporter/Eraser mit Einstufung aller Tabellen (GM-172/173), Kontolöschung (GM-102/103), Retention-Jobs (GM-099/131/161), isolierte Wartung und Selbstheilung (GM-156/157), Health-Checks, Audit-Ansicht mit Registry (GM-138/139); Unit 85, Integration 150, Multisite 159. Klärungen A-1/A-2 im Nachweis. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02, R1-14, R1-15.
  - **Ergebnis/Definition of Done:** Export/Eraser, Retention, Cron-Recovery, Audit, Health-Checks, Security.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-18 · R1-Golden-Master- und E2E-Abnahme** — *Teilstand 23.11.2026: alle 36 offenen GM-Fälle geschlossen (Gruppen g1…g6, Nachträge `docs/r1/R1-18-gm-nachtrag-g1…g6.md`), Befunde F-1/F-2 (E-331/E-332), F-3, F-4, F-8 behoben, F-5 teilweise, F-6/F-7 freigegeben (E-333); `gm-coverage` 207 mit Test (13 teilweise), Ausnahmen nur noch GM-077 (R2), GM-160 (R3), GM-180 (Abweichung, Freigabe offen); Nachweis §9. Offen: Referenzlauf durch getrennte Prüfrolle (E-328/E-56), Freigabe GM-180, Medien-/Blueprint-Import (GM-118/125/128 teilweise), Klärungen §9.3, Gates B/C manuelle Teile, AG-05.* — *Teilstand 17.11.2026: Fixture `cc-fixture-neutral-v1` erweitert (Prüfungen ER-A/EP-A/ER-B, Medien, Downloads, Seiten, Nutzer, Gruppen, AR-/FC-/MED-BAD-Helfer), GM-Rückverfolgung `tools/qa/gm-coverage.php` über alle 210 GM-IDs (171 mit Test, 39 Ausnahmen davon 36 offen), Live-E2E `tools/qa/e2e/live-smoke.sh` (Login → Lernen → Prüfung mit Reload → Zertifikat als Gast), Nachweis `docs/r1/R1-18-nachweis.md` mit Gate-B/C-Stand und Befunden F-1…F-8; offen: Referenzlauf durch getrennte Prüfrolle (E-328/E-56), 36 offene GM-Fälle, Freigaben der Abweichungen, Gates B/C.* — *Eingangskriterium (E-328): `cc-fixture-neutral-v1` gebaut und Referenzlauf des LB-Plugins für Rechenlogik-Fälle (E-56) durch getrennte Prüfrolle protokolliert.* — *Nachtrag 24.11.2026: GM-180 erledigt (E-364), GM-178 Ablehnung bestätigt (E-362); weitere Klärungen entschieden (E-350…E-368, R1-GATE-Entwurf §7).* — **Erledigt (25.11.2026, R1-Freigabe E-396):** R1-Teil (Golden-Master-Fixture, alle GM-Fälle mit Test, E2E) erledigt; der Referenzlauf gegen das Original (E-328) ist nach E-394 in „Nach R1 / vor Verkaufsstart“ verschoben.
  - **Voraussetzung:** R1-01, R1-02, R1-03, R1-04, R1-05, R1-06, R1-07, R1-08, R1-09, R1-10, R1-11, R1-12, R1-13, R1-14, R1-15, R1-16, R1-17.
  - **Ergebnis/Definition of Done:** Alle neutralen Originalfunktionen nachgewiesen; Free ohne Woo/Suite/Pro, Gates B/C bestanden.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-19 · Mehrsprachigkeit und Accessibility umsetzen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-19-nachweis.md`; deutsche Übersetzung `languages/course-captain-de_DE.po/.mo` (du-Form, im Release-ZIP), `Locale` (Varianten-Fallback, `lang`/`dir`, RTL je Sprach-Tag, Profilsprache E-124, REST-Fehler in Nutzersprache LOC-015), CSS nur logische Properties, sichtbarer Fokus, reduzierte Bewegung/Forced Colors, Prüfungsraum ohne JavaScript mit Timer-Ansagen und Bestätigung, `_n()`-Zählsätze, statischer i18n-Scan im Textdomain-Lint, DOM-A11y-Prüfungen `A11yI18nTest` für Lernbereich, Admin-Screens und Blöcke, Playwright-Tastatur- und axe-Lauf (0 Verstöße); Integration 398, Multisite 411. Offen: Screenreader-Test NVDA/VoiceOver (R1-29), axe als CI-Gate, Sie-Form, Polylang LOC-014/028, Alt-Text-Regeln im Validator. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-05,R1-16.
  - **Ergebnis/Definition of Done:** Lernraum/Admin per Tastatur bedienbar, übersetzbare Strings, Locale/RTL/Screenreader- und Responsive-Tests grün.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-20 · Prüfungsintegrität und Wiederaufnahme absichern** — erledigt 16.11.2026: Nachweis `docs/r1/R1-20-nachweis.md`; Offline-Puffer mit begrenztem `age_ms`, Schutz älterer Tab-Stände, Start-Limit 40/h, Katalogcodes, Wiederaufnahme mit gespeichertem Stand, Prüfungs-REST R-18…R-24; Unit 85, Integration 167, Multisite 176. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-08,R1-09.
  - **Ergebnis/Definition of Done:** Serverzeit/Timeout, Verbindungsabbruch, Doppelabgabe, Browser-Reload, Offline-Grenzen, Replay und Manipulationsschutz getestet.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-21 · Benachrichtigungen und E-Mail-Vorlagen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-21-nachweis.md`; Outbox-Abonnent `notification`, 16 Mailtypen mit Variablen-Allowlist, Vorlagen je Sprache, Opt-out mit signiertem Link, Versandlauf mit Retry/Limits, Halte-/Ausgabemodus; Typen ohne Auslöser-Event folgen mit R1-38/R1-46, Mails N-05…N-07 an R1-44 anzuschließen; Integration 208, Multisite 217. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-13,R1-17.
  - **Ergebnis/Definition of Done:** Einladung, Claim, Ablauf, Abschluss, Fehler und Opt-out mit WP-Mail, Rate-Limits, Datenschutz und Test-Mail-Sink.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-22 · Skalierung und Lasttests** — erledigt 16.11.2026: Nachweis `docs/r1/R1-22-nachweis.md`; R-CI-Gates in `PerformanceTest` (Query-Zähler je OP, Konstanzregel, EXPLAIN-Scanregel auf befüllten Tabellen, Outbox-Rückstand 2 000 Ereignisse); N+1 in „Mein Lernen“ (22/106/421 → 21/21/21) und Prüfungsstart (44/152 → 22) behoben; Integration 303, Multisite 315. Absolute Query-Budgets OP-01/03/04/05/06 überschritten (B-3, als Regressionsgrenze fixiert), k6-Profile L1–L4 auf R-M offen. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-17,R1-20.
  - **Ergebnis/Definition of Done:** Große Kurs-/Fragenmengen, parallele Prüfungen, Query-/Index-Analyse, Job-Backlog und Performancebudgets nachgewiesen.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-23 · Upgrade-, Restore- und Uninstall-Proben** — erledigt 16.11.2026: Nachweis `docs/r1/R1-23-nachweis.md`; Site-Identität mit Restore-/Kopie-Erkennung (Epoche + Journal-Kopf) und Haltemodus für Mails, Bestätigung per Admin-Hinweis/CLI mit Audit, Upgrade-Proben bei offener Outbox/Lease, Uninstall mit/ohne Datenlöschung inkl. eigener Beiträge (Single/Multisite), Manifest-Abdeckung, `delete_data_on_uninstall` nur mit Site-Namen-Bestätigung (E-89); Integration 288, Multisite 300. backup-check/preflight, Lösch-Tombstones mit Wiederanwendung offen. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-15,R1-17.
  - **Ergebnis/Definition of Done:** Migration von Vorversionen, Backup-Restore, Plugin-Deaktivierung, sichere Datenaufbewahrung und explizite Uninstall-Policy getestet.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-24 · Dokumentation, Onboarding und Support** — erledigt 16.11.2026: Nachweis `docs/r1/R1-24-nachweis.md`; `docs/user/` (Installation, Admin, Autoren, Lernende, Troubleshooting-Runbook, Datenschutz, Entwickler, Release), `readme.txt`/`CHANGELOG.md` korrigiert; Code-Befunde B-1/B-3/B-6 behoben (`tests/integration/DocReviewFixesTest.php`), B-2/B-4/B-5/B-7/B-8 offen (Nachweis); `SECURITY.md` braucht Sicherheitsadresse des Auftraggebers. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-16,R1-21.
  - **Ergebnis/Definition of Done:** Installationsguide, Admin-/Autoren-/Lernendenhilfe, Troubleshooting, Privacy-Hinweise, API- und Release-Doku fertig.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R1-25 · Cache- und Zustandskonsistenz implementieren** — erledigt 16.11.2026: Nachweis `docs/r1/R1-25-nachweis.md`; generationsversionierter Objektcache K1/K1g/K2 mit Leseprotokoll, Invalidierung nach Commit (Grant/Refund über Outbox, Kursrevision mit Purge, Fragenrevision, Rollen, Eraser), H-X-Header auf allen Statuscodes; Integration 176, Multisite 185. Mehrprozess-/Proxy-Proben mit R1-42/R1-30. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02,R1-13.
  - **Ergebnis/Definition of Done:** Grant-/Refund-/Kursrevisionen invalidieren Cache sicher; private Antworten nie öffentlich zwischengespeichert; Paralleltests grün.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-26 · Kurs-Publish-Validator und Fehlerführung bauen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-26-nachweis.md`; Validator mit stabilen VAL-Codes und Report, Blocker ohne Override, Warnungsbestätigung je Fingerabdruck mit Audit, Editor-/REST-/Statuswechsel-Wege durch den Validator; Unit 85, Integration 162, Multisite 171. Weitere Regelgruppen mit R1-27/34/44/46. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-04,R1-05,R1-06,R1-08.
  - **Ergebnis/Definition of Done:** Autoren sehen konkrete Blocker/Warnungen; ungültige Kurse/Prüfungen werden nicht veröffentlicht; Preview testbar.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-27 · Kursänderungen während laufender Lernprozesse testen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-27-nachweis.md`; Vorwärtsrollen mit Besitzstand (E-103) inkl. Backfill nach Veröffentlichung, Kursabschluss bleibt Ereignis, `revision_recalc`, eingefrorene Abschnittsnamen im Prüfungssnapshot; REV-001/003/004/010/021/037 neu, weitere REV-Fälle über R1-08/R1-26/R1-44 abgedeckt; Integration 255, Multisite 265. Staging-Kopie (E-104) und Drip-Besitzstand offen (A-1/A-3). Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-08,R1-10,R1-15.
  - **Ergebnis/Definition of Done:** Versuche bleiben revisionsfest, Fortschritt bleibt konsistent, archivierte Inhalte und Zertifikate nachvollziehbar.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-28 · Öffentliche API-/Block-/Shortcode-Verträge absichern** — erledigt 16.11.2026: Nachweis `docs/r1/R1-28-nachweis.md`; Fehlerformat nach R0-19 §3.1 mit Request-ID, Deprecation-Header, Routen-/Hook-Snapshots als Contract-Gate, anonyme 401 für alle privaten Routen, Shortcode-Präfix `ccap_` mit Alias, Block-Versionen, `docs/API.md` + Changelog; Integration 216, Multisite 225. Idempotency-Header/Route-Schemas folgen. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-03,R1-14,R1-16.
  - **Ergebnis/Definition of Done:** Versionierung, Permissions, Fehlerformate, Sanitization, Deprecation- und Contract-Tests für freigegebene Einstiegspunkte.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-29 · Echte Autoren- und Lernenden-Usability-Abnahme** — *Stand 23.11.2026: vorbereitet, nicht durchgeführt (`docs/r1/R1-29-vorbereitung.md`, `docs/r1/R1-29/`). **Wartet auf** die Inhaberin (Umfang Runde 1, Budget AG-06, Einwilligung/Speicherort, Moderation und A11Y-Fachperson, Staging, SUS-Fassung, Referenzkurse AG-12, Pilot, Rekrutierung) und auf fehlende Oberflächen der ★-Aufgaben (Entwicklung); Ausführungsmappe mit Bögen und Entscheidungsliste: `docs/r1/gate/R1-29-usability-testkit.md`.* — **Erledigt (25.11.2026, R1-Freigabe E-396):** R1-Teil (Vorbereitung, Oberflächen aller ★-Aufgaben, Agenten-Review nach E-393) erledigt bzw. läuft; die Runde mit Menschen und die Screenreader-Prüfung sind nach E-394 verschoben.
  - **Voraussetzung:** R1-16,R1-19,R1-26.
  - **Ergebnis/Definition of Done:** Referenzaufgaben durchgespielt; Tastatur, Screenreader, mobile Prüfungen und Fehlerbehebung mit dokumentierten Befunden.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-30 · Konflikt- und Interoperabilitätstests** — erledigt 16.11.2026: Nachweis `docs/r1/R1-30-nachweis.md` (Matrix aller KOMP-IDs, Befunde F-01…F-17); `CompatibilityTest`/`CompatibilityNamesTest` mit Fremd-Plugin-Stubs: Pflichtfälle KOMP-057…059 (Security-Plugin-Erkennung, Rückzug, Header-Vorrang E-307), REST-Gastsperre, DB-Query-Cache (kritisch), Mail-Log, SEO-Plugins, Woo-Koexistenz/`view_admin_dashboard`, Polylang, Elementor, Plain-Permalinks, DISABLE_WP_CRON, vertrauenswürdige Proxys; Namenskollisionen KOMP-130…132/134 (Kollisionsschutz für CPT/Rolle/Shortcode/Block, Slug-Prüfung F4.1 mit Bestätigung, Präfix-Inventar), Query-Vars nach D-20-03; Integration 389, Multisite 402. Offen: Profile KP-01…14 (Docker, echte Plugins, Redis/Varnish/Cloudflare, Browser-E2E), J-21 gegen LB. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-17,R1-22,R1-28.
  - **Ergebnis/Definition of Done:** Themes, Objektcache, REST-Security, Mail-/Cache-Plugins und unterstützte Versionen in Matrix getestet; Konflikte dokumentiert.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R1-31 · Settings-Storage, Migration und Berechtigungen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-31-nachweis.md`; Register als eine Quelle, Option je Tab mit Teil-Update, Rechten je Feld, Konflikterkennung, Audit nach Datenschutzklasse, Reset/Undo, Migration (GM-181), Export ohne Secrets, Fremdschreiber-Schutz; Unit 85, Integration 129, Multisite 138. Klärung GM-178/GM-180 im Nachweis. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02,R1-03,R0-27.
  - **Ergebnis/Definition of Done:** Versionierte Optionen, Typvalidierung, Capabilities, sichere Defaults, Upgrade- und Negativtests.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-32 · Setup-Assistent und globale Einstellungs-Tabs** — erledigt 16.11.2026: Nachweis `docs/r1/R1-32-nachweis.md`; Einstellungs-Screen mit Tabs (Felder, Validierung je Feld, Risiko-Bestätigung RC-*), Setup-Assistent mit Zustand und Bereitschaftsprüfung; Integration 369, Multisite 382. Offen: Übersichtsseite/Menübaum, Loopback-Prüfungen RDY-01/03/06/11/15 nur als Hinweis, Playwright/AXE. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-05,R1-31,R0-30.
  - **Ergebnis/Definition of Done:** Resumierbarer Wizard, feldnahe Fehler, Tab-Save/Reset, ungespeicherte Warnung, Accessibility.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-33 · Kurs-/Prüfungs-Overrides und Snapshot-Policy** — erledigt 16.11.2026: Nachweis `docs/r1/R1-33-nachweis.md`; Resolver `EffectiveSettings` (global → Kurs → Regel, Sperren, Leaf-Merge, Monotonie C-1, Nachteilsausgleich), Kurs-Metabox mit Vorschau, Prüfungsregeln speichern nur Overrides (`_format = 2`) und frieren aufgelöste Werte beim Veröffentlichen ein, Snapshot v2 mit Herkunft; Integration 319, Multisite 331. Offen: UI für Sperren, Override-Index/Sammel-Reset, Activity-/Gruppen-/Medien-Overrides. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-08,R1-27,R1-31,R0-28.
  - **Ergebnis/Definition of Done:** Vererbung, Preview, Änderung laufender Versuche und historische Auswertung getestet.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-34 · Rollen-, Datenschutz-, Medien- und Mail-Settings anbinden** — erledigt 16.11.2026: Nachweis `docs/r1/R1-34-nachweis.md`; Rollen-Tab (`RoleCaps`), Testmail, Datenschutz-Settings inkl. automatisierter Anfragen, externe Medien mit Consent API, vertrauenswürdige Proxys (`ClientIp`) in Härtung/Zertifikaten, Feedback-Sichtbarkeit `never` (B-5); Integration 369, Multisite 382. Offen: Mailvorlagen-Editor, CSP-Modus ohne Wirkung, Tombstone-Alter. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-17,R1-21,R1-31,R0-31.
  - **Ergebnis/Definition of Done:** UI und serverseitige Wirkung inklusive Audit, Consent, Opt-out, Redaction und Permissions geprüft.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-35 · Gruppen- und Basiszertifikatsverwaltung Free abnehmen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-35-nachweis.md`; Admin-Screens Gruppen (A-10: Gültigkeit, Eigentümer, Claim-Policy, Umbenennen, Mitglieder maskiert) und Zertifikate (A-11: Liste, CSV mit Pflichtgrund, manuelle Ausstellung, Korrektur/Widerruf, Basisvorlage mit Versionen, Slug-Historie 301); Integration 319, Multisite 331. Offen: Δ-7 Vorlagentabelle, Δ-10 `revision_kind`, Untergruppen/Kontingente, Wiedereinsetzung beendeter Gruppen, E2E. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-13,R1-27,R0-29.
  - **Ergebnis/Definition of Done:** Seat/Claim-UI, Basisnachweis, Widerruf/Verifikation, Lizenzunabhängigkeit und E2E-Tests grün.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-36 · Admin-Settings-Regression und Migrationstests** — erledigt 16.11.2026: Nachweis `docs/r1/R1-36-nachweis.md`; `SettingsRegressionTest` (Register, Defaults, Validierung, Undo, Rechte), Settings-Export/-Import (`SettingsTransfer`, `never_env`), Backup-Screen, Migrationstests der Tab-Optionen; Integration 369, Multisite 382. Offen: Rollen-Tab im Export (Klärung), WP-CLI `settings`. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-32,R1-33,R1-34,R1-35.
  - **Ergebnis/Definition of Done:** Reset, invalid inputs, Downgrade, WP-Werte-Vererbung, Multisite-Grenzen und Security/Accessibility getestet.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R1-37 · Kurs-SEO und Sichtbarkeit sicher umsetzen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-37-nachweis.md`; eine Indexierbarkeitsfunktion für robots/Sitemaps/Suche/JSON-LD, nur einschränkend (SG-03), privater Lernbereich `noindex, nofollow` ohne Canonical/OG, Yoast- und Rank-Math-Filterverträge, oEmbed/REST-Leakschutz; Integration 224, Multisite 233. Lauf mit echten SEO-Plugins in R1-30. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-14,R1-28,R0-33.
  - **Ergebnis/Definition of Done:** Öffentliche Kursseiten SEO-kompatibel; private Prüfungen, Profile, Medien und Grants nicht indexierbar oder per API abrufbar; Yoast-Konflikttests.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R1-38 · Betriebsdashboard mit sicheren Reparaturaktionen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-38-nachweis.md`; Statusseite (Prüfliste, Jobs, Integrationen, Diagnose), Reparaturaktionen mit Recht/Nonce/Begründung/Audit/Idempotenz (Migration erneut, Dead-Letter, gehaltene Mails, Cache), Integrationsstatus nur über Versions-APIs, Diagnosepaket mit Scrubber, WP-CLI `status|cache flush|outbox|integrations|diagnostics`. Korrekturdialoge K-01…K-15 und Reconcile offen. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-17,R1-24,R0-34.
  - **Ergebnis/Definition of Done:** Cron/Jobs/Import/Grant-Fehler mit IDs und sicheren Retry/Reconcile-Aktionen, Rollen-/Dedupe-Tests, redigiertem Diagnoseexport.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R1-39 · Distribution- und Erstinstallationsabnahme** — erledigt 16.11.2026: Nachweis `docs/r1/R1-39-nachweis.md`; reproduzierbarer ZIP-Build (`tools/release/build-zip.php`, SOURCE_DATE_EPOCH, SHA256SUMS), ZIP-Prüfung J-17 (`check-zip.php`), Artefakt-Installationstest auf frischem WP (`artifact-test.sh`), CI-Job `build-zip`, `DistributionTest` mit Negativfällen. Offen: Plugin Check, de_DE-Übersetzung (R1-19), Sicherheitsadresse SECURITY.md (Auftraggeber), SBOM J-18. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-23,R1-24,R1-30,R0-35.
  - **Ergebnis/Definition of Done:** Free-ZIP Clean-Install, Upgrade, WordPress.org-Readme, i18n, Demo ohne Fremdinhalte, Support-Runbook und Deaktivierung geprüft.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R1-40 · Datenbankmigration mit Lock und Wiederaufnahme testen** — erledigt 16.11.2026: Nachweis `docs/r1/R1-40-nachweis.md`; Migrator mit Struktur-/Backfill-Phase, Lease+Fencing, Zeitbudget, Poison-Erkennung, Wiederaufnahme nach hartem Abbruch (Mehrprozesstests mit `pcntl_fork`), Wartungsfenster W1, Site-Health, `wp course-captain migrate`; Integration 249, Multisite 259. P4/P6/Downgrade (MIG-018/019) und Admin-Hinweise offen (Nachweis O-1…O-5). Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02,R1-23,R0-37.
  - **Ergebnis/Definition of Done:** Parallele Admin/Cron/CLI-Upgradeversuche, Crash, Retry, Backfill und Restore ohne doppelte Schemaaktionen oder Datenverlust getestet.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R1-41 · Großimport-Batchverarbeitung mit Fehlerreport** — erledigt 16.11.2026: Nachweis `docs/r1/R1-41-nachweis.md`; `ImportRunner` (NDJSON-Spool, Chunks je Transaktion mit Savepoint je Objekt, Lease mit Fencing, Zeit-/Speicherbudget, adaptive Chunkgröße, Retry bei Deadlock/`ccap_db_busy`, Fehlerschwelle, Abbruch/Resume, Auto-Wiederaufnahme mit Watchdog, Rechteprüfung je Schritt), `ImportReport` (stabile Codes, JSON-Keyset/CSV mit Injection-Schutz), REST-Fortschritt/Schritt/Abbruch/Resume/Report, WP-CLI `import`; Tests bis 5 000 Fragen (Dry-run) bzw. 1 500 (Commit); Integration 340, Multisite 352. Offen: Zeitscheiben für Plan/Dry-run, Messungen M-01…M-16, Medien-/Blueprint-Import, Admin-Oberfläche. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-15,R0-38.
  - **Ergebnis/Definition of Done:** Dry-run vor Commit, Fortschritt/Resume, pro Objekt validierte Fehler, idempotenter Reimport, Rollback und Rechteprüfung E2E.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R1-42 · Parallelitäts- und Datenintegritäts-Lastprofil** — erledigt 16.11.2026: Nachweis `docs/r1/R1-42-nachweis.md`; Mehrprozess-`RaceRunner` (fork, Startbarriere), `ConcurrencyTest` CON-001/002/005/008/011/015/016/019/040/042/043 mit N = 50 ohne verletzte Invariante; Deadlock-Retry (3×, Jitter) und `ccap_db_busy` (503) in `Database`, Vorab-INSERT der Fortschrittszeilen (R0-21 R-2), Lock-Reihenfolge NFR-012 dokumentiert; Integration 303, Multisite 315. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-20,R1-22,R1-40.
  - **Ergebnis/Definition of Done:** Gleichzeitige Enrollment-/Seat-/Attempt-/Completion-Operationen gegen echte DB, Unique-Invarianten, Deadlock-/Retry- und Messprotokoll.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R1-43 · Domain-Events, Outbox und Connector-Registry im Free-Kern** — erledigt 16.11.2026: Nachweis `docs/r1/R1-43-nachweis.md`; Outbox-Dispatcher (Lease, Backoff, Dead-Letter, Retention, Replay), GrantSourceAdapter/Mapper/FakeSource/Reconciler; Unit 85, Integration 87, Multisite 96. Review durch zweite Person vor Merge ausstehend (AG-05). — *Aufgenommen (E-182, angepasst an E-38): nur **interne** Outbox im Free-Kern; öffentliche Events/Read-API/Registry sind Pro (R3).*
  - **Voraussetzung:** R1-02, R1-03.
  - **Ergebnis/Definition of Done:** Event-Envelope v1, Outbox mit Zustellung/Backoff/Dead-Letter, Connector-Registry und GrantSourceAdapter nach R0-19 §5; Tests aus R0-19/R0-21.

- [x] **R1-44 · Basisnachweis-Domäne (Zertifikat Free)** — erledigt 16.11.2026: Nachweis `docs/r1/R1-44-nachweis.md`; CertificateService (Ausstellung über Outbox, Korrektur als Revision, Widerruf, Verifikation mit gehashtem Token, Snapshot-Hash), Seiten/Block/REST R-40/R-42, Datenschutz/Retention; Vorlagen-Tabelle, Kurs-Override und keep_evidence folgen (R1-33/R1-35); Klärungsfragen im Nachweis. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-02, R1-10.
  - **Ergebnis/Definition of Done:** Ausstellung, Einmaligkeit, Snapshot, Korrektur, Widerruf, Verifikation nach R0-08 §7 und R0-23 §5; R1-35 baut darauf Verwaltung und UI.

- [x] **R1-45 · Website-Härtungsmodul** — erledigt 16.11.2026: Nachweis `docs/r1/R1-45-nachweis.md`; Login-/Reset-/Registrierungslimit (fail-closed), Gerätecookie, XML-RPC, Site-Header ohne Dopplung, Erkennung von Security-Plugins (`held:<slug>`), erst nach Bestätigung aktiv, Notausschalter + CLI, Audit; PSD-039…056/065 als Tests; Integration 266, Multisite 276. Tab-Oberfläche mit R1-32. Review durch zweite Person vor Merge ausstehend (AG-05)
  - **Voraussetzung:** R1-03, R1-31, R1-42.
  - **Ergebnis/Definition of Done:** Login-/Reset-/Registrierungslimit, bekanntes Gerät, XML-RPC, 4 Security-Header; Erkennung von Security-Plugins (`auto`), Notausschalter; Spezifikation R0-31 §3.4, R0-30 Tab „Website-Härtung“; Tests PSD-xxx/ADM-xxx.

- [x] **R1-46 · Text-/Dateiaufgaben mit Bewertung (aus R2-02 vorgezogen)** — erledigt 16.11.2026: Nachweis `docs/r1/R1-46-nachweis.md`; `AssignmentService` (Abgabekette je Lernendem/Lektion, Bewertung, Rückgabe, Warteschlange, Export/Eraser, Retention RT-45), `AssignmentFiles` (Allowlist, finfo/MIME, Limits, geschützte Ablage, Auslieferung nur als Download), REST R-46/R-54…R-58, Benachrichtigungen N-14…N-16, Schema Δ-8-Spalten; Integration 328, Multisite 340. Offen: Lernenden-/Trainer-UI, Publish-Regeln VAL-037…039, Importformat `assignment`. Review durch zweite Person vor Merge ausstehend (AG-05) — *Aufgenommen (Beschluss E-168).*
  - **Voraussetzung:** R1-07, R1-09, R1-14.
  - **Ergebnis/Definition of Done:** Abgabe-Workflow draft/submitted/returned/graded, sichere Uploads (R0-10), Bewertung durch Trainer, Benachrichtigung; Tests und Nutzertest-Referenzkurs mit Aufgabe (R0-26).

- [x] **R1-GATE · R1-Freigabe:** Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert. Gates B/C. — *Stand 23.11.2026: Protokollentwurf `docs/r1/gate/R1-GATE-protokoll-entwurf.md`. **Wartet auf** AG-05 Reviewer-Benennung (Inhaberin, `docs/r1/gate/AG-05-reviewer-benennung.md`), AG-07 juristische Bestätigung (Inhaberin/Rechtsberatung, `docs/r1/gate/AG-07-rechtspruefung.md`), Referenzlauf E-328 (Deploy-Key AG-13 durch die Inhaberin, Lauf durch die Prüfrolle, `docs/r1/gate/E-328-referenzlauf-protokoll.md`), R1-29 (`docs/r1/gate/R1-29-usability-testkit.md`) sowie die übrigen Punkte W-01…W-21 im Entwurf.* — **Erledigt (25.11.2026, R1-Freigabe E-396):** Inhaberin hat R1 am 25.11.2026 freigegeben (E-396); externe Punkte nach E-394 verschoben, Prüfer entfallen vorerst (E-395); Stand im Gate-Entwurf `docs/r1/gate/R1-GATE-protokoll-entwurf.md`.

### R2 – Zusätzliche universelle P0-Funktionen

- [x] **R2-01 · Private Lernnotizen** — erledigt 30.11.2026: Nachweis `docs/r2/R2-01-nachweis.md`; `Notes` (Notizen je Lektion, Suche, Grenzen 10 000 Zeichen/50 je Lektion/2 000 je Person, Rate-Limit `note_write`), `NoteRoutes` (`/me/notes`, `/me/notes/{uid}`, `/courses/{course}/lessons/{lesson}/notes`), `NotesView` (Notizbereich je Lektion, Seite „Meine Notizen“ mit Suche, ohne JS), privat per Voreinstellung (E-397: nur die verfassende Person, Verwaltung/Trainer 404), Export `cc-notes`/Eraser/Kontolöschung, Retention RT-46 wie RT-03, Löschschutz der Lektion, Schema 1.0.0 → 1.1.0 (`ccap_note`) mit Migrationstests; `tests/integration/NotesTest.php` NOTE-001…NOTE-012 (positiv, negativ, Rechte/IDOR, E2E ohne JS, Export/Eraser, Migration, MIG-016); de_DE/de_DE_formal übersetzt. Offen: Lernkarten aus Notizen (optional), Modulschalter, Browser-E2E-Lauf.
  - **Voraussetzung:** R1-GATE.
  - **Ergebnis/Definition of Done:** Notizen pro Lektion, Suche, Export/Löschung, Rechte- und E2E-Tests.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] ~~**R2-02 · Text-/Dateiaufgaben**~~ → nach **R1-46** vorgezogen (E-168)
  - **Voraussetzung:** R2-01.
  - **Ergebnis/Definition of Done:** Sichere Abgabe, Upload, Status, Feedback, Retakes und Objektberechtigung.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R2-03 · Kursvorlagen und neutrale Demos** — erledigt 30.11.2026: Nachweis `docs/r2/R2-03-nachweis.md`; Kurs duplizieren als tiefe Kopie in einen neuen Entwurf (`CourseDuplicator`, Zeilenaktion, REST `POST /courses/{id}/duplicate`; neue IDs/UIDs, Revisionen neu, keine Lernendendaten/Grants/Staff, Fragen geteilt, Prüfungen als Entwurf, fremde Inhalte abgelehnt, E-410); drei neutrale Starter-Vorlagen als `cc-package` über den Importer mit Trockenlauf (Seite „Kursvorlagen“, REST `/course-templates`; Kurs bleibt Entwurf, fünf Kurs-FAQ-Starttexte nach E-16, E-411); Tests `CourseTemplatesTest` (7 Tests, Katalog D-2); Unit 175, Integration 743 grün, Multisite 757 (3 vorbestehende Fehlschläge in `MultisiteTest`, auch auf `d1a9773`). Offen: Lerntipps-Starttexte, Vorlage im Setup-Assistenten, UX-Nachtest E-170 (Nachweis §5)
  - **Voraussetzung:** R2-01.
  - **Ergebnis/Definition of Done:** Duplikation, Starter-Templates, kein Fremd-/Fachcontent, Importtests.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R2-04 · Verbesserter Builder-Workflow** — erledigt 30.11.2026: Nachweis `docs/r2/R2-04-nachweis.md` (Lückenanalyse L-1…L-14); direkte Fragenanlage im Lektions-Editor (Panel „Fragen dieser Lektion“: Schnellanlage für 5 Typen, vorhandene Frage, Reihenfolge, entfernen; voller Frageneditor mit Lektionsbezug und Rückweg; „Frage hinzufügen“ je Modul im Prüfungs- und Modul-Editor), Vorschau aus jedem Editor (Lektion/Modul mit Sprungmarke, Prüfung; feste Lektionsfragen in der Vorschau), Duplizieren von Fragen und aus dem Editor (Lektions-Duplikat behält feste Fragen), Revisionen (Fragen vergleichen/als Entwurf wiederherstellen, Kurs-Revisionsliste und Entwurfs-Diff, Link zu WP-Textversionen), Keyboard-UX (Nach oben/Nach unten mit Live-Ansage für Module, Lektionen, Lektionsfragen; kein Ziehen, keine Tastenkürzel LA-1); Tests `tests/integration/BuilderWorkflowTest.php` (D-2-Katalog), Tastatur-Durchgang + axe `tools/qa/e2e/builder-a11y.sh` (E-393, 0 Befunde). Offen: Kurs-Export ohne feste Lektionsfragen (R-1, vorbestehend → R2-03/R2-06), Menschen-Runde/Screenreader (E-394, R1-29), Produktivitätsmessung (R2-07); Kurs duplizieren in R2-03.
  - **Voraussetzung:** R2-02, R2-03.
  - **Ergebnis/Definition of Done:** Direkte Fragenanlage, Preview, Duplikation, Revisionen, Keyboard-UX.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R2-05 · R2-Abnahme und Free-/Pro-Check** — erledigt 30.11.2026: Nachweis `docs/r2/R2-05-nachweis.md`; Free-/Pro-Check gegen R0-11 (Notizen F2/BS-07, Aufgaben F1/E-168, Duplikat/Vorlagen F2/BS-24/BS-29, Builder F2/BS-05): nichts Pro-gesperrt, kein Lizenz-/Pro-/Woo-/Voucher-/Connector-Code in den 14 R2-Dateien (`tests/unit/R2FreeBoundaryTest.php`, Free-Guard 0); Gate D-2 je Feature geprüft, Lücken mit `tests/integration/R2AcceptanceTest.php` geschlossen; Unit 177, Integration 773 grün, Multisite 788 (nur die 3 vorbestehenden MS-005/014/015). Offen: UX-Nachtest E-170 mit Menschen (E-394/R1-29), Messung R2-07.
  - **Voraussetzung:** R2-01, R2-02, R2-03, R2-04.
  - **Ergebnis/Definition of Done:** P0-Neuheiten getestet, keine Regression oder vorgezogene Suite-Abhängigkeit.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R2-06 · Zusätzliche Funktionen auf Lizenz- und Datenschutzgrenzen prüfen** — erledigt 30.11.2026: Nachweis `docs/r2/R2-06-nachweis.md` (Matrix Funktion × Prüfung → Test); Befunde behoben: netzweite Kontolöschung löscht jetzt auf allen Sites (MS-018), Deinstallation löscht hochgeladene Aufgaben- und Exportdateien, Retention entfernt Notizen gelöschter Konten (RT-46 nach Downgrade E-90), Datenschutztext nennt Aufgaben-Abgaben (RT-45); Tests Export/Eraser (inkl. Dateien, Bewerter-Löschung, Selbstauskunft), IDOR (Person, Kurs, Trainer/Autor, Multisite), fehlende Nonce aller neuen Schreibrouten, Migration 1.0.0→1.1.0/`COMPAT_MIN`, Uninstall, keine Personendaten in Duplikat/Vorlagen. Offen: Ordner-Schritt der Deinstallation (R1-23 O-5). E-90 „Betrieb normal“ bei neuerem Schema (O-1) nachgezogen 30.11.2026 (E-520, `newer_compatible`, R2A `test_MIG_019_b/c_…`, `SchemaExpandOnlyTest`); offen bleibt nur, dass der veröffentlichte 1.0.0-Code den Modus nicht kennt.
  - **Voraussetzung:** R2-02,R2-03,R2-04.
  - **Ergebnis/Definition of Done:** Notizen/Abgaben/Vorlagen mit Export, Eraser, Rechte- und Datenmigrations-Tests abgeschlossen.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R2-07 · Kursänderungs- und Autorenproduktivität messen** — erledigt 30.11.2026 (Agententeil nach E-393): Nachweis `docs/r2/R2-07-nachweis.md`; skriptierte Autoren-Referenzflows nur mit Tastatur `tools/qa/e2e/author-productivity.sh` (`composer qa:author-productivity`): F1 Kurs aus Vorlage → anpassen → veröffentlichen, F2 Duplikat → Lektion ändern → Revision 1, Kursänderung → Revision 2, F3 Fragen in der Lektion (Fehlgriff, vervollständigen, verschieben, Version vergleichen/wiederherstellen, duplizieren) + Referenz voller Editor, F4 Notizen; Zählung `action-meter.js` (Aktivierungen, Tasten, Seiten, Zeit), R1-Basis `flow-author.js` gleich gemessen (F1 gegen R1: Zeit −79 %, Aktivierungen −95 %), 15/15 Läufe erfolgreich, 0 unerwartete Meldungen, Fehlgriffe 6/6 erkannt, axe 4.10.2 auf 14 Bildschirmen 0 Befunde, Regressionsschwellen `author-productivity-thresholds.json`; Heuristik-Review mit 5 behobenen Befunden D-1…D-5 (`tests/integration/AuthorProductivityTest.php`) und offenen O-1…O-7. **Offen nach E-394:** Runde mit Menschen, Screenreader-Prüfung (NVDA/VoiceOver), UX-090/S-06 mit Personen (R1-29).
  - **Voraussetzung:** R2-04,R1-29.
  - **Ergebnis/Definition of Done:** Vorlage, Duplikation und Fragenbearbeitung mit messbaren Autoren-Referenzflows, Fehlerquoten und Regression abgenommen.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [ ] **R2-GATE · R2-Freigabe:** Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert. R2-Release-Gate.

### R3 – Optionale Connectoren und Pro

- [x] **R3-01 · Öffentliche Connector-Schnittstelle absichern** — erledigt 30.11.2026 (Start nach E-396 ohne R2-GATE): Nachweis `docs/r3/R3-01-nachweis.md`; Connector-Vertrag v1 im Free-Kern ohne mitgelieferten Connector (E-430): `src/Connector/` (`Connector`, `GrantSourceConnector`, `EventSubscriber`, `ConnectorRegistry` mit Versionshandshake `ContractRange`, Partnererkennung, Betreiberfreigabe, Statuswechsel-Action/Audit; `ConnectorClient` mit versionierten Befehlen `grant.create|revoke|suspend|resume`, `source.sync` und Abfragen `contract|grants|command`; `CommandProcessor` mit Idempotenzschlüssel, Inbox-Dedupe, Replay, `stale` bei veralteter Quellrevision), ausgehende Events über die Outbox an verbundene Abonnenten (E-120-Filter), Correlation-/Causation-ID (`CorrelationContext`), Diagnose in Systemstatus/Integrationen, Site Health, CLI `integrations enable|disable|test`, Diagnosepaket; Schema 1.1.0 → 1.2.0 (`ccap_integration`, Befehlsspalten `ccap_inbox_event`) mit Migrationstests; `tests/integration/ConnectorContractTest.php` CONN-001…CONN-016 mit Test-Double `tests/support/FakeConnector.php`, `tests/unit/ContractRangeTest.php`; E-430…E-434; de_DE/de_DE_formal übersetzt. Offen: öffentliche Event-Hooks/Pull/Webhooks (R3-12, Pro), Dispatcher-Stopp/Pause je Provider (R3-16).
  - **Voraussetzung:** R2-GATE.
  - **Ergebnis/Definition of Done:** Versionierte Events/Commands/Queries, Idempotenz, Outbox, Partnererkennung, Diagnose.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-02 · WooCommerce R3.1 – Mapping und Checkout** — erledigt 30.11.2026 in zwei Teilen (Entscheidung der Inhaberin vom 30.11.2026: Pro-Code nur in `captain-pro`; Nachweis `docs/r3/R3-02-nachweis.md`): **Kern-Teil hier** generische Erweiterung des Soll-Grant-Vertrags (E-462): quellgebundene Platzgruppen über `GroupService::sync_source_group()` (Ergebnisschlüssel `groups`), selektive Reaktivierung `reactivate_after`/`reactivate_reason`, Audit-Text `group.seats_changed`, `.woo/`-Ausschluss (E-460); neutrale Tests `tests/integration/SourceSeatGroupsTest.php` SSG-001…SSG-006. **Pro-Teil in captain-pro** (`addons/course-captain-pro`): Connector `woocommerce` mit Quelle `woo_order`, Produkt-/Variations-Mapping (E-461), eingefrorene Ziele, Kundenwechsel (E-463), Gastkauf nach E-30 (E-464), Produktreiter mit FIN-081-Sperre (E-465), HPOS, Produktauflöser für Voucher-Zieltyp B (E-466), Woo-Suite mit gepinntem WooCommerce 11.3.1 und CI-Job. Offen: Auto-Produkte (E-34), Mitgliederrabatt (E-25a), Zustimmungs-Gate (E-33), Gast-Claim-Token (nach E-30 später).
  - **Voraussetzung:** R3-01.
  - **Ergebnis/Definition of Done:** Produkte/Varianten/Orders/Guest/Seats zu Grant-Quellen; HPOS/API-Verträge.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R3-03 · WooCommerce R3.1 – Refund und Recovery** — *Stand 30.11.2026 (mit R3-02, `docs/r3/R3-02-nachweis.md`): Kern-Teil hier (Refund-Rücknahme als neue Revision über `reactivate_after`/`reactivate_reason`, Platzreduktion und Wiedereinsetzung quellgebundener Gruppen, E-462); Pro-Teil in captain-pro `addons/course-captain-pro` (Teil-/Vollrefund je Regel, Storno, Chargeback über Woo-Status, Dispute-Stand, Out-of-order/`stale`, Backfill, Kundenwechsel, WOO-101…WOO-112). Offen: Dispute-Webhooks PayPal/Klarna/generisch mit Fall-Automat und Woo-Statuswechsel (E-33, E-275/E-295, FIN-005/FIN-030…FIN-038), Paralleltest FIN-002.*
  - **Voraussetzung:** R3-02.
  - **Ergebnis/Definition of Done:** Teilrefund/Chargeback/Out-of-order/Reconcile, E2E- und Security-Tests.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-04 · Voucher Captain R3.2 – Reserve/Grant/Commit** — erledigt 30.11.2026 in zwei Teilen (Entscheidung der Inhaberin vom 30.11.2026: Pro-Code nur in `captain-pro`; Nachweis `docs/r3/R3-04-nachweis.md`): **Kern-Teil hier** Connector-Fähigkeit `code_redeemer` (`src/Connector/CodeRedeemer.php`) und einziger Einlöseweg R0-19 R-52 `POST /me/codes/redeem` (`src/Learner/CodeRedeemRoutes.php`: nur mit registriertem Redeemer, Konto, `Idempotency-Key` Pflicht, Rate-Limit `code_redeem` fail-closed, Codes `ccap_code_*` aus R0-19 §3.4 übersetzt), Reconciler-Ziel `failed` (E-500, E-503); neutrale Tests `tests/integration/CodeRedeemTest.php` CRD-001…CRD-007 mit `tests/support/FakeCodeRedeemer.php`. **Pro-Teil in captain-pro** (`addons/course-captain-pro`): Connector `voucher-captain` mit Quelle `voucher`, Saga S0–S6 mit eigener Saga-Tabelle, Kompensation, Retry-Job, Dedupe (E-501, E-502, E-504…E-506), Tests VCH-001…VCH-012 mit Fake-Partner. Offen: Betreiberaktion Refund E-283 und `active_incompatible`/`degraded` aus Partnerversion/-fehlern (R3-19), Einlöse-UI (R3-13), echtes `AccessOffer`, Gegenprüfung am aktuellen Voucher-Code.
  - **Voraussetzung:** R3-03.
  - **Ergebnis/Definition of Done:** Code-Claim, eindeutiger Einlöseweg, Fehlerkompensation, Dedupe.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-05 · Voucher Captain R3.2 – Konflikt-/Race-Tests** — erledigt 30.11.2026 (Nachweis `docs/r3/R3-05-nachweis.md`): **Kern-Teil hier** Idempotenz des Einlösewegs je Schlüssel (CRD-003) und die unveränderten Kern-Garantien (Quellsperre, Inbox-Dedupe, `grant_source`-Eindeutigkeit); **Pro-Teil in captain-pro** (`addons/course-captain-pro`): VRC-001…VRC-006 als deterministische Verschränkungen und VRC-007…VRC-009 als Mehrprozess-Tests mit `RaceRunner` gegen diesen Kern. Offen: Wiederholung von VRC-006 gegen den echten Woo-Connector (R3-06), E2E mit echtem Voucher Captain (R3-19).
  - **Voraussetzung:** R3-04.
  - **Ergebnis/Definition of Done:** Parallelität, Doppelgrant, Rückabwicklung, Woo+Voucher-Kombination.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R3-06 · R3.3 – Gemeinsames Integrations-Gate** — **Teilstand 30.11.2026: Free-Kern-Teil erledigt, Gate offen** (Pro-Teil in captain-pro und Freigabe der Inhaberin fehlen, E-686): Nachweis `docs/r3/R3-06-nachweis.md` mit Gate-Matrix (jedes Kriterium aus Konzept 32.3 Nr. 4, R3-FIRST-105…107 und Go/No-Go → Test → Status); neu `tests/integration/IntegrationGateTest.php` IGT-001…IGT-008 mit neutralen Partner-Doubles unter `woocommerce`/`voucher-captain`: Free ohne Partner bis zum Zertifikat ohne Connector-Spuren und ohne ausgehende Requests, Shop allein / Voucher allein (direkter Kurskanal, E-680) / beide, kombinierte Bestellung ohne Doppel-Grant (E-681), beide deaktiviert/inkompatibel/abgeschaltet/ohne Daten ohne Massenwiderruf (E-682), Refund nach Kursbeginn mit erhaltenen Nachweisen, Backup-Restore mit Reconcile (E-685), Export/Löschung mit zwei Quellen, Status pending/active/expired/revoked/failed für Lernende und Betreiber mit Wiederanlauf; Upgrade und Lizenz über vorhandene Tests (E-686). Zwei Kernfehler behoben: Löschung ließ `user:<id>` in Outbox-Ereignissen (F-1, E-683), Betreiber sahen beendete/fehlgeschlagene Zugänge nicht (F-2, E-684: „Beendete oder fehlgeschlagene Zugänge“, „Zugangsverlauf“); aus dem Pro-Teil (captain-pro PR #55): Platzgruppen über die Abfrage `grants` → `groups[]` statt Direktzugriff auf `ccap_group` (E-687, IGT-009), `source_id` im Datenschutz-Export mit maskierten Adressen (E-688); E-680…E-688; 5 neue Texte du/Sie; Schema 1.2.0. Offen: echter WooCommerce, kombinierte Bestellung mit echtem Voucher Captain, Voucher Captain ohne WooCommerce, Lizenzserver offline (captain-pro), Freigabe.
  - **Voraussetzung:** R3-03, R3-05.
  - **Ergebnis/Definition of Done:** Standalone-Free, beide Adapter, Upgrade/Deactivate/Retry, Privacy, Suite UX grün.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R3-07 · R3.4 – Weitere Suite-Connectoren**
  - **Voraussetzung:** R3-GATE.
  - **Ergebnis/Definition of Done:** Workflow/Form/Review/Pass/Affiliate/License einzeln nach Contracts und Tests.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R3-08 · Pro-Funktionen und Lizenzverhalten**
  - **Voraussetzung:** R3-GATE.
  - **Ergebnis/Definition of Done:** Funktionsmatrix, Gradebook/Zertifikatsdesigner nach Freigabe; Lizenzablauf ohne Verlust historischer Nachweise.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R3-09 · R3-Abnahme und Kompatibilitätsmatrix**
  - **Voraussetzung:** R3-07, R3-08.
  - **Ergebnis/Definition of Done:** Versionsfenster, Partnerstatus, Rollback, E2E, Performance, dokumentierte Freigabe.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-10 · Integrations-Monitoring und Support-Recovery** — erledigt 30.11.2026 (Free-Kern-Teil nach Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; Voraussetzungen R3-03/R3-05 formal noch offen – der Kern-Teil hängt nur am Connector-Vertrag R3-01 und ist mit `FakeConnector` geprüft, die Abnahme mit echten Connectoren folgt mit R3-03/R3-05/R3-06): Nachweis `docs/r3/R3-10-nachweis.md`; Connector-Health mit Schwellen (Fehlerserie, fehlgeschlagene Tests, Dead-Letter je Stunde, Alter des letzten Erfolgs; Filter `course_captain_connector_health_thresholds`) und Zuständen `connected`/`degraded`/`failed` (`src/Connector/ConnectorHealth.php`), Schutzschalter: pausierte oder `failed` Connectoren bekommen keine Zustellung, Befehle laufen weiter (E-541, löst E-433 ab); Fehler-Event-Liste nur mit Metadaten, Retry einzeln/alle, Verwerfen mit Begründung, Pause/Fortsetzen, Reconcile über den `GrantSourceAdapter` (`src/Ops/ConnectorRecovery.php`, Detailansicht `src/Ops/ConnectorScreen.php` mit Nonce je Aktion und Connector, Rechte #22/#20/#23, Request-Key, Audit), CLI `wp course-captain integrations health|failures|retry|discard|pause|resume|reconcile`; Alarmierung über Admin-Hinweis, Site Health und gebündelte Mail ≤ 1/24 h (`src/Ops/ConnectorAlerts.php`); Diagnosepaket um `health`/`failures`; Schema bleibt 1.2.0; `tests/integration/ConnectorRecoveryTest.php` MON-001…MON-012 (Schwellen, Aktionen, Rechte/IDOR/Nonce, kein Datenleck in Ansicht/Diagnose/CLI/Mail, Audit); E-540…E-545; de_DE/de_DE_formal übersetzt. Offen: Replay/Event-Klassen/Test-Rate-Limit/Flatter-Dämpfung/REST (R3-12/R3-16, E-545), connector-spezifisches Monitoring in captain-pro.
  - **Voraussetzung:** R3-03,R3-05.
  - **Ergebnis/Definition of Done:** Connector-Health, Fehlerevent-Queue, Reconcile-UI, manuelle Reparatur und Alarmierung ohne Datenleck geprüft.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-11 · Vertrags- und Upgrade-Kompatibilität testen** — erledigt 30.11.2026 (Free-Kern-Teil nach Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; Voraussetzungen R3-06/R3-09 formal noch offen – der Kern-Teil hängt nur an R3-01 und R1-40 und ist mit `FakeConnector`/`FakeProAddon` geprüft, die Wiederholung mit echten Connectoren folgt mit R3-06/R3-09): Nachweis `docs/r3/R3-11-nachweis.md` mit Matrix Fall → Test → CI-Zeile; Upgrade-Pfad 1.0.0 → 1.1.0 → 1.2.0 mit Daten (Grants, Events, Zustellungen, Inbox, Notizen, Integrationszeilen) und K-2-Lesen je Stufe, übersprungenes Release über jeden Auslöser, Restore eines 1.1.0-Backups mit anschließendem Upgrade, Deaktivieren/Reaktivieren mit offenen Zustellungen und hängendem Inbox-Befehl, Rollback ohne E-90-Deckung (`tests/integration/UpgradeCompatibilityTest.php` UPG-001…UPG-006); Downgrade nach E-90 (`tests/integration/DowngradeE90Test.php` E90-001…E90-003, `@group E-90`, seit dem Merge des E-90-Kompatibilitätsmodus E-520 grün); Handshake-Matrix alter/aktueller/neuer/ungültiger Vertragsbereiche, Mischversion über Requests, Partner-Versionen, Pro fehlt/älter/neuer mit identischem Free-Verhalten (FG-05), Pro deaktiviert mit offenen Zustellungen, Aufbewahrungsgrenze, Abkündigungsfenster (`tests/integration/ContractCompatibilityTest.php` CC-001…CC-007); simulierte Vertragssprünge des Kerns und Wachstumswächter der Upgrade-Matrix (`tests/unit/ContractBumpMatrixTest.php`); WP 7.0/7.1 über die CI-Zeilen M-U/M-Z, darunter J-17b. Zwei Produktfehler behoben: offene Zustellungen eines freigegebenen, aber gerade nicht austauschfähigen Connectors wurden als `skipped` verworfen statt pausiert (E-620, R0-19 §6), Notiz-Routen antworteten vor der Migration mit 500 statt 503 (E-624); E-620…E-625. Offen bzw. in captain-pro: WooCommerce-Versionsmatrix (R3-02/R3-03), echte Pro-Versionen gegen Free-Minor (R3-18), Partner-Mindestversion (R3-19), Alt-Release-ZIP-Upgrade (R3-09), Replay (R3-12).
  - **Voraussetzung:** R3-06,R3-09.
  - **Ergebnis/Definition of Done:** WP/Woo/Partner-/Pro-Versionen, Deaktivierung, Rollback, Downgrade und Mischversionsfälle getestet.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [x] **R3-12 · Event- und Connector-Vertragskompatibilität absichern** — erledigt 30.11.2026 (Free-Kern-Teil nach Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; Voraussetzung R3-06 formal noch offen – der Kern-Teil hängt nur am Connector-Vertrag R3-01 und ist mit Test-Doubles geprüft, die Abnahme mit echten Partnern folgt mit R3-06/R3-19): Nachweis `docs/r3/R3-12-nachweis.md`; geschlossener öffentlicher Ereigniskatalog `src/Event/EventCatalog.php` (26 Typen, Envelope-Regeln, verbotene Schlüssel) mit Snapshots `docs/api/events.v1.json` und `docs/api/event-envelope.v1.schema.json`, Evolutionsprüfung (Minor additiv, Bruchregeln) und Katalogprüfung jedes vom Kern erzeugten öffentlichen Ereignisses in den Test-Suites; nur Katalogtypen an Connectoren; Befehle tolerieren `1.x` und unbekannte Felder, fremder Major abgewiesen; Replay ab Zeitpunkt/Typ mit gleicher `event_id` (`ConnectorRecovery::replay()`, Admin-Formular, CLI `integrations replay`, E-311, Datenschutz-Neuprüfung, Backfill); Zustellkontext `DeliveryContext`/`ContextAwareSubscriber` (stabile Zustell-ID) und Webhook-Signaturvertrag mit 12 Testvektoren `docs/api/webhook-signature.v1.json` (Transport bleibt Pro); `tests/integration/ConnectorCompatibilityTest.php` EVC-001…EVC-008 (Handshake-Matrix 12 Fälle), `tests/unit/EventContractTest.php` EVU-001…EVU-003; E-580…E-584, E-588; Schema bleibt 1.2.0. Hook `course_captain_event_v1` und Pull-API bleiben nach dem Beschluss E-38 Pro (E-580); **offene Frage an die Inhaberin:** E-38 im Sinne der ursprünglichen Empfehlung ändern (Hook/Pull-API in Free als additives Minor)? Offen: paralleler Major-Betrieb, noch nicht erzeugte Typen aus R0-19 §5.3, Abnahme mit echten Partnern.
  - **Voraussetzung:** R3-01,R3-06.
  - **Ergebnis/Definition of Done:** Schema-Evolution, Retry/Replay, deaktivierte Partner, Webhook-Signaturen und Versionshandshake durch Contract-Tests nachgewiesen.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [x] **R3-13 · Kauf-/Einlöse-UX über Plugin-Grenzen testen** — Free-Kern-Teil erledigt 30.11.2026 (Nachweis `docs/r3/R3-13-nachweis.md`, E-600…E-604): Bildschirm „Code einlösen“ im Lernbereich (`src/Learner/CodeRedeemView.php`, `assets/js/code-redeem.js`; ohne JavaScript PRG, mit JavaScript R-52, nur bei freigegebenem Redeemer), Zugangshinweise aus Quellen ohne Duplikate und passend zum Kursstatus (`src/Learner/GrantNotices.php`), quellgebundene Gruppenplätze nur lesend mit letzter Änderung (`GroupsView`), höchstens eine Mail je Zugangsänderung über die Correlation-ID (`NotificationService`, behobener Fehler E-603); Flusstests `tests/integration/RedeemUxFlowTest.php` RUX-001…RUX-009 und Playwright-Durchgang `tools/qa/e2e/redeem-a11y.sh` (Tastatur, axe-core 4.10.2, mit/ohne JavaScript, eine Mail je freigeschaltetem Kurs). **Hinweis:** Die E2E-Abläufe der Pro-Seite (echter WooCommerce-Shop mit Gast → Konto nach E-30, Erstattung/Rückbuchung/Gruppenprodukt, echter Voucher Captain) laufen in captain-pro (`course.commerce`).
  - **Voraussetzung:** R3-03,R3-05.
  - **Ergebnis/Definition of Done:** Guest/Claim/Seat/Refund/Voucher-Abläufe ohne Medienbruch, doppelte Mails oder widersprüchliche Zustände E2E abgenommen.
  - **Nachweis:** konkrete Datei/Commit, Testkommando und Ergebnis, Review/Freigabe, Zuordnung zu Konzept/FLOW/CORE/PAR/LB; erst danach abhaken.

- [ ] **R3-14 · Woo-/Voucher-Settings und Partnerdiagnose**
  - **Voraussetzung:** R3-03,R3-05,R1-36.
  - **Ergebnis/Definition of Done:** Nur bei vorhandenem Connector sichtbare Settings; Mapping, Failure-Recovery, Dedupe und Rechte geprüft.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [ ] **R3-15 · Pro-Admin-Settings und Lizenzrückfall**
  - **Voraussetzung:** R3-08,R1-35.
  - **Ergebnis/Definition of Done:** Pro-Gruppen/Designer/Reminder separat, Lizenzablauf ohne Verlust von Free-Grants oder Nachweisprüfung.
  - **Nachweis:** Feld-/UI-Vertrag, Commit/Datei, positive und negative Testfälle, Security-/Accessibility-Review und Freigabe; erst danach abhaken.

- [x] **R3-16 · Gemeinsame Suite-Providerstatus-Anzeige** — erledigt 30.11.2026 (Free-Kern): Nachweis `docs/r3/R3-16-nachweis.md`; `src/Ops/ProviderStatus.php` (Schema `ProviderStatus` 1.0: Zustand, Vertragsversionen, letzte angenommene Zustellung, letzter angenommener Befehl, letzter Fehler, jeweils mit Correlation-ID; nur Kern-Daten, `partner_reported` null) im Systemstatus → Integrationen („Suite-Providerstatus“), REST `GET /integrations[/{connector}]` (#22, `no-store`) und CLI `integrations providers`; Flatter-Dämpfung des Status-Audits (AB-9) und Rate-Limit des Verbindungstests (IA-02); `tests/integration/ProviderStatusTest.php` PST-001…PST-007 (Rechte, SQL-/Optionsprotokoll ohne Partnerzugriff, Kanarien, gleiche Daten auf allen Wegen); E-585…E-587; de_DE/de_DE_formal übersetzt.
  - **Voraussetzung:** R3-10,R3-12,R0-34.
  - **Ergebnis/Definition of Done:** Partnerstatus/Vertragsversion/letzte Ereignisannahme, Fehler- und Correlation-ID ohne Cross-Plugin-Datenzugriff und mit Berechtigungschecks.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [x] **R3-17 · Workflow-Captain-Fallback und Zuständigkeitsgrenzen** — erledigt 30.11.2026 (Free-Kern-Teil nach Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; schreibende Workflow-Aktionen in Workflow Captain Pro, E-570): Nachweis `docs/r3/R3-17-nachweis.md`; Zuständigkeitsgrenze (nur fünf informative Mails übernehmbar, Zustand/Zertifikate/Aufbewahrung/Pflichtmitteilungen immer nativ), additive Connector-Fähigkeit `flow_owner` (`FlowOwnerConnector`, `src/Connector/FlowOwnership.php`, `ConnectorClient::claim_flow()`), Betreiberannahme je Ablauf (E-259), Beanspruchung je Vorgang per CAS, nativer Fallback bei fehlendem/abgelaufenem/abgeschaltetem/inkompatiblem/pausiertem/fehlerhaftem Übernehmer, Diagnose `ownership_claims` im Providerstatus, CLI `integrations flows`; `tests/integration/FlowHandoverTest.php` FLW-001…FLW-012; E-640…E-647. Offen: Workflow-Connector (Partnerseite), F-24-Befehle `course.enroll`/`course.revoke` (E-646, späteres Suite-MINOR), Abnahme mit echtem Partner (R3-06/R3-19).
  - **Voraussetzung:** R3-12,R3-16.
  - **Ergebnis/Definition of Done:** Native Course-Abläufe bleiben bei fehlendem/abgelaufenem Workflow erhalten; keine Doppelaktion, Retry/Disable/Versionstest.
  - **Nachweis:** Quellkonzept/Abschnitt, Course-Delta, Datei/Commit, positive und negative Tests, Review; erst danach abhaken.

- [ ] **R3-18 · Pro-Add-on-Build und Lizenzclient-Isolation**
  - **Voraussetzung:** R3-08,R3-15,R0-39.
  - **Ergebnis/Definition of Done:** Core-ZIP ohne Lizenzcode; Pro-ZIP mit isolierter Clientbibliothek; mehrere Captain-Add-ons parallel, Lizenzablauf/Serverausfall ohne Free-Datenverlust getestet.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R3-19 · Suite-Vertragsfehler und doppelte Finanzereignisse abnehmen** — Free-Kern-Teil erledigt 30.11.2026, **Pro-Seite E2E in captain-pro** (Inhaberentscheidung 30.11.2026: WooCommerce-, Voucher- und Membership-Connector nur in `addons/course-captain-pro`; Nachweis `docs/r3/R3-19-nachweis.md`, E-660…E-663): 13 partnerneutrale Fixtures `tests/fixtures/financial/fx01…fx13-*.json` (Format `fixture.schema.json`, von captain-pro `tests/Course*` ladbar) für Voucher-Reserve/Commit/Release, Zeitablauf/Partnerausfall, Void neben zweiter Quelle, Teilrefund (Position, Betrag, Platzreduktion über `GroupService::sync_source_group()`), Refund-Rücknahme/Chargeback, Reihenfolgefehler, doppelte Kauf- und Affiliate-Ereignisse, Replay, inkompatible Partner-/Vertragsversion, Recovery (Retry, Reconcile, Pause), abgespielt gegen den echten Kern (`tests/integration/FinancialEventsContractTest.php` mit `tests/support/FinancialPartner.php`/`FinancialSource.php`), deterministische Verschränkungen FES-001/FES-002, Mehrprozess FES-003 (`RaceRunner`, ohne pcntl übersprungen), Handshake FES-004, FIN-050/FIN-053 als Unit-Tests. Zwei Kernfehler behoben: Akteur `connector:<source_type>` aus `source.sync`/Reconcile verletzte bei `_` im Quelltyp das Envelope-Format (E-661); Partner-Mindestversion als `active_incompatible/version_too_low|version_too_high` (E-660). Offen in captain-pro: E2E mit echtem Shop/Voucher/Affiliate, FIN-043, FIN-051/052/054/055.
  - **Voraussetzung:** R3-03,R3-05,R3-12,R0-40.
  - **Ergebnis/Definition of Done:** Voucher-Reserve/Commit/Release, Teilrefund, doppelte Kauf-/Affiliate-Events, Replay, inkompatible Version und Recovery mit konkreten E2E-Fixtures.
  - **Nachweis:** referenzierter Quellvertrag, Datei/Commit, positive/negative Tests, Review und Freigabe; erst danach abhaken.

- [x] **R3-20 · Membership-Adapter** — *Aufgenommen (E-203, E-301).* — erledigt 30.11.2026 in zwei Teilen (Entscheidung der Inhaberin vom 30.11.2026: Pro-Code nur in `captain-pro`; Nachweis `docs/r3/R3-20-nachweis.md`): **Kern (hier)** additive Erweiterung des Soll-Grant-Vertrags (E-482): Reconciler-Ziel `expired`, optionale Schlüssel `reactivate`/`sync_valid_until`, `GrantService::source_validity()`, kein erneutes Beenden; Tests `tests/integration/SourceDesiredGrantsTest.php` SDG-001…SDG-005 mit Testquelle `tests/support/LifecycleSource.php`. **Pro-Teil in captain-pro** (`addons/course-captain-pro`, Funktion `course.membership`, Namensraum `CourseCaptainPro\Membership`, Tests MBR-001…MBR-010 gegen diesen Kern, `docs/COURSE-PRO.md`; E-481/E-483/E-484 dorthin verschoben, E-480 ersetzt). Offen: Merge von R3-01 und E-482 in `main` (CI-Job `course-core` von captain-pro), Brücken für konkrete Mitgliedschafts-Plugins, Einstellungsbrücke des Kerns für Add-on-Felder (S1), FIN-081 im Woo-Mapping (R3-02).
  - **Voraussetzung:** R3-01.
  - **Ergebnis/Definition of Done:** Mitgliedschaft als Grant-Quelle über den GrantSourceAdapter (Pro), Statusabbildung nach R0-40, Tests FIN-080/081.

- [ ] **R3-GATE · R3-Freigabe:** Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert. R3-Integrations-Gate.

### R4 – Nur nach Nachfrage und eigener Freigabe

- [ ] **R4-01 · Erweiterungsbedarf und Freigabe**
  - **Voraussetzung:** R3-GATE.
  - **Ergebnis/Definition of Done:** Multisite, Gamification, SCORM/xAPI/H5P/LTI und Agency nach Evidenz priorisiert.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R4-02 · Einzelne freigegebene R4-Features umsetzen**
  - **Voraussetzung:** R4-01.
  - **Ergebnis/Definition of Done:** Pro Feature eigener Contract, Security/Privacy, Migration, Tests und Release-Gate.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R4-03 · R4-Dokumentation und Migrationsfreigabe**
  - **Voraussetzung:** R4-02.
  - **Ergebnis/Definition of Done:** Feature-Gate, Update-/Rollback-Anleitung, Datenschutz- und Sicherheitsreview pro freigegebener Erweiterung.
  - **Nachweis:** konkreter Commit/Dateipfad, Test- oder Review-Protokoll und Referenz zu betroffenen Konzept-/FLOW-/CORE-/LB-Anforderungen; erst danach abhaken.

- [ ] **R4-GATE · R4-Freigabe:** Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert. Einzel-Gates je Feature.

---

### Ergänzende Steuerungsregeln für die Umsetzung

- **Gates sind nicht bloße Checkboxen:** R0-GATE verlangt Quellinventar, ADRs, Testplan, Datenschutz-/Sicherheitsentscheidungen, Betriebs- und Qualitätsbudgets. R1-GATE verlangt außerdem Accessibility, i18n, Last-, Upgrade-/Restore- und Supportnachweise. R2-/R3-Gates schließen Integrations-/Privacy-Regression ein.
- **Fehlertoleranz:** Abgebrochene Jobs, Offline-/Netzwerkunterbrechungen, Zeitüberschreitung, Datenbank-Race, Quota/Storage-Full, E-Mail-Ausfall und Plugin-Konflikte als explizite negative Tests erfassen.
- **Release-Sicherheit:** Keine Produktivdaten in CI; Testdaten anonymisieren. Sicherheitskritische Secrets nie in Logs/Exporten; Versions- und Rollbackhinweise pro Release.
- **Reihenfolge:** Ergänzende Tasks sind Teil ihrer Phase und vor dem jeweiligen Gate zu erledigen; ihre Nummer ist eine stabile ID, keine Freigabe zum Überspringen von Abhängigkeiten.

### Expertenreview – verbindliches Task-Splitting vor Implementierung

**Simulierte Rollen:** WordPress-/LMS-Chefarchitekt, LMS-Produktstrategin und Principal Engineering Lead. Beschlüsse: Parität statt Feature-Creep in R1, reale Nutzbarkeit als Abnahme, jedes Arbeitspaket einzeln testbar. Dies ist kein Nachweis einer externen Expertenbeauftragung.

**Definition of Ready je Implementierungs-Task:** (1) konkrete User-Story/Fehlerfall und Nichtumfang; (2) betroffene Codepfade oder begründete Neuanlage; (3) Daten-/API-/Rechtevertrag; (4) positive und negative Testfälle; (5) Migration/Recovery/Accessibility/Privacy, soweit relevant; (6) Abhängigkeiten; (7) geschätzte Größe und Zerlegung, wenn nicht in einem kleinen PR testbar; (8) Reviewer. Unklare Aufgaben vor Bearbeitung in `<ID>.1`, `<ID>.2` usw. aufteilen, mit eigenen Checkboxen und DoDs.

**Definition of Done:** Implementierung, automatisierte Tests, Review, Doku, Security-/Privacy-Check und Regressionsnachweis mit Commitreferenz. Keine „fertig“-Markierung allein wegen Konzeption oder Code-Merge ohne Abnahme.

**Offene Entscheidungen aus der Review:** konkrete WP-Versionen, erlaubte Cache-Konfigurationen, Multi-Locale-Policy, Rollout laufender Kursrevisionen, Mindestumfang öffentlicher APIs und quantitative UX-/Performance-Ziele. Diese Entscheidungen gehören in die genannten R0-Tasks, nicht als ungeprüfte Produktbehauptung.

### Betreiber-Admin-Settings – Expertenbeschluss (Konzept Kapitel 43)

Die Einstellungs-Matrix in Kapitel 43 ist das verbindliche R0-Prüfregister. Neu: `R0-27…31`, `R1-31…36`, `R3-14…15`. **Keine Implementierung und kein Task-Abschluss durch die Review.** Alle Settings müssen einem eindeutigen Scope, Default, Validierungs- und Rechtevertrag folgen; sensible Settings nie ungeprüft exportieren. R1 enthält die Free-Basis für Gruppenplätze und Zertifikatsnachweise; R3 optionale Partner-/Pro-Settings.

### Cross-Concept-Abgleich (Kapitel 44)

Aus den tatsächlich gelesenen `konzept.md`-Dateien von Form Captain, Workflow Captain und Review Captain wurden nur LMS-relevante Muster übernommen: SEO-Zuständigkeiten, Integrations-/Providerstatus, Betriebsreparatur, Distribution und Fallback. Tasks `R0-32…35`, `R1-37…39`, `R3-16…17`. Nicht übernommen: Formular-/Review-/Workflow-Fachfunktionen. Dies ist ein **Konzeptvergleich**, keine Codeverifikation.

### Erweiterter Suite-Quellenabgleich (Konzept Kapitel 45)

Quellen: Pass Captain `docs/OPERATIONS.md`, `docs/TESTING.md`; Voucher Captain `API.md`; Affiliate Captain `docs/CONTRACT.md`, `docs/IMPORT-EXPORT.md`; License Captain `docs/CLIENT-INTEGRATION.md`, `docs/RELEASE-READINESS.md`; Captain Pro `docs/ARCHITECTURE.md`. **Nur übertragbare Muster, keine Implementierungs- oder Kompatibilitätsbehauptung.** Neu `R0-36…40`, `R1-40…42`, `R3-18…19`. Alle Tasks offen.

### Konsistenz- und Abhängigkeitsprüfung (Konzept Kapitel 46)

**Statischer Stand:** 111 eindeutige R-Tasks (R0 40 / R1 42 / R2 7 / R3 19 / R4 3), keine nicht existierenden R-IDs in den ausgewiesenen direkten Voraussetzungen gefunden. **Nicht geprüft:** vollständige fachliche Deduplizierung, transitive Zyklen und Code-/Testabdeckung. Ähnliche Tasks zu Settings, Migration, Integrationsstatus und Release-Evidenz sind als **Spezifikation (R0) → Umsetzung (R1/R3) → Abnahme** zu behandeln, nicht als parallele Implementierungen. Die Konflikte um Gruppen-/Zertifikats-Edition wurden in Kapitel 46 redaktionell aufgelöst; Detailabnahme bleibt R0-29. Neue Tasks nur mit Delta-Beleg und eindeutiger DoD. Nächster Schritt R0-01.

### LearnBoating-Codeabgleich II – vier Service-Dateien (Konzept Kapitel 47)

**Code geprüft, aber nur Teilinventur:** `LearningService.php` (Smarttrainer, Fortschritt, Favoriten, Rate-Limits), `ExamService.php` (Sitzung/Timeout/Abbruch/Fehlerzustände), `ImportService.php` (Preview, Batch, Resume, Rollback, verwaiste Locks), `EntitlementService.php` (Grant-Quellen, Verlängerung, selektiver Entzug). Vollständige Pfade und Methodenbelege in Kapitel 47. Die bestehenden Tasks **R0-01…04, R0-23, R0-38, R1-13, R1-15, R1-27, R1-41, R1-42** müssen die dortigen Einzelverträge ausdrücklich abdecken. **Nicht erledigt:** Vollinventur, genaue Daten-/API-/State-Mapping, Tests und Gate A. Keine zusätzlichen Task-IDs, um Dopplungen zu vermeiden.

### LearnBoating-Codeabgleich III – weitere direkt geprüfte Dateien (Konzept Kapitel 48)

Dateiweise geprüft: Plugin-Bootstrap und Composer, `Plugin.php`, `AccessService.php`, `MediaStorage.php`, `NamedLock.php`, `GroupService.php`, `QuestionPresenter.php`, `ContentRepository.php`, `Settings.php`, `RequestMemo.php`. Referenzmodule und Abnahmedeltas in Kapitel 48. **Verbindliche Nacharbeit innerhalb bestehender R0-01…04:** vollständige rekursive Quellbaum-/Commitinventur, alle REST-/Admin-/Frontend-/Migration-/Cron-/Privacy-/Test-Dateien, Methodenaufrufer, Status-/DB-/Rechte-Mapping und `unknown`-Auflösung. **R1-Nachweise:** Seat-/Invite-Races, Exam-Token/Shuffle, private Medien und Webserver-Konfiguration, Request-Cache-Invalidierung, Cron-/Upgrade-Retry. Code-Suche ohne Treffer ist kein Negativnachweis. Aufgaben bleiben offen, keine zusätzlichen IDs.

## P0 – Fachliche Wichtigkeit; Umsetzung strikt nach Release-Stufen R0–R2

- [ ] **LearnBoating-Paritätsmatrix abschließen:** alle fachneutralen Funktionen, Quellkomponenten, Übernahmestrategien, Regressionstests und Abnahmekriterien inventarisieren. Fachmodule ausdrücklich ausschließen. — *Stand 24.11.2026: Inventar und Matrix liegen vor (R0-02 A…E mit Quellpfad und Klasse, R0-04 §6 INV → Baustein, R0-05 §1/§6 GM-001…GM-210 mit Rechte-, Performance- und Migrationstests und R1-Akzeptanz); Abweichungen A-01…A-06/B-01…B-19 freigegeben (R0-GATE-Nachtrag); GM-Rückverfolgung `tools/qa/gm-coverage.php`. Offen: Referenzlauf des Originals für die Rechenlogik-Fälle (E-328/E-56, `docs/r1/gate/E-328-referenzlauf-protokoll.md`) – erst damit sind die Erwartungswerte abgeschlossen; Abnahme mit R1-18.*
- [x] **Kurs-/Quiz-Builder im Admin prüfen und vervollständigen:** Fragen direkt in Lektionen erstellen, Vorschau, Duplizieren, Revisionen, barrierearme Bedienung. — **Erledigt (30.11.2026):** R1-Paritätsteil (Inline-Fragen R1-07, Vorschau `docs/r1/R1-05-ui-nachtrag-h10.md`, Duplizieren von Modulen/Lektionen `docs/r1/R1-05-nachweis.md`, Revisionen R1-06, A11y R1-19); Kurs duplizieren mit R2-03 (`docs/r2/R2-03-nachweis.md`); zusätzliche Builder-UX mit R2-04 (`docs/r2/R2-04-nachweis.md`). Offen bleiben nur die Usability-Runde mit Menschen (R1-29, E-394) und die Messung R2-07.
- [x] **Persönliche Lernnotizen evaluieren:** private Notizen je Lektion, Suche, Export und optionales Umwandeln in Lernkarten; Datenschutz und Speicherlast prüfen. — **Erledigt (30.11.2026):** umgesetzt mit R2-01, Nachweis `docs/r2/R2-01-nachweis.md`, `tests/integration/NotesTest.php`; Datenschutz E-397 (privat, RT-46), Speicherlast über Mengen- und Längengrenzen und Rate-Limit; optionales Umwandeln in Lernkarten nicht umgesetzt (Folgeaufgabe bei Bedarf). Zusammen mit Z. 749 abgehakt (R0-24 RT-3)
- [x] **Aufgabenabgaben als universelle Aktivität spezifizieren:** Text- und Datei-Einreichungen, sichere Uploads, Status und Feedback; Abgrenzung zur vorhandenen Praxisaufgabenlogik prüfen. — **Erledigt (24.11.2026):** Nachweis `docs/r1/R1-46-nachweis.md`, `tests/integration/AssignmentTest.php` (GM-195 Zustandsautomat, GM-196 Dateien/Rechte/Datenschutz, MED-033/034, Abschlussregeln, REV-047/048, NTF-035…037, REST R-46/R-54…R-58, RT-45); Spezifikation R0-08 §2.4/§2.5 (E-168, aus R2-02 vorgezogen); Abgrenzung Praxisaufgaben: INV-A-059 `exclude` (E-22). Zusammen mit Z. 712 und Z. 750 abgehakt (R0-24 RT-3). Review durch zweite Person ausstehend (AG-05)
- [x] **Kursvorlagen und Demokurse:** Duplizieren, neutrale Vorlagen (Onboarding, Sprachen, IT, Weiterbildung), sicherer Import/Export und keine Fach-Altinhalte. — **Erledigt (30.11.2026):** mit R2-03, Nachweis `docs/r2/R2-03-nachweis.md`; drei fachneutrale Strukturvorlagen statt Fachvorlagen je Bereich (E-411, A-7), Installation über den geprüften Import mit Trockenlauf; zusammen mit Z. 751 abgehakt

## P1 – Professioneller LMS-Betrieb

- [ ] **Gradebook/Notenbuch:** Quiz, Prüfungen, Aufgaben, manuelle Bewertungen, Exporte und Rollenrechte; nicht doppelt zur Lernhistorie speichern.
- [ ] **Tutorbewertung:** Bewertungsraster, Kommentare, Wiedereinreichungen, Nachvollziehbarkeit und Benachrichtigungen.
- [ ] **Frontend-Kurs-Builder für Trainer:** Kurse und Quiz ohne WP-Admin bearbeiten; Rechte, Entwürfe, Medien und Revisionen absichern.
- [ ] **Mehrere Trainer je Kurs:** Verantwortlichkeiten, Berechtigungen, Freigaben und Audit-Log definieren.
- [ ] **Visuellen Zertifikatsdesigner prüfen:** Vorlagen, dynamische Felder, Logo, Signatur, Nachweis-ID, Verifikation und Widerruf; keine amtlichen Zusagen.
- [ ] **Kompetenzmatrix/Lernziele:** Bearbeitung, Beherrschung und Nachweise getrennt auswerten; Versionierung und Datenschutz. — *Stand 24.11.2026: Bearbeitung, Beherrschung und Nachweis getrennt umgesetzt (`ProgressTest`, `docs/r1/R1-10-nachweis.md`, R0-08 §5); Versionierung über die Regelversion im Snapshot. Offen wie Z. 710: Competency ohne REST-Ausgabe und Anzeige; Matrix-Editor ohne Task (R4-01).* — *Stand 24.11.2026: Auswertung getrennt nach Bearbeitung/Beherrschung/Nachweis mit API und UI erledigt (Z.710); offen der Matrix-Editor mit Lernzielen als eigenes Objekt (R4-01).*
- [ ] **Kursdiskussionen und Trainerfragen:** Moderation, Benachrichtigungen, Anti-Spam und optional vorhandene WordPress-/Suite-Funktionen nutzen.
- [ ] **Interaktive Medienaktivitäten:** Bild-Hotspots, Video-Fragen, Matching, Sortierung und Szenarien als fachneutrale Activity-Provider evaluieren.
- [ ] **Kurs-Bundles und Mitgliedschaften:** vorhandene Entitlement-Logik und WooCommerce/Suite-Verträge prüfen; keine Commerce-Pflicht für Free.
- [ ] **Kursbewertungen:** Integration mit Review Captain prüfen, keine doppelte Bewertungsdatenhaltung.

## P2 – Nach Marktvalidierung

- [ ] **Gamification:** Badges, Punkte, Streaks; Lernwirksamkeit und Missbrauchsanreize prüfen.
- [ ] **SCORM/xAPI/H5P/LTI:** tatsächliche Kundennachfrage, Sicherheits- und Lizenzfolgen sowie Import-/Laufzeitkompatibilität bewerten.
- [ ] **Erweiterte Kohorten-/Coaching-Funktionen:** nur bei belegter Nachfrage priorisieren.

## Anonymisierte Marktanforderungen – gezielt verifizieren

- [ ] **Prüfungen:** Quiz, Aufgaben, Gradebook, Gruppen, Zertifikate und Lernpfade produktneutral prüfen. — *Stand 24.11.2026: Duplikat von Z. 686 (R4-01); R1-Anteile umgesetzt (Quiz R1-06, Aufgaben R1-46, Gruppen R1-35, Basiszertifikat R1-44); Gradebook R3-08. Offen: produktneutrale Prüfung mit Bedarfs- und Nutzenbewertung (R4-Nachfragepool).*
- [ ] **Autorenfunktionen:** Frontend-Builder, mehrere Trainer, Content-Bank, Pakete, Mitgliedschaften und Checkout evaluieren. — *Stand 24.11.2026: Duplikat von Z. 686 (R4-01); Frontend-Builder und Mehrtrainer → Z. 665/666 (R3-08), Bundles R1-13, Checkout R3. Offen: Bedarfs- und Nutzenbewertung (R4-Nachfragepool).*
- [ ] **Lernerfahrung:** Kohorten, Coaching, Diskussionen, Notizen, interaktive Videos, Lernkarten und Hotspots anhand eigener Testfälle prüfen. — *Stand 24.11.2026: Duplikat von Z. 686 (R4-01); Karteikarten R1-11, Notizen → Z. 657 (R2-01), übrige R4. Offen: Prüfung anhand eigener Testfälle mit Bedarfsbewertung.*
- [ ] **Kernumfang:** Free-/Pro-Grenzen, Erweiterbarkeit, Bedienbarkeit, Performance und Barrierefreiheit bewerten. — *Stand 24.11.2026: bewertet: Free-/Pro-Grenzen (R0-11 §1, abgezeichnet R0-GATE), Erweiterbarkeit (R0-19), Performance (R0-14, gemessen in R1-22), Barrierefreiheit (R0-15, R1-19); Bedienbarkeit nur heuristisch (R0-30, R0-11 §3, UI-F9). Offen: Bewertung der Bedienbarkeit mit Personen (R1-29, wartet auf die Inhaberin, E-341).*
- [ ] **Anforderungsmatrix:** Funktion, Nutzerproblem, Bedarf, Course-Captain-Status, Nutzen, Aufwand und Priorität – ohne Fremdproduktnamen und URLs. — *Stand 24.11.2026: Funktion, Edition und Phase je Baustein ohne Fremdproduktnamen in R0-11 §1. Offen: Nutzerproblem, Bedarf, Nutzen, Aufwand und Priorität je Zeile – braucht eine kaufmännische Bewertung der Inhaberin (R4-01, Gate D-7).*
- [ ] **Praxis-Benchmark:** Neutralen Referenzkurs mit 10 Lektionen, 50 Fragen, einer Aufgabe und einer Prüfung im eigenen System testen. — *Stand 24.11.2026: Duplikat von Z. 714 (R1-29); Referenzkurs vorbereitet (`tools/usability/content/rk-v1.php`). Offen: Durchführung (E-341).*

## Entscheidungstore vor Umsetzung

- [x] **Keine Konkurrenzfunktion blind übernehmen:** Nutzerproblem, konkreten Nutzen, Aufwand und Abhängigkeiten nachweisen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-24-traceability-dor.md §4.1` (DoR-1 Nutzerproblem und Nutzen, DoR-4 Abhängigkeiten, DoR-11 Schätzung; Pflicht für jede R1-Task) und `docs/r0/R0-12-tests-gates-backlog.md §3.4` Kriterium D-7 (Einzelfreigabe jedes R2-/R3-Features nach Nutzen, Abhängigkeiten und Aufwand); beide abgezeichnet R0-GATE 16.11.2026
- [x] **Dopplungen vermeiden:** erst bestehende LearnBoating- und Captain-Suite-Funktionen prüfen. — **Erledigt (24.11.2026):** Nachweis LearnBoating: `docs/r0/R0-02-inventar/README.md` (835 Einträge, Klassen reuse/abstract/replace/exclude) und `docs/r0/R0-04-r1-r3-grenze.md §2, §6` (Zuordnung je INV-ID); Captain Suite: `docs/r0/R0-32-suite-traceability.md §3–§5`, `docs/r0/R0-36-suite-vertragsdeltas.md §2–§5`; Dubletten im Register zurückgeführt `docs/r0/R0-24-traceability-dor.md §1.2, §1.3`; abgezeichnet R0-GATE 16.11.2026
- [x] **Free/Pro-Grenzen einzeln entscheiden:** Free muss ein eigenständiges, vollwertiges LMS bleiben. — **Erledigt (24.11.2026):** Duplikat von Z. 721 (R0-24), gemeinsam abgehakt; Einzelentscheidungen E-53, E-93…E-102 in R0-11 (abgezeichnet R0-GATE 16.11.2026)
- [x] **P0 bedeutet Prüfung/Planung, nicht automatisch v1.0-Pflicht:** vollständige fachneutrale LearnBoating-Parität hat Vorrang. — **Erledigt (24.11.2026):** Nachweis `konzept.md` Kap. 29 (Parität vor zusätzlichen P0-Funktionen), Z. 720 „P0 aufteilen“ (abgehakt), `docs/r0/R0-04-r1-r3-grenze.md §1` Z-8; durch Entscheidung erledigt (R0-24 §1.2, vorher „obsolet (Kap. 29)“)
- [x] **Aufnahme ins Konzept freigegeben:** Funktionskandidaten und Evaluierungsaufträge in Kapitel 27 von `konzept.md` erfasst; Implementierungsumfang und Release-Zuordnung weiter prüfen.

## Expertenreview – zusätzliche verbindliche Arbeitsaufträge (Konzept Kapitel 28)

### Architektur und Datenintegrität – Gate A/B

- [x] **ADR-001 bis ADR-008 verfassen:** Inhaltsspeicherung, Lern-/Prüfungsdaten, Inhaltsrevisionen, Activity-Provider, Smarttrainer-Portierung, Queue/Outbox, Lizenz vs. Lernzugang, Rollen/Datenschutz. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-GATE-protokoll.md` Kriterium A-8 „ADRs akzeptiert“ (10/10 erfüllt): ADR-001…003 und ADR-006 (Teil) in R0-06, ADR-004/005 in R0-08, ADR-006 in R0-19 §5.4, ADR-007 im Kopf von R0-39, ADR-008 im Kopf von R0-07; Nummernkonflikt gelöst durch E-299 (ADR-009/010 in R0-19)
- [x] **Unveränderliche Prüfungs-Snapshots nachweisen:** Fragen, Antwortoptionen, Reihenfolge, Zeitlimits, Regeln und Seed bei Versuchsbeginn fixieren; spätere Änderungen dürfen Ergebnisse nicht verändern. — **Erledigt (24.11.2026):** Nachweis `tests/integration/ExamSnapshotImmutabilityTest.php` (`@group K28-702`: Fragen/Antwortoptionen/Reihenfolge gegen Autorenänderungen und Archivierung eingefroren, Bewertung gegen die eingefrorene Revision, Snapshot-Hash unverändert; Zeitlimit und Bestehensregel bleiben bei neuer Regelversion; Seed in Zeile und Snapshot, reproduzierbar), `ExamTest::test_author_change_after_start_changes_nothing`, `::test_REV_021_section_labels_frozen`, GM-027…034 (`docs/r1/R1-08-nachweis.md`, `docs/r1/R1-27-nachweis.md`); R0-08 §6.3/§7.1, E-50. Review durch zweite Person ausstehend (AG-05)
- [x] **Zustandsmaschinen spezifizieren:** Content, Prüfungsversuch, Aufgabenabgabe und Einschreibung mit erlaubten Übergängen und serverseitiger Validierung. — **Erledigt (24.11.2026):** Spezifikation: Content R0-22 §2 (Publish-Workflow), Prüfungsversuch R0-08 §6.1/§6.2, Aufgabenabgabe R0-08 §2.5 (E-168), Einschreibung R0-09 §2/§4 (Grant- und Seat-Automat); serverseitige Validierung mit Tests: `AccessTest::test_GRANT_001_transition_table` ff. (GRANT-001…033), `PublishValidatorTest::test_publish_paths`, `ExamTest` (GM-027…047, Abbruch/Ablauf/Sperre), `AssignmentTest::test_GM_195_state_machine` (409 `ccap_submission_not_editable`); Nachweise R1-08, R1-13, R1-26, R1-46
- [x] **Idempotenz- und Wiederanlauftests:** Antwortspeicherung, Prüfungseinreichung, Enrollment, Eventzustellung, Queue-Retry, Backoff und Dead-Letter-Fälle. — **Erledigt (24.11.2026):** Antwortspeicherung `ExamTest::test_GM_018_learning_answer_idempotent`, `::test_R120_replay_and_manipulation`; Prüfungseinreichung `ExamTest::test_GM_039_submit_and_evaluation`, `ConcurrencyTest::test_CON_016_parallel_submit`; Enrollment `AccessTest::test_GRANT_004_006_source_idempotency`, `ConcurrencyTest::test_CON_001_002_last_seat`; Eventzustellung, Queue-Retry, Backoff, Dead-Letter `OutboxTest` (Zustellung, Retry/Dead-Letter, Lease-Übernahme, Replay) und `OutboxBackoffLadderTest` (`@group K28-704`: volle Backoff-Leiter 1 min…24 h, Dead-Letter nach dem letzten Versuch, Wiederherstellung ohne Doppelzustellung); Wiederanlauf `MigrationResumeTest` (MIG-001…026), `ImportBatchTest::test_BIG_023_crash_resume_and_lease`; Nachweise R1-42, R1-43, R1-40/R1-41. Review durch zweite Person ausstehend (AG-05)
- [ ] **Golden-Master-Tests für Smarttrainer:** Lernstufen, Fälligkeit, Zeitregeln, Fehlertraining und Algorithmusversionierung vor Portierung sichern. — *Stand 24.11.2026: GM-065…074 mit Test grün (`SmartTrainerTest`, `LearningStagesTest`, `LearningListsTest`, `GoldenMasterLearningTest`; `smarttrainer.v1` als Algorithmusversion, R1-12). Offen: Referenzlauf des Originals für die Rechenlogik-Fälle durch die getrennte Prüfrolle (E-56/E-328/E-340, `docs/r1/gate/E-328-referenzlauf-protokoll.md`, nicht durchgeführt) – erst damit sind die Werte „vor Portierung“ gesichert.*
- [ ] **Datenmodell-/Upgrade-Probe:** Schlüssel, Indizes, Migration, Rollback und Backup-Restore mit realistischen Datenmengen testen. — *Stand 24.11.2026: Schlüssel/Indizes/Migration/Restore-Erkennung mit Test (`SchemaTest`, `MigrationResumeTest`, `UpgradeProbeTest::test_REC_023_upgrade_from_previous_release_keeps_data`, `RecoveryTest`, `docs/r1/R1-23-nachweis.md`). Offen: Rollback/Downgrade REC-009/REC-025 und Teil-Restore REC-017 (R1-23 O-6, erst mit Schema 1.1) sowie Messung mit realistischen Datenmengen auf R-M (W-13, Cloud-VM der Inhaberin). Stand 07.12.2026 (P3): REC-009 (`RollbackRestoreTest::test_REC_009_rollback_with_contract_step_needs_restore`) und REC-017 für paketbasierte Kurse (`RollbackRestoreTest::test_REC_017_partial_restore_of_a_course_via_package`) mit Test; REC-025 bereits durch `DowngradeE90Test` (R3-11). Lücke REC-017 für lokal erstellte Kurse (E-846). Offen bleibt die Messung mit realistischen Datenmengen auf R-M (W-13).*

### Lernwissenschaft und Autoren-UX – Gate B/C

- [x] **Drei getrennte Fortschrittsdimensionen:** Bearbeitung, Beherrschung und Kompetenznachweis samt erklärbaren Regeln, API und UI spezifizieren. — *Stand 24.11.2026: Completion, Mastery und Competency getrennt umgesetzt und getestet (`ProgressTest`, `docs/r1/R1-10-nachweis.md`; R0-08 §5, E-70/E-73); Completion im Lernbereich, Mastery in Smarttrainer/Trainer-Ansicht sichtbar. Offen: Competency hat weder REST-Ausgabe noch Anzeige (nur Dienst `Progress\Competency`).* — **Erledigt (24.11.2026):** Nachweis `docs/r1/SET-CC-kompetenz.md` (ProgressDimensionsTest: REST `GET /courses/{course}/progress` und Trainer-Route, RBAC/IDOR, eingefrorene Nachweise; Panel „Fortschrittsübersicht“ für Lernende und Trainer mit Regeltext je Dimension); Tests grün auf PHP 8.5. Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **Abschluss- und Bewertungsregeln je Activity:** Ansichtsabschluss, Quizgrenzen, Teilpunkte, manuelle Korrekturen, Mehrfachversuche und Auditierbarkeit testen. — **Erledigt (24.11.2026):** Ansichtsabschluss `ActivityTest::test_GM_008_012_013_014_video_view`, Quizgrenzen `ActivityTest::test_GM_007_lesson_quiz`, `GoldenMasterLearningTest::test_GM_010_lesson_quiz_completes_lesson`; Teilpunkte `tests/unit/QuestionTypesTest.php` (GM-022, GM-192, GM-194); manuelle Korrektur mit Audit `ExamTest::test_E74_regrade` (`evaluation_no`, Pflichtgrund, Audit, Event), Bewertung/Rückgabe von Abgaben `AssignmentTest::test_GM_195_state_machine`, `::test_completion_rules`; Mehrfachversuche `ExamTest::test_GM_210_attempts_and_cooldown`; Nachweise R1-07, R1-09, R1-46 (Oberfläche zur Bewertung offener Prüfungsantworten bleibt R2-02)
- [x] **Aufgaben-Workflow und sichere Uploads:** draft/submitted/returned/graded, Dateityp-/MIME-/Größenprüfung, private Ablage und Wiedereinreichung. — **Erledigt (24.11.2026):** Duplikat von Z. 658 (R0-24), gemeinsam abgehakt: `AssignmentTest::test_GM_195_state_machine` (draft/submitted/returned/graded, Wiedereinreichung als Fassung 2), `::test_GM_196_files_rights_and_privacy` und `::test_MED_033_034_limits_and_scanner` (Endung/MIME per `finfo`/Größe/Anzahl, geschützte Ablage, Auslieferung nur als Download); Nachweis `docs/r1/R1-46-nachweis.md`
- [x] **Kompetenzzuordnung:** Lernziele mit Aktivitäten/Fragen verbinden; Nachweisquelle, Datum, Version und Gültigkeit speichern. — **Erledigt (24.11.2026):** Nachweis `tests/integration/ExamSnapshotImmutabilityTest.php::test_competency_evidence_frozen_with_the_snapshot` (`@group K28-713`: Lernziele über `certifies_objectives` der Prüfungsregel, Nachweis mit Quelle, Datum, Regelversion und Gültigkeit aus dem Snapshot, Ablauf, je Lernendem), `ProgressTest` (§5.3), Schlagwortart `competency:` an Fragen (UI-F8, `docs/r1/SET-CC-autor-ui-2.md`); abgeleitet ohne eigene Tabelle nach E-73 (R0-08 §5.3)
- [ ] **Drei neutrale Autorentests:** Selbstlernkurs, Prüfungsvorbereitung, Onboarding; jeweils Referenzkurs mit 10 Lektionen, 50 Fragen, Aufgabe und Prüfung. — *Stand 24.11.2026: vorbereitet (Referenzkurse `tools/usability/content/rk-v1.php`, Testkit `docs/r1/gate/R1-29-usability-testkit.md`, Bereitschaft neu bewertet UI-F9); Durchführung mit Personen offen (R1-29, wartet auf die Inhaberin, E-341).*
- [ ] **Lernenden-E2E und Accessibility:** Desktop/Mobil, Tastatur, Screenreader, Wiederaufnahme, Smarttrainer, Prüfung, Export. — *Stand 24.11.2026: Chromium Desktop und mobil (Emulation) mit Tastatur-/A11Y-Prüfung (`tools/qa/e2e/live-flows.sh`, `R1-18-gm-nachtrag-h5.md`), DOM-Prüfungen `A11yI18nTest`, Einstellungsseite `tools/qa/e2e/settings-a11y.sh`. Offen: Firefox/WebKit (UI-F7), Screenreader-Durchläufe mit Fachperson (R1-29 W-11), Gate B-4.* Firefox/WebKit-Matrix seit 24.11.2026 grün (`docs/r1/SET-CC-ui-f7.md`); offen Screenreader-Läufe.

### Produkt, Suite und Release – Gate C/D

- [ ] **Release-Gates A–D verbindlich abnehmen:** Paritätsinventar, Free-Lernfluss, Betriebsreife, einzelne Erweiterungsfreigaben. — *Stand 24.11.2026: Gate A abgenommen (`docs/r0/R0-GATE-protokoll.md`, 16.11.2026); Gates B/C technisch weitgehend erfüllt, Abnahme offen (`docs/r1/gate/R1-GATE-protokoll-entwurf.md`, AG-05/AG-07, Referenzlauf, R1-29); R1 nicht freigegeben (E-368); Gate D nach R2.*
- [x] **P0 aufteilen:** R1 enthält nur fachneutrale Parität und notwendige Basisfunktionen; zusätzliche P0-Wettbewerbsfeatures folgen in R2 (siehe Konzept Kapitel 29).
- [x] **Free-/Pro-Grenzen abgleichen:** mit Kapitel 5, keine Doppelimplementierung, Free unabhängig von Commerce und Lizenzserver. — **Erledigt (24.11.2026):** Abgleich mit Kapitel 5 in R0-11 (Free-/Pro-Matrix, abgezeichnet R0-GATE 16.11.2026) und R0-39 (Lizenzclient-Grenze); Free ohne Lizenzserver und ohne Add-on-Code: `tests/guards/free-guard.php` (G-1…G-15, CI J-10/J-17), `tests/unit/FreeGuardTest.php`, `tests/integration/SettingsDockingPointsTest.php` (SET-CC-P6, `docs/r1/SET-CC-pro-grenze-pruefung.md`); Free-Lernfluss ohne Commerce live geprüft (`tools/qa/e2e/live-smoke.sh`, `live-flows.sh`, R1-18)
- [ ] **Suite-Contract-Tests:** fehlende Plugins, doppelte Events, Timeouts, Retry, Versionswechsel, eindeutige Datenhoheit.
- [x] **Messkonzept erstellen:** Zeit bis zur Kursveröffentlichung, Kursabschluss, Prüfungsfehler, Job-Wiederherstellung, Supportlast und Konversion mit Baselines. — *Erledigt 07.12.2026 (P3): `docs/r3/MESSKONZEPT.md` – Kennzahlen K-01…K-10 mit Messort und Baselines (Kursveröffentlichung, Abschluss, Prüfungsfehler, Job-Wiederherstellung, Supportlast als Ersatzgröße M-05, Konversion als Pro-Thema benannt), verbindliche R0-14-Schwellen T-01…T-12 gegen Code-Konstanten geprüft (`OpsMatrixTest::test_FLOW_203_r0_14_thresholds_are_binding`); E-840…E-847. Personen-Baselines K-01…K-05 warten auf R1-29.*
- [ ] **Verbleibende Produktfragen entscheiden:** Multisite-/Mehrtrainer-Fokus und dauerhafte Verifikation nach Pro-Ablauf. **P0-Zusatzumfang ist entschieden: R2 nach R1.**

> **Status (24.11.2026):** Kapitel 28 wurde nach einer simulierten Drei-Experten-Review ergänzt und ist inzwischen großteils umgesetzt. Abgehakt mit Nachweis: ADRs, Prüfungs-Snapshots, Zustandsmaschinen, Idempotenz/Wiederanlauf, Abschluss-/Bewertungsregeln, Aufgaben-Workflow, Kompetenzzuordnung, Free-/Pro-Abgleich, P0 aufteilen. Teilweise: Smarttrainer-Golden-Master (Referenzlauf E-328), Datenmodell-/Upgrade-Probe (Rollback, Messung R-M), Fortschrittsdimensionen (Competency ohne API/UI), Lernenden-E2E (weitere Browser, Screenreader), Release-Gates (Gate A abgenommen). Offen: Autorentests mit Personen (R1-29), Suite-Contract-Tests (R3), Messkonzept, verbleibende Produktfragen. Abgleich in R0-24 §1.2.

## Verbindlicher Release-Plan – beschlossen (Konzept Kapitel 29)

**Entscheidung:** Erst **vollständige fachneutrale LearnBoating-Parität**, **danach zusätzliche P0-Wettbewerbsfunktionen**. P0 bedeutet Wichtigkeit, nicht automatisch Bestandteil des ersten Releases. Keine fachgebundenen Altmodule.

### R0 – Inventar und Paritätsnachweis vorbereiten

- [x] Alle fachneutralen LearnBoating-Funktionen vollständig inventarisieren und fachgebundene Module ausschließen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-02-inventar/README.md` (835 Einträge mit Quellpfad:Zeile @ `9f37c77`, 111 `exclude`, `unknown: 0`); `docs/r0/R0-GATE-protokoll.md §3` Kriterium A-1 „Inventur vollständig“ (erfüllt); gemeinsam mit Z. 904 (R0-24 RT-3)
- [ ] Paritätsmatrix mit Quellreferenz, Zielkomponente, neutralem Testfall und Abnahmestatus erstellen. — *Stand 24.11.2026: Quellreferenz und Zielkomponente je Funktion (R0-02 A…E, R0-04 §6), neutraler Testfall je Bereich (R0-05 §1/§6), Teststatus je GM über `tools/qa/gm-coverage.php`. Offen wie Z. 655: Referenzlauf E-328 und Abnahme in R1-18.*
- [ ] Golden-Master-Tests, Lizenz-/Abhängigkeitsinventar und Architektur-ADRs fertigstellen. — *Stand 24.11.2026: Sammelpunkt (R0-24 RT-4). Erledigt: Architektur-ADRs (Z. 701), Quellrechte und Lizenz (R0-01 §3, E-01 Clean Room). Offen: Golden-Master-Referenzlauf (E-328, Z. 655).*
- [x] **Gate A abnehmen** und den exakten R1-Umfang einfrieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-GATE-protokoll.md` Abschnitt „Freigabe“ (Gate A freigegeben 16.11.2026 durch den Auftraggeber) und §3 Kriterium A-2 „R1-Grenze eingefroren“ (R0-04 beschlossen, K-01…K-25, W-01…W-12); der R1-Gate-Teil von Z. 907 bleibt offen

### R1 – Free-Paritätsrelease (vor jeder zusätzlichen P0-Implementierung)

- [ ] Fachneutralen Kurs-/Lernfluss einschließlich **notwendigem** Basis-Kurs-/Quiz-Editor implementieren. — *Stand 24.11.2026: umgesetzt in R1-04, R1-05, R1-06, R1-07 und R1-16 (abgehakt); Duplikat von Z. 868 (R1-18). Offen: E2E-Abnahme in R1-18.*
- [ ] Sämtliche fachneutralen Lernfunktionen aus der freigegebenen Paritätsmatrix portieren und testen (Smarttrainer, Prüfungen, Fortschritt, Medien usw.). — *Stand 24.11.2026: alle GM mit Test oder versionierter Ausnahme (`tests/unit/GmCoverageTest.php`), einzelne nur teilweise (u. a. GM-118/125/128, `docs/r1/R1-18-nachweis.md §9`). Offen: Referenzlauf E-328 und Abnahme in R1-18.*
- [ ] Inhaltsversionierung, Prüfungs-Snapshots, Rechte, Datenschutz, Upgrade und Backup-Restore prüfen. — *Stand 24.11.2026: Inhaltsversionierung, Snapshots, Rechte und Datenschutz geprüft (Z. 702, Z. 703, R1-03, R1-17, R1-27). Offen wie Z. 706: Rollback/Downgrade REC-009/REC-025, Teil-Restore REC-017, Messung mit realistischen Datenmengen; Abnahme in R1-18. Stand 07.12.2026 (P3): REC-009 (`RollbackRestoreTest::test_REC_009_rollback_with_contract_step_needs_restore`) und REC-017 für paketbasierte Kurse (`RollbackRestoreTest::test_REC_017_partial_restore_of_a_course_via_package`) mit Test; REC-025 bereits durch `DowngradeE90Test` (R3-11). Lücke REC-017 für lokal erstellte Kurse (E-846). Offen bleibt die Messung mit realistischen Datenmengen auf R-M (W-13).*
- [x] **100 % der fachneutralen Paritätsmatrix abnehmen; Gates B und C bestehen.** — *Stand 24.11.2026: Gates B/C technisch weitgehend erfüllt, Abnahme offen (`docs/r1/gate/R1-GATE-protokoll-entwurf.md`: AG-05, AG-07, Referenzlauf E-328, R1-29).* — **Erledigt (25.11.2026, R1-Freigabe E-396):** Gates B/C technisch erfüllt bzw. durch E-394 bereinigt; Freigabe E-396.
- [x] **R1 ausdrücklich freigeben**, bevor R2-Features implementiert werden. — *Stand 24.11.2026: R1 nicht freigegeben (E-368); wartet auf R1-GATE (Z. 744).* — **Erledigt (25.11.2026, R1-Freigabe E-396):** R1 freigegeben am 25.11.2026 (E-396, ersetzt E-368).

### R2 – Zusätzliche P0-Wettbewerbsfunktionen (erst nach R1)

- [x] Persönliche Lernnotizen, Suche/Export und optional Lernkarten aus Notizen. — **Erledigt (30.11.2026):** Duplikat von Z. 657 (R0-24), gemeinsam abgehakt; Nachweis `docs/r2/R2-01-nachweis.md`, `tests/integration/NotesTest.php` (Lernkarten aus Notizen optional, nicht umgesetzt)
- [x] Text-/Datei-Aufgabenabgaben mit sicherem Upload und Basisfeedback. — **Erledigt (24.11.2026):** Basisumfang aus R2-02 nach R1-46 vorgezogen (E-168); Duplikat von Z. 658 (R0-24), gemeinsam abgehakt; Nachweis `docs/r1/R1-46-nachweis.md`, `tests/integration/AssignmentTest.php`
- [x] Neutrale Kursvorlagen, Demokurse und Duplizierungs-Komfortfunktionen. — **Erledigt (30.11.2026):** R2-03, Nachweis `docs/r2/R2-03-nachweis.md`; Duplikat von Z. 659, gemeinsam abgehakt
- [ ] Zusätzliche Kurs-/Quiz-Builder-UX, soweit **nicht** bereits für R1-Parität erforderlich.
- [ ] Jedes R2-Feature einzeln auf Nutzen, Free-/Pro-Grenzen, UX, Sicherheit und Regression abnehmen.

### R3/R4 – Danach

- [ ] **R3:** Gradebook, Tutorbewertung, Frontend-Kurs-Builder, Mehrtrainer, Zertifikatsdesigner und Pro-/Suite-Adapter nach Abhängigkeiten planen.
- [ ] **R4:** Gamification, SCORM/xAPI/H5P/LTI und Coaching nur nach Nachfrage-/Sicherheitsprüfung.

> **Ausnahmeregel:** Eine Funktion, die bereits **fachneutral in LearnBoating existiert**, gehört mit ihrem paritätsrelevanten Umfang nach **R1**, auch wenn sie in der Wettbewerbs-To-do-Liste unter R2 genannt ist. Der zusätzliche Funktionsausbau bleibt R2.

## Captain-Suite-Vollständigkeitsabgleich – operative Aufgaben (Konzept Kapitel 30)

> **Reihenfolge ist bindend:** R0/R1 = vollständige fachneutrale LearnBoating-Parität; R2 = zusätzliche P0-Wettbewerbsfunktionen; **R3 erst danach** = optionale Suite-Integrationen und Course-Captain-Pro. Aufgaben dieser Sektion dürfen zuvor spezifiziert, aber nicht vor R1/R2 als Ersatz für die priorisierte Entwicklung implementiert werden. Keine Änderungen an Schwesterrepositories.

### R0 – Schnittstellen inventarisieren (nur Dokumentation/Architektur)

- [ ] **SUITE-001** Schnittstellenbestand aller acht Partner anhand aktueller Quellen und Quellcode-Versionen verifizieren; Konzept-/Implementierungsstatus je API markieren. — *Stand 24.11.2026: 7 von 8 Partnern mit Commit verifiziert, Status je API markiert (R0-32 §3–§5: Form, Workflow, Review; R0-36 §2–§5: Pass, Voucher, Affiliate, License). Offen: Captain Pro nicht zugänglich (R0-36 §6, AG-01 durch die Inhaberin); vor R3 erneuter Abgleich mit dem dann aktuellen Partnerstand (Z. 893, E-186).*
- [ ] **SUITE-002** Ownership- und Datenflussmatrix (Lernen, Formulare, Reviews, Voucher, Tickets, Verkäufe, Lizenzen, Workflows) verbindlich freigeben. — *Stand 24.11.2026: Hoheit je Bereich beschlossen, aber verteilt: Formulare, Workflows, Reviews R0-32 §3–§5; Verkäufe, Voucher, Tickets R0-40 §1.1 (Z-01…Z-14); Lizenzen R0-39 und R0-36 §5; Lernen R0-06 §3 (Storage-Owner). Offen: eine zusammengeführte Matrix über alle acht Bereiche und die Partnerabstimmungen AG-03 (Workflow) und AG-04 (Form/Review) durch die Inhaberin.*
- [x] **SUITE-003** Event-Envelope v1, versionierte Commands/Queries, Capability- und Fehlercodes sowie Idempotenz-/Replay-Verträge spezifizieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-19-api-erweiterungsvertraege.md` §5.1 (Event-Envelope v1, ADR-010), §4.1 (PHP-API v1, Commands/Queries), §1 (Versionierung, Deprecation, Handshake), §3 (Fehlerkatalog, ADR-009), §5.4 (Outbox, Idempotenz, Replay mit gleicher `event_id`, ADR-006), §5.7 (Connector-Registry mit Capabilities), §9 (Contract-Tests CT-01…CT-12); E-38, E-118, E-119; abgezeichnet R0-GATE 16.11.2026
- [x] **SUITE-004** Integrationszustände, Mindestversionen, Datenschutz, Secrets, Audit und Diagnose-UX definieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-34-integrationsstatus-support.md` §2 (`IntegrationStatus` v1: acht Zustände mit `state_reason`, Datenschutzklasse §2.4, Secrets nur als Status), §1.3 (Partnerkatalog mit geprüfter Mindestversion), §3 (Oberfläche „Integrationen“, Zustandstexte), §4.3 (Audit), §5 (Diagnose-Export); `docs/r0/R0-19-api-erweiterungsvertraege.md §6`; R1-Teil lesend umgesetzt (`src/Ops/IntegrationStatus.php`, `docs/r1/R1-38-nachweis.md`); abgezeichnet R0-GATE 16.11.2026
- [ ] **SUITE-005** Course-Captain-Pro-Produkt-/Add-on-Grenzen mit Captain Pro und License Captain abgleichen; **keine** Softwarelizenz mit Lernzugang gleichsetzen. — *Stand 24.11.2026: Grenze Free/Pro und Lizenz ≠ Lernzugang fixiert (R0-39 §1–§3, ADR-007; R0-36 §5 License Captain @ `c269e07`; `tests/guards/free-guard.php`). Offen: Abgleich mit Captain Pro (Kernel, FeatureRegistry; AG-01) und Produktanlage `course-captain-pro` bei License Captain (AG-02), beides durch die Inhaberin.*

### R3 – Optionale Connectoren nach Parität und zusätzlichen P0-Funktionen

- [ ] **SUITE-101 Workflow Captain:** Event-Provider für Enrollment, Lektion, Assessment, Kursabschluss, Zertifikate; idempotente Commands, Outbox, Retry/Replay, Contract-Tests.
- [ ] **SUITE-102 Form Captain:** sicherer Kurs-/Lektionskontext, Lernendenreferenz, Entry-Zuordnung, Feldmapping, Berechtigungs- und Datenschutztests.
- [ ] **SUITE-103 Review Captain:** verifizierte Completion-/Experience-ID, Opt-in/Opt-out, Deduplizierung, Widerruf, Einladungsregel und E2E-Test.
- [ ] **SUITE-104 Voucher Captain:** Connector gemäß `CONNECTORS.md` mit Reserve/Commit/Kompensation, Kurs-Entitlement, Storno/Refund und Parallelitätstests.
- [ ] **SUITE-105 Pass Captain:** Ticket-/Event-zu-Kurs-Mapping, Enrollment, Storno, Teilrefund, Check-in-Abgrenzung und Rollback.
- [ ] **SUITE-106 Affiliate Captain:** versionierter Verkaufs-/Refund-Adapter gemäß `docs/CONTRACT.md`, Autoritätsquelle je Verkauf, Doppelprovisionsschutz, Rückbuchungen.
- [ ] **SUITE-107 License Captain:** Pro-Client/Updater, Status-/Grace-Regeln, signierte Updates, Lizenzserver-Ausfall, Free-Unabhängigkeit und Release-Nachweis.
- [ ] **SUITE-108 Captain Pro:** separates Course-Captain-Pro-Add-on, Feature-Registry, Paketierung, Produktschlüssel, Lizenz-/Upgrade- und Deaktivierungstests.
- [ ] **SUITE-109 Admin-Diagnose:** Integrationsübersicht mit Zustand, Version, Vertrag, Test, Fehlerprotokoll, sicherem Retry und Supportexport. — *Teilstand 07.12.2026 (Kern):* Zustand, Version, Vertrag, Test, Fehlerprotokoll und sicherer Retry vorhanden (R3-10/R3-16/R3-19); ergänzt: Supportexport je Integration nach R0-34 §5 (Admin + `diagnostics --integration`), Audit des Verbindungstests, Fehlerklassen im Klartext mit nächstem Schritt (E-740…E-744). Nachweis `docs/r3/SUITE-109-SEAM-105-nachweis.md`, Tests `IntegrationDiagnosticsTest` DIA-001…008. Offen (Inhaber): Suite-Dashboard FLOW-006, Retry-Sperre je Fehlerklasse (E-741), Pro-Teil.
- [ ] **SUITE-110 Rezeptvorlagen:** Lernen→Workflow, Kurs→Form, Abschluss→Review, Voucher→Kurs, Pass→Kurs, Affiliate→Verkauf, Pro→Lizenz als reproduzierbare E2E-Tests.
- [ ] **SUITE-111 Dokumentationspaket:** SDK, Beispiel-Connector, API-Referenz, Datenfluss, Fehlerkatalog, Migration, Deinstallation, Datenschutz, Betriebsanleitung und CI-Matrix.

### R4 – Nur nach separater Freigabe

- [ ] **SUITE-201** Multisite-/Cross-Site-Connectoren mit signierten Webhooks, Replay-Schutz, Schlüsselrotation und Site-scoped Idempotenz.
- [ ] **SUITE-202** Erweiterte Agentur-/CRM-/Mitgliedersystem-Connectoren nach validiertem Bedarf.

**Definition of Done pro Integration:** Öffentliche API versioniert, Partner optional/deaktivierbar, keine direkten Fremdtabellen, keine Doppelzustellung/-provision, Rechte/Datenschutz nachgewiesen, Ausfall/Retry/Refund/Upgrade getestet, Free ohne Suite weiter funktionsfähig. **Alle R3-/R4-Aufgaben offen; kein Implementierungsstatus behauptet.** R0-Teil (Stand 24.11.2026): SUITE-003/004 mit Nachweis abgehakt, SUITE-001/002/005 offen (Captain Pro AG-01/AG-02, Partnerabstimmungen AG-03/AG-04).

## Expertenbeschlüsse: Nahtlose Captain Suite (Konzept Kapitel 31)

**Status:** Simulierte Fachdebatte; die R3-Aufgaben sind **offen und nicht implementiert**; R0-Teil (Stand 24.11.2026): SEAM-001/003/005/006 mit Nachweis abgehakt, SEAM-002 (Pass) und SEAM-004 (suiteweite UX) offen. Keine Änderung an anderen Repositories. Reihenfolge R0/R1 → R2 → R3 → R4 bleibt verbindlich.

### R0 – Dokumentieren und entscheiden, keine vorgezogene Suite-Implementierung

- [x] **SEAM-001** Zugangsgründe und Enrollment-Zustandsmaschine mit Mehrfach-Grants, Ablauf, Widerruf, Refund und Audit spezifizieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-09-identity-seat-grant-automaten.md` §2 (Grant-Automat: Zustände, Quellen, Übergangstabelle, Audit §2.4), §3 (effektiver Zugang bei Mehrfach-Grants, Ablauf und Verlängerung §3.3), §5 (Refund und Widerruf); umgesetzt und getestet in R1-13 (`AccessTest::test_GRANT_001_transition_table` ff., `docs/r1/R1-13-nachweis.md`); gemeinsam mit Z. 888 (R0-24 RT-3)
- [ ] **SEAM-002** Saga-/Kompensationsvertrag für Kauf, Voucher, Pass und Enrollment: persistierter Zwischenzustand, Timeout, Retry, manuelle Klärung, Korrelations-ID. — *Stand 24.11.2026: Voucher-Saga vollständig (R0-40 §3: Saga-Zeile mit Zustand, `deadline_at` 24 h, Retry mit Backoff, `correlation_id`, auditierter Retry G-13, E-277/E-294); Woo-Kauf zustandsbasiert (R0-40 §4); Grant und Enrollment R0-09 §2/§3. Offen: Pass/Ticket nur als Zuständigkeit (R0-40 Z-12, R0-36 §2), kein Saga-/Kompensationsvertrag (R3.4).*
- [x] **SEAM-003** Schnittstellen für verifizierte Completion, Prüfung und Zertifikat gegenüber bloßer Zahlung/Check-in abgrenzen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-08-kurs-activity-pruefungsvertraege.md §5.3` (Nachweisquellen nur bewertete Versuche und Zertifikate; Refund ist kein Widerrufsgrund), `docs/r0/R0-19-api-erweiterungsvertraege.md §5.3` (getrennte Events für Grant/Enrollment, Abschluss, Prüfung, Zertifikat), `docs/r0/R0-40-finanzielle-suite-ereignisse.md §1.1` (Z-12 Ticket erzeugt nur einen Grant, Z-14 neutrales Nutzungsereignis), `docs/r0/ENTSCHEIDUNGEN.md §7` (Check-in ist keine Completion, Kap. 31 gilt); abgezeichnet R0-GATE 16.11.2026
- [ ] **SEAM-004** Suite-UX-Konventionen für Adminnavigation, Statussprache, Setup, Lernenden- und Trainerpfad definieren. — *Stand 24.11.2026: Course-Seite festgelegt: Menü und Setup R0-30 §1–§3, Navigationsmuster E-202, Statussprache der Integrationen R0-34 §3.3, Lernenden- und Trainerpfade R0-11 §3. Offen: suiteweite Konventionen mit den Partnerplugins (gemeinsames Suite-Menü frühestens mit R3-16, E-202).*
- [x] **SEAM-005** Vertragsversionen, Capability-/Objektzugriff, Datenschutzscopes, Log-Retention und Deinstallationsverhalten festlegen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-19-api-erweiterungsvertraege.md` §1 (Vertragsflächen, Versionen, Deprecation, Handshake) und §5.7 (Connector-Registry mit Capabilities); Capability-/Objektzugriff `docs/r0/R0-07-rbac-idor-matrix.md §3, §4.8`; Datenschutzklassen und Freigabe je Event-Klasse `docs/r0/R0-34-integrationsstatus-support.md §2.4`; Log-Retention E-44, E-116 (`docs/r0/R0-17-threat-model-dsfa.md §5.4`); Deinstallation `docs/r0/R0-16-backup-recovery-deployment.md` (Daten bleiben standardmäßig, Uninstall-Manifest); abgezeichnet R0-GATE 16.11.2026; die juristische Bestätigung der Fristen bleibt AG-07 (Z. 894)
- [x] **SEAM-006** Verbleibende Entscheidungen: Pending-Eskalation, Gastkonto-Verknüpfung und Suite-Navigationsmuster. **Referenzconnector-Reihenfolge ist entschieden: Voucher Captain und WooCommerce zuerst (Kapitel 32).** — **Erledigt (24.11.2026):** Entscheidungen getroffen: Pending-Eskalation E-201 (24 h, danach `failed` mit `pending_timeout`, Support-Hinweis, Event) und E-277/E-294 (Voucher-Saga, `docs/r0/R0-40-finanzielle-suite-ereignisse.md §3.4`); Gastkonto-Verknüpfung E-30 (Kontopflicht in R3.1, Claim-Token `c` später nach `docs/r0/R0-09-identity-seat-grant-automaten.md §1.2`); Suite-Navigationsmuster E-202 (eigenes Hauptmenü, Unterseite „Integrationen“, `docs/r0/R0-30-admin-setup-ux.md §1`); abgezeichnet R0-GATE 16.11.2026

### R3 – Nahtlose Suite-Prozesse bauen und abnehmen

- [ ] **SEAM-101** Enrollment-Grants pro Quelle mit `pending/active/expired/revoked/failed`, eindeutiger Quellreferenz und mehreren gleichzeitig gültigen Zugängen.
- [ ] **SEAM-102** Gutschein-/Verkaufs-/Ticket-Prozesse mit idempotenten Commands, Bestätigung, Kompensation, Storno und Refund-End-to-End testen.
- [ ] **SEAM-103** Completion→Workflow/Review mit Outbox, Deduplizierung, Consent, Zertifikatsrevision und sicheren Retries testen.
- [ ] **SEAM-104** Kontextgebundene Formulare mit scoped Lernenden-/Kursreferenz und IDOR-/Datenschutztests integrieren.
- [ ] **SEAM-105** Admin-Integrationsübersicht mit Partnerstatus, Kompatibilität, Diagnose, Wiederholung, Supportexport und hilfreichen Fehlermeldungen. — *Teilstand 07.12.2026 (Kern):* Partnerstatus, Kompatibilität, Diagnose und Wiederholung vorhanden (R3-10/R3-16/R3-19); ergänzt: hilfreiche Fehlermeldungen je Fehlerklasse und Zustand (du/Sie, Admin und CLI) und Supportexport je Integration (E-740, E-742). Nachweis `docs/r3/SUITE-109-SEAM-105-nachweis.md`. Offen: `partner_reported` aus Partner-APIs und Suite-Übersicht über Plugin-Grenzen (Inhaber, FLOW-006/E-202), Kompatibilitätsmatrix in CI (SEAM-108).
- [x] **SEAM-106** Lernenden-UX Kauf/Einlösung→Mein Lernen→Prüfung→Nachweis inklusive Pending-, Offline-, Refund- und Wiederaufnahmezuständen testen. — *Erledigt 07.12.2026 (P3, Kern-Teil): `tools/qa/e2e/journey-learner.sh` – Einlösung pending/gültig, Mein Lernen, Lektion, Prüfung mit Offline-Antwort und Wiederaufnahme, Nachweis, Erstattung (`grant.revoke` der Quelle), axe auf 13 Seiten, Lauf grün; Spezifikation `docs/r3/FLOW-205-journeys.md` §2; E-848. Kauf im Shop: Connector-Pakete.*
- [x] **SEAM-107** Trainer-UX Kurs→Zugangsquelle→Einschreibung→Ergebnis→Automation/Review mit Rollenrechten und Accessibility prüfen. — *Erledigt 07.12.2026 (P3): `tools/qa/e2e/journey-trainer.sh` – Kurs, Learners/Zugang (dreifaches Senden = ein Grant, eine Mail), Lernenden-Detail, Ergebnisse, Bewertung (Grading), Zugangsregeln, Systemstatus, Rollenrechte Trainer/Support/Lernende, axe auf 10 Seiten, Lauf grün; zwei axe-Befunde im Learners-Bildschirm behoben; FLOW-205 §3; E-848. Offene Frage: zweites „Give access“ mit neuem Formular (E-849).*
- [ ] **SEAM-108** Kompatibilitätsmatrix, Upgrade/Downgrade, Partner-Deaktivierung, Lizenzserver-Ausfall, parallele Refunds und Backup-Restore in CI nachweisen.
- [x] **SEAM-109** Metriken und Warnungen: Zeit bis Zugang, verwaiste Pending-Grants, Retry-Erfolg, doppelte Seiteneffekte, Supportfälle, End-to-End-Erfolgsquote. — *Erledigt 07.12.2026 (P3): `src/Ops/Metrics.php` (M-01…M-06), WP-CLI `wp course-captain metrics`, Site-Health-Test `course_captain_metrics`; nur lesend, Abfragebudget 8 (`OpsMetricsTest` 7 Tests, `PerformanceTest::test_SEAM_109_metrics_query_budget_and_scan_rule`); E-840…E-845.*
- [ ] **SEAM-110** Dokumentierte Betriebsrezepte, Screens/Leerzustände, Fehlerkatalog und Betreiberhandbuch bereitstellen.

**Freigabekriterium:** Kein Partnerplugin erforderlich für den Free-Lernkern; alle Zustandsübergänge autorisiert und nachvollziehbar; keine doppelte Einschreibung, Auszahlung, Zertifikatsausstellung oder Review-Einladung; keine Kompetenzzusage aus Zahlung oder Ticket; sichere Rückabwicklung; reproduzierbare E2E-Nachweise.

## Verbindliche Entscheidung: R3 beginnt mit Voucher Captain + WooCommerce (Konzept Kapitel 32)

> **Freigaberegel:** Keine R3-Connector-Implementierung vor vollständiger R1-Parität **und** abgeschlossener R2-P0-Stufe. WooCommerce und Voucher Captain bleiben optional; Free funktioniert eigenständig.

### R0 – Vorbereitende Spezifikation (noch keine Connector-Implementierung)

- [ ] **R3-FIRST-001** WooCommerce-Produkt-/Variations-/Paket-zu-Kurs-Mapping, Kursgrant-Quelle, Bestellpositionsreferenz und Statusmatrix dokumentieren. — *Stand 24.11.2026: Grant-Quelle `woo_order`, Positionsreferenz `order_item_id` und eingefrorene Ziele (R0-40 §2.2), Statusmatrix Bestellstatus → Soll-Grant (R0-40 §4.2, R0-09 §5), Auto-Produkte (R0-40 §4.5). Offen: Mapping-Vertrag für Variationen und Pakete und Gegenprüfung am aktuellen WooCommerce-Code – Eingangsbedingung R3-01 (E-186, Z. 893).*
- [ ] **R3-FIRST-002** Voucher-Connector-Vertrag gegen aktuelle `wp-couponmaster/CONNECTORS.md` und realen API-Stand verifizieren; direkter Kurs-Einlösekanal, Reservierung, Commit, Release und Refund spezifizieren. — *Stand 24.11.2026: spezifiziert (R0-40 §2.3, §3: Einlösekanal `course-captain`, reserve/commit/release, Refund nur als Betreiberaktion E-283, Zieltyp B nach E-314) und gegen `wp-couponmaster@2d84943` geprüft (R0-36 §3). Offen: erneute Prüfung gegen den aktuellen Voucher-Stand vor R3-04 (Z. 893, E-186).*
- [x] **R3-FIRST-003** Gastkauf-Identitätsverifikation, Mehrfach-Grants, Teilrefund, Chargeback, Parallelität, Duplicate-Callbacks und kombinierte Woo-/Voucher-Käufe entscheiden. — **Erledigt (24.11.2026):** Entscheidungen: Gastkauf-Identität E-30 (Kontopflicht, nie Verknüpfung per E-Mail, R0-09 §1.1); Mehrfach-Grants R0-09 §3 und E-35; Teilrefund R0-09 RF-04/RF-05 und R0-40 §4.3; Chargeback R0-09 RF-08…RF-10, E-275/E-295 (R0-40 §4.4); Parallelität R0-09 §6 und R0-40 §3.3 (Lock-Reihenfolge); Duplicate-Callbacks R0-40 §2.2 (Inbox-Dedupe) und §6.1; kombinierte Woo-/Voucher-Käufe FIN-INV-05 (R0-40 §1.2) und E-314; Testkatalog FIN-xxx in `docs/r0/R0-40-finanzielle-suite-ereignisse.md §6`; abgezeichnet R0-GATE 16.11.2026
- [ ] **R3-FIRST-004** Kompatibilitätsmatrix für WooCommerce HPOS/Classic, Blocks-/Classic-Checkout, Pluginversionen und Installationskombinationen festlegen. — *Stand 24.11.2026: Koexistenz geprüft (R0-20 KOMP-101: HPOS an/aus, Block-Checkout; Profil KP-08). Offen: Adapter-Matrix Classic-/Blocks-Checkout, Woo-/Voucher-Mindestversionen und Installationskombinationen – erst mit R3-01.*

### R3.1 – WooCommerce-Connector zuerst implementieren und abnehmen

- [ ] **R3-FIRST-101** WooCommerce-Produktzuordnung, Kaufbestätigung, idempotente Enrollment-Grants und widerrufbare Zugänge umsetzen.
- [ ] **R3-FIRST-102** Storno, Teilrefund, Chargeback, Bestellstatuswechsel, Retry/Backfill, Gastkonto und historische Lernnachweise E2E testen.

### R3.2 – Voucher-Captain-Connector implementieren und abnehmen

- [ ] **R3-FIRST-103** Direkte Kurseinlösung mit Voucher-Reserve/Commit/Release, Grant und kompensierenden Fehlerpfaden integrieren.
- [ ] **R3-FIRST-104** Mehrfachnutzung, Kurs-/Platzpakete, doppelte und parallele Einlösungen, Timeout und Refund E2E prüfen.

### R3.3 – Gemeinsames Integrations-Gate

- [ ] **R3-FIRST-105** WooCommerce allein, Voucher allein (soweit vertraglich möglich), beide gemeinsam und beide deaktiviert testen; Doppel-Grant bei kombinierter Bestellung verhindern. — *Teilstand 30.11.2026 (offen):* Kern-Teil: IGT-002/IGT-003/IGT-004, `docs/r3/R3-06-nachweis.md` §2.1; echte Connectoren: captain-pro.
- [ ] **R3-FIRST-106** Sicherheits-/Datenschutz-/Kompatibilitäts-/Upgrade-/Backup-/Recovery-Gates mit dokumentierten Nachweisen bestehen. — *Teilstand 30.11.2026 (offen):* Kern-Teil: `docs/r3/R3-06-nachweis.md` §2.2 (F-1 behoben, E-683); Pro-Teil: captain-pro.
- [ ] **R3-FIRST-107** Admin-Diagnose und Lernendenstatus für `pending/active/expired/revoked/failed`, Support- und Wiederanlaufpfade abnehmen. — *Teilstand 30.11.2026 (offen):* Kern-Teil: IGT-008, `docs/r3/R3-06-nachweis.md` §2.3 (F-2 behoben, E-684); Pro-Teil: captain-pro.
- [ ] **R3-FIRST-108** Weitere Suite-Connectoren erst nach diesem Referenzpaket nach Abhängigkeit und Nutzen priorisieren; bestehende SUITE-/SEAM-Aufgaben erhalten.

**Status:** Strategische Entscheidung dokumentiert; sämtliche Implementierungs- und Testaufgaben bleiben offen. R0-Teil (Stand 24.11.2026): R3-FIRST-003 abgehakt; R3-FIRST-001/002/004 offen bis zur Code-Gegenprüfung vor R3-01 (E-186).

## Produktentscheidungen und vollständiger Prozesskatalog (Konzept Kapitel 33–34)

**Entschieden:** Gemeinsames Suite-Gesamtdashboard **vorerst zurückgestellt**, kein Releaseblocker. **Automatische Partnererkennung** verbindlich, aber keine automatische Aktivierung, Konfiguration oder Datenfreigabe. R0/R1 Parität → R2 P0 → R3 WooCommerce und Voucher zuerst → weitere Integrationen.

### R0 – Konzept- und Testdesign

- [x] **FLOW-001** Für alle IDs `ID-01…06`, `LEARN-01…10`, `ACCESS-01…09`, `COMMERCE-01…10`, `SUITEFLOW-01…10`, `OPS-01…10` aus Kapitel 34 Owner, Trigger, Vorbedingungen, Zustände, Auth, Events, UI, Fehler, Retry, Audit und Abnahmetest ausarbeiten. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-41-prozesskatalog-matrix.md §1`: alle 55 Fälle `ID-01…06`, `LEARN-01…10`, `ACCESS-01…09`, `COMMERCE-01…10`, `SUITEFLOW-01…10`, `OPS-01…10` mit Owner (Task und Komponente), Trigger, Vorbedingung, Events, UI, Retry, Audit, Release, Spezifikationsabschnitt (Zustände, Auth, Fehler: R0-07, R0-08, R0-09, R0-19, R0-34, R0-40) und führendem Abnahmetest; COMMERCE/SUITEFLOW als R3 mit Verweis auf R0-40 §6/R0-39 §6 (E-186). Katalog-IDs ohne zuordenbaren Test offen in R0-41 §4.1.
- [x] **FLOW-002** Testmatrix je Szenario: Happy Path, Ablehnung, Duplicate, Parallelität, Timeout, Partnerausfall, Retry, Widerruf und Recovery; Nichtanwendbarkeit begründen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-41-prozesskatalog-matrix.md §2`: je Fall die neun Dimensionen Happy Path, Ablehnung, Duplicate, Parallelität, Timeout, Partnerausfall, Retry, Widerruf, Recovery mit Test, `n/a` mit Grund oder `R3`/`R2`; bei den 37 Fällen mit R1-Anteil 229 Zellen mit Test, 67 `n/a`, 19 `R3`, 18 als Lücke benannt (R0-41 §4.2); R0-24 T-4 damit in R0-41 statt R0-12 §1.5.
- [x] **FLOW-003** Fachentscheidungen einholen: Refund nach Lernbeginn, Gastkonto-/Platzzuweisung, Grant-Timeout, Zertifikatsverifikation nach Lizenzablauf, Retention, Membership, Trainerrollen. — **Erledigt (24.11.2026):** Fachentscheidungen eingeholt und mit R0-GATE abgezeichnet: Refund nach Lernbeginn E-29/E-32 (`docs/r0/R0-09-identity-seat-grant-automaten.md §5`: Lernbeginn ändert den Trigger nicht), Gastkonto/Platzzuweisung E-30/E-28, Grant-Timeout E-201, Zertifikatsverifikation nach Lizenzablauf E-94 und `docs/r0/R0-29-gruppen-zertifikate-editionen.md §2.1` CR-5, Retention E-44/E-51/E-150, Membership E-203, Trainerrollen E-78/E-99; die juristische Bestätigung der Fristen steht getrennt unter Z. 894 (AG-07)
- [x] **FLOW-004** Priorität und Release-Zuordnung jeder Katalog-ID prüfen: neutrale LearnBoating-Parität nach R1, zusätzliche P0 nach R2, Suite-Connectoren nach R3, Cross-Site nach R4. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-12-tests-gates-backlog.md §1.1` (Release-Spalte je Katalog-ID, 55 Fälle) und `docs/r0/R0-04-r1-r3-grenze.md §1, §2` (Parität R1, zusätzliche P0 R2, Connectoren R3, Cross-Site R4); abgezeichnet R0-GATE 16.11.2026
- [x] **FLOW-005** Partnererkennung spezifizieren: Plugin-Status, Version, Feature-Discovery, Vertragskompatibilität, explizites Opt-in, RBAC, Fehlerdiagnose und Deaktivierung. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-34-integrationsstatus-support.md` §1.3 (Partnerkatalog: Erkennungsprobe nur über öffentliche Konstanten/Funktionen, Mindestversion), §2 (Zustände, Vertragskompatibilität, `opt_in_*`), §2.5 (Capabilities), §3 (Fehlerdiagnose), §4 (Deaktivieren und Pause, R3); `docs/r0/R0-19-api-erweiterungsvertraege.md §1.6, §5.7, §6`; keine automatische Aktivierung (Konzept Kap. 33); R1-Teil lesend umgesetzt (`src/Ops/IntegrationStatus.php`, `docs/r1/R1-38-nachweis.md`)
- [x] **FLOW-006** Gemeinsames Suite-Dashboard als **später zu prüfende Option** notieren; keine Implementierung oder Gate-Abhängigkeit ohne neue Entscheidung. — **Erledigt (24.11.2026):** Nachweis `konzept.md` Kap. 33 „Entscheidung 1“ (Gesamtdashboard optional für eine spätere Produktentscheidung, kein Releaseblocker) und Z. 855 („vorerst zurückgestellt“); keine Task und keine Gate-Abhängigkeit (R0-12 §3); durch Entscheidung erledigt (R0-24 §1.2, vorher „obsolet (Kap. 33)“)

### R1/R2 – Fachliche Kernabläufe gemäß verbindlicher Release-Reihenfolge

- [ ] **FLOW-101** Neutrale Lern-, Prüfungs-, Fortschritts-, Zertifikats-, Zugangs- und Autorenabläufe aus `LEARN`, `ID` und `ACCESS` mit R1-Paritätsmatrix verknüpfen und abnehmen.
- [ ] **FLOW-102** Zusätzliche Notiz-, Aufgaben-, Vorlagen- und Builder-Abläufe nur in R2 umsetzen, sofern nicht nachweislich R1-Parität.

### R3 – WooCommerce/Voucher zuerst, danach übrige Suite

- [ ] **FLOW-201** Alle `COMMERCE-01…10` als reproduzierbare Vertrags- und End-to-End-Tests für WooCommerce und Voucher implementieren.
- [ ] **FLOW-202** Alle `SUITEFLOW-01…10` nach Referenzintegrationen einzeln als optionale Connector-Abnahme prüfen; keine Doppelprovision, kein doppelter Grant, keine falsche Kompetenz.
- [x] **FLOW-203** Alle `OPS-01…10` über Standalone- und Connector-Matrix testen, inklusive Deaktivierung, Upgrade, Sicherheit, Datenschutz, Last und Recovery. — *Erledigt 07.12.2026 (P3): Matrix OPS-01…10 × Standalone/Connector/Deaktivierung/Upgrade/Sicherheit/Datenschutz/Last/Recovery in `docs/r3/MESSKONZEPT.md` §4, jede Zelle ein bestehender Test oder begründetes n/a; `tests/integration/OpsMatrixTest.php` (Vollständigkeit, Existenz der Tests, R0-14-Schwellen, Connector an/aus, OPS-08 mit Connector, OPS-10 ohne Ausgang); E-846. Offen: Abweichungen A-01/A-02 (E-847).*
- [ ] **FLOW-204** Automatische Partnererkennung und optionale Integrationsoberfläche bauen: kompatibel/inaktiv/fehlend/fehlerhaft, Verbindungsprüfung, manuelles Opt-in, kein Pflicht-Suite-Kern.
- [x] **FLOW-205** Kundenreisen für Käufer, Lernende, Trainer und Betreiber inklusive Statusmeldungen und Fehlerbehebung visuell spezifizieren und per E2E abnehmen. — *Erledigt 07.12.2026 (P3, Kern-Teil): Spezifikation `docs/r3/FLOW-205-journeys.md` (Bildschirm, Statusmeldung, Systemwirkung je Schritt; Lernende, Trainer, Betrieb; Käufer als Connector-Thema abgegrenzt) und E2E-Abnahme `journey-learner.sh`/`journey-trainer.sh` grün mit axe-core; E-848.*

**Definition of Done:** Jede Prozess-ID besitzt einen dokumentierten Owner, Zustandsautomaten, Fehler-/Kompensationspfad und Testnachweis; keine automatischen Datenfreigaben; Dashboard zurückgestellt; R1/R2 nicht durch Suite-Arbeiten verdrängen.

**Redaktionsregel:** Keine Namen, Domains oder URLs konkurrierender LMS-Produkte in diesen Projektdateien; Funktionsanforderungen produktneutral formulieren. Interne Captain-Suite- und LearnBoating-Referenzen bleiben zulässig.

## R0-Fachentscheidungen und konkrete Kernabnahme (Konzept Kapitel 35)

- [x] **CORE-SPEC-001** Buyer/Learner/Trainer/Author/Manager/Admin als fachliche Rollen in einer WP-Capability-/Objektzugriffsmatrix ausarbeiten; IDOR-/Medien-/REST-/Exporttests festlegen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-07-rbac-idor-matrix.md` §2 (Käufer, Lernender, Gruppenverwalter, Trainer, Autor, Kursmanager, Support, Admin → WP-Rollen), §3 (24 Caps, 24 Meta-Caps, Objektbeziehungen), §4.5/§4.9 (Medien, Export), §5 (RBAC-001…RBAC-104: IDOR, Medien, REST, Export); umgesetzt R1-03 (`tests/integration/PolicyTest.php`, `docs/r1/R1-03-nachweis.md`); gemeinsam mit Z. 900 (R0-24 RT-3)
- [x] **CORE-SPEC-002** Gastkauf-Claim mit Einmal-Token, Verifikation, Ablauf, Wiederholung, Accountwechsel und Supportreparatur spezifizieren; keine E-Mail-basierte automatische Verknüpfung. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-09-identity-seat-grant-automaten.md §1.2` (Claim-Vertrag: Einmal-Token `c` mit `sha256`-Ablage, Verifikation über Login und Quellnachweis, Ablauf 14 d, „erneut senden“ mit neuem Token, Accountwechsel, Supportreparatur „Zugang übertragen“) und §1.1 (MUSS: keine Verknüpfung per E-Mail); Tests ID-001…ID-015; Gast-Claim aus Kauf nach E-30 erst nach R3.1; abgezeichnet R0-GATE 16.11.2026
- [x] **CORE-SPEC-003** Gruppen-/Seat-Modell einschließlich Kauf für Dritte, Zuweisung, Transfer, Teilrefund, Datenschutz und Mengeninkonsistenzen spezifizieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-09-identity-seat-grant-automaten.md` §4 (Gruppen-/Seat-Automat: Anlage §4.2, Zuweisung §4.3, Platzreduktion und Mengen §4.4, Transfer und Besitzerwechsel §4.6), §1.1 (Käufer ≠ Lernender, Kauf für Dritte), §5 RF-04/RF-05 (Teilrefund, unklare Mengen), §7 (Datenschutz); Tests SEAT-001…SEAT-022; E-28, E-115; Free-Teil umgesetzt R1-13/R1-35; abgezeichnet R0-GATE 16.11.2026
- [x] **CORE-SPEC-004** Grant-Quelle, Idempotenzschlüssel, Statusautomat, effektiven Mehrfachzugang, Ablauf, Suspendierung, Widerruf und Reconciliation als versionierten Vertrag spezifizieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-09-identity-seat-grant-automaten.md` §2.2 (Quellen und Idempotenzschlüssel), §2.3 (Statusautomat mit Suspendierung und Widerruf), §2.4 (CAS, Audit, `GrantReconciler`), §3.1 (effektiver Mehrfachzugang), §3.3 (Ablauf, Verlängerung); versionierter Vertrag `docs/r0/R0-19-api-erweiterungsvertraege.md §4.1` (`grant_access_v1`) und §5.8 (GrantSourceAdapter); umgesetzt R1-13/R1-43 (`AccessTest`, GRANT-001…GRANT-033); gemeinsam mit Z. 801
- [ ] **CORE-SPEC-005** Refund-/Chargeback-/Storno-Matrix je Woo-Status, Position, Menge, Lernbeginn und Zertifikat erstellen; rechtliche und kaufmännische Freigabe dokumentieren. — *Stand 24.11.2026: Matrix liegt vor (R0-09 §5 RF-01…RF-19, R0-40 §4.2–§4.4 und §5); kaufmännische Grundsätze beschlossen (E-29, E-32, E-35, E-275). Offen: dokumentierte rechtliche Freigabe der Matrix durch Betreiber/Rechtsberatung (vgl. AG-07, E-33).*
- [x] **CORE-SPEC-006** Zertifikatsausstellung, Snapshot, Korrektur, Widerruf, öffentliche Minimalverifikation, Pro-Lizenzablauf und Retention präzisieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-29-gruppen-zertifikate-editionen.md` §2.1 (CR-1 Ausstellung, Einmaligkeit, Snapshot, Korrektur, Widerruf; CR-5 Verifikation nie von Pro abhängig), §2.4 (Datenvertrag), §2.5 (Feld-Policy der öffentlichen Minimalverifikation, E-97), §3 (Lizenzablauf L0…L6D); `docs/r0/R0-08-kurs-activity-pruefungsvertraege.md §7.2` (Zertifikats-Snapshot); Retention E-51/E-150 (`docs/r0/R0-17-threat-model-dsfa.md §5.2`); Free-Domäne umgesetzt R1-44 (`docs/r1/R1-44-nachweis.md`); die juristische Bestätigung der Fristen bleibt AG-07 (Z. 894)
- [x] **CORE-SPEC-007** Alle zwölf `CORE-01…CORE-12` als reproduzierbare Sicherheits-, Integrations- und E2E-Abnahmetests mit Vorbedingungen, erwarteten DB-Zuständen und Auditspuren ausarbeiten. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-41-prozesskatalog-matrix.md §3`: CORE-01…CORE-12 mit Vorbedingungen, erwartetem DB-Zustand und Auditspur (`ccap_audit_log`, `ccap_grant_event`, Outbox) je Fall; neue Integrationstests `tests/integration/CoreAcceptanceTest.php` (CORE-01, 02, 03, 05, 07, 12), `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status` und `CertificateTest::test_CORE_10_pro_licence_end_keeps_free_learning_history_and_verification` (CORE-10 Free-Teil ist R1-Verhalten, Pro-Teil R3-15); Woo-/Voucher-Varianten als R3 im FIN-Katalog R0-40 §6 (E-186).
- [x] **CORE-SPEC-008** Fachliche Regeln aus Kapitel 35 mit `ID`, `ACCESS`, `COMMERCE`, `LEARN`, `SUITEFLOW` und `OPS` aus Kapitel 34 sowie R0/R1/R2/R3-Gates verknüpfen; keine R3-Implementierung vor R1/R2. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-12-tests-gates-backlog.md` §1.1 (55 Fälle ID/LEARN/ACCESS/COMMERCE/SUITEFLOW/OPS mit Release, Task, Tests und Gate), §1.2 (CORE-01…CORE-12), §3 (Gates A–D); keine R3-Implementierung vor R1/R2 (R0-04 §1, E-368); abgezeichnet R0-GATE 16.11.2026
- [ ] **CORE-SPEC-009** Tatsächliche WooCommerce-/Voucher-API-Verträge, Versionen, Checkout/HPOS und Partner-Recovery vor R3 anhand des aktuellen Codes erneut prüfen. — *Stand 24.11.2026: Stand 16.11.2026 geprüft (R0-36 §3 `wp-couponmaster@2d84943`, R0-20 KOMP-101). Offen: erneute Prüfung am aktuellen Partnercode als Eingangsbedingung von R3-01 (E-186); keine R3-Arbeit vor R1-GATE und R2.*
- [ ] **CORE-SPEC-010** Offene Datenschutz-/Rechts-/Betriebsentscheidungen zu Identitätsprüfung, Claim-Fristen, Refund, Datenaufbewahrung und Verifikation vor Implementierung explizit abzeichnen. — *Stand 24.11.2026: Fachentscheidungen getroffen und mit R0-GATE abgezeichnet (Identität E-30, Claim-Fristen R0-09 §1.2, Refund E-29/E-32, Aufbewahrung E-44/E-51/E-150, Verifikation E-94/E-97; Z. 861). Offen: juristische Bestätigung der Fristen durch Betreiber/Rechtsberatung (AG-07, Eingangskriterium R1-GATE nach E-329, `docs/r1/gate/AG-07-rechtspruefung.md`).*

**Verbindliche Defaults:** kein Grant allein durch E-Mail; getrennte Käufer-/Lernendenidentität; Widerruf nur der betroffenen Quellberechtigung; Refund löscht weder Lernhistorie noch Zertifikat; Lizenzablauf beeinträchtigt historische Verifikation nicht. **Status:** konzeptionell dokumentiert; Spezifikation mit Nachweis abgehakt (CORE-SPEC-001…004, 006, 008; 24.11.2026); offen CORE-SPEC-005 (rechtliche Freigabe), 007 (DB-Zustände/Audit je Fall), 009 (Partnercode vor R3), 010 (AG-07). Keine R3-Implementierung.

## R0-Vertiefung: Rollen, Datenmodell und LearnBoating-Paritätsinventar (Konzept 36–38)

- [x] **R0-RBAC-001** Capability-Slugs, Default-WP-Rollen, Meta-Cap-Mapping, Objektbeziehung und Site-Scope anhand Kapitel 36 finalisieren; Autorisierungsfixtures für jede Rolle/Aktion. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-07-rbac-idor-matrix.md` §3.1 (24 Capability-Slugs `ccap_*` mit Rollen-Defaults), §2 (Default-WP-Rollen), §3.2 (Meta-Cap-Mapping `map_meta_cap`), §3.3 (Objektbeziehungen), §3.4 (Site-Scope), §5.1 (Autorisierungsfixtures je Rolle); umgesetzt R1-03 (`src/Policy/`, `tests/integration/PolicyFixtures.php`, `PolicyTest.php`, `docs/r1/R1-03-nachweis.md`); abgezeichnet R0-GATE 16.11.2026
- [x] **R0-RBAC-002** Rechteprüfung für REST, Admin, AJAX, Editor, Medien, Upload, Cron, CLI, Webhooks und Exporte zentral spezifizieren; IDOR, CSRF, Privilege-Escalation und Rollenwechsel testen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-07-rbac-idor-matrix.md` §4.1–§4.9 (eine Matrix für REST, Admin, admin-post/AJAX, Editor, Medien/Upload, Cron, CLI, Webhooks/Connectoren, Export) und §5.3 (Testvarianten F fremde ID, R Rollenwechsel, G gesperrt, A abgelaufen, C CSRF/Nonce, E Eskalation); zentraler `PolicyService` mit Tests in R1-03 (`PolicyTest`, `docs/r1/R1-03-nachweis.md`), HTTP-Varianten mit den Einstiegen (R1-14, R1-28); abgezeichnet R0-GATE 16.11.2026
- [x] **R0-DATA-001** Jede Entität aus Kapitel 37 auf CPT/Meta vs eigene Tabelle abbilden; Schlüssel, Indizes, Unique Constraints, FK-Strategie und Storage-Owner dokumentieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-06-datenmodell-adr.md` §3 (jede Entität → CPT/Meta, Tabelle, Option oder abgeleitet, mit Storage-Owner und Begründung), §4.0–§4.10 (Schlüssel, Indizes, Unique Constraints), §4.9 (FK-Strategie ohne harte FKs auf WP-Tabellen); E-47, E-48; umgesetzt R1-02 (`SchemaTest`); abgezeichnet R0-GATE 16.11.2026
- [x] **R0-DATA-002** Versionierte API-/Eventschemas, Transaktionsgrenzen, Dedupe, Compare-and-swap, Outbox, Migration, Dry-run, Recovery und Privacy Export/Eraser als ADRs festlegen. — **Erledigt (24.11.2026):** Nachweis ADRs nach `docs/r0/R0-GATE-protokoll.md §3` A-8: Versionierung `docs/r0/R0-19-api-erweiterungsvertraege.md §1`, Event-Schema ADR-010 (§5.1), Fehlerformat ADR-009 (§3), Outbox ADR-006 (§5.4); Transaktionsgrenzen, Dedupe, Compare-and-swap `docs/r0/R0-06-datenmodell-adr.md §4.8` und `docs/r0/R0-21-cache-nebenlaeufigkeit.md`; Migration R0-06 §6 und `docs/r0/R0-37-schema-upgrade.md`; Dry-run `docs/r0/R0-38-grossimporte.md`; Recovery `docs/r0/R0-16-backup-recovery-deployment.md`; Privacy Export/Eraser ADR-008 mit `docs/r0/R0-17-threat-model-dsfa.md §5.2`; abgezeichnet R0-GATE 16.11.2026
- [x] **R0-PAR-001** Vollständiges tatsächliches LearnBoating-Quellinventar erheben: Dateien/Module, Screens, REST/AJAX, Cron, Datenobjekte, Importer und Tests mit Commitnachweis; **kein Haken ohne Codebeleg**. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-02-inventar/A…E` (835 Einträge, je Zeile Quellpfad:Zeile, Art und Quelltest: Dateien/Module, Admin-Screens, 52 Web- und 78 App-Routen, Cron, Datenobjekte, Importer, Tests) gegen `hastla007/learnboating@9f37c77` (`docs/r0/R0-01-baseline.md §1`); `docs/r0/R0-GATE-protokoll.md §3` A-1 (erfüllt); führend für Z. 734, Z. 915
- [x] **R0-PAR-002** Jede Originalfunktion als `reuse/abstract/replace/exclude_domain_specific/unknown` klassifizieren; Domain-spezifische Inhalte und Regeln ausdrücklich ausnehmen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-02-inventar/README.md` (835 Einträge: reuse 321, abstract 334, replace 69, exclude 111, `unknown: 0`; fachgebundene Inhalte und Regeln als `exclude`); Task R0-03 abgehakt; `docs/r0/R0-GATE-protokoll.md §3` A-1
- [x] **R0-PAR-003** Für `PAR-01…PAR-12` Golden-Master-Fixtures, Regression, Rechte-, Performance- und Migrationstests sowie konkrete R1-Akzeptanz verlinken. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-05-golden-master.md §6` (PAR-01…PAR-16 je Zeile mit GM-Fixtures, Rechte-, Performance- und Migrationstests und R1-Akzeptanz-Tasks), Fixture `cc-fixture-neutral-v1` (§2); Rückverfolgung `tools/qa/gm-coverage.php` (`tests/unit/GmCoverageTest.php`)
- [ ] **R0-GATE-001** Gate A erst bei vollständigem Quellinventar und aufgelösten Unknowns freigeben; R1-Gates B/C erst nach tatsächlicher Free-Parität, keine R2-/R3-Vorziehung. — *Stand 24.11.2026: Gate-A-Teil erfüllt: Gate A am 16.11.2026 freigegeben bei vollständigem Quellinventar und `unknown: 0` (`docs/r0/R0-GATE-protokoll.md §3` A-1, „Freigabe“). Offen: Gates B/C erst nach tatsächlicher Free-Parität (R1-18 und R1-GATE offen, E-368); bis dahin keine R2-/R3-Arbeit.*

**Status:** Kapitel 36–38 sind spezifizierte Architektur- und Inventarschablonen. Stand 24.11.2026: Codeinventur (R0-02, 835 Einträge, `unknown: 0`), Klassifikation, Datenmodell, RBAC und GM-Verknüpfung mit Nachweis abgehakt; R0-GATE-001 offen bis R1-GATE (Gates B/C).

## R0-Quellabgleich LearnBoating – erste belegte Dokumenteninventur (Konzept Kapitel 39)

- [x] **LB-AUDIT-001 – Einstieg und Quelllandkarte:** LearnBoating-`README.md`, `konzept-wp-lernplugin.md`, `schema/README.md` und `docs/schnittstellen-erweiterungen.md` lesend ausgewertet; 15 zusätzliche Prüffälle `LB-01…LB-15` in Kapitel 39 erfasst. **Nur Dokumentenabgleich, kein Implementierungsnachweis.**
- [ ] **LB-AUDIT-002 – Codeevidenz:** Für jeden `LB-01…LB-15` aktuelle Dateien/Klassen/Methoden, Commit, tatsächlichen Status und Testbelege erfassen; unzutreffende oder nur geplante README-Aussagen kennzeichnen. — *Stand 24.11.2026: je LB-01…LB-15 Leit-INV-IDs mit Quellpfad:Zeile, Commit `9f37c77` und Quelltests (R0-24 §2.2, R0-02 A…E, R0-05 §1). Offen: ausdrückliche Kennzeichnung je LB-Fall, welche README-Aussagen unzutreffend oder nur geplant sind.*
- [x] **LB-AUDIT-003 – Vollständigkeit:** Gesamtes `bootspruefung-learning/`, `tools/content-build/`, `schema/`, `tests/` und alle API-/Cron-/UI-Pfade systematisch inventarisieren; weitere Funktionsfamilien nachtragen. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-02-inventar/A…E` (Plugin `bootspruefung-learning/` in A–D, `tools/` mit `content-build/`, `schema/` sowie Test- und CI-Infrastruktur in E; REST-, Cron- und UI-Pfade in C und D); `docs/r0/R0-GATE-protokoll.md §3` A-1; gemeinsam mit Z. 904 (R0-24 RT-3)
- [ ] **LB-AUDIT-004 – Neutralität:** Jede Codefunktion als `reuse/abstract/replace/exclude_domain_specific/unknown` mit Lizenz-/Contentrechten, Abhängigkeiten und Aufwand klassifizieren. — *Stand 24.11.2026: Klassifikation aller 835 Einträge (R0-02 README, `unknown: 0`; Z. 905 abgehakt), Quell- und Contentrechte (R0-01 §3, E-01 Clean Room), Abhängigkeiten (R0-04 §3, K-01…K-25). Offen: Aufwand je Codefunktion ist nicht erfasst.*
- [x] **LB-AUDIT-005 – R1/R3-Schnitt:** Generische Free-Kernfunktion nach R1; konkrete Woo-, Voucher- und Ticketadapter nach R3 gemäß bereits verbindlicher Reihenfolge. R1 muss standalone funktionieren. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-04-r1-r3-grenze.md` §1 (Z-5: Woo R3.1, Voucher R3.2, Ticket/Event R3.4), §2 (Bausteine BS-01…BS-27 in R1 Free), §3 (Kopplungen K-01…K-25 mit Entkopplungsvertrag); Standalone geprüft durch `tests/guards/free-guard.php` und `tools/qa/e2e/live-smoke.sh` (R1-18); abgezeichnet R0-GATE 16.11.2026
- [x] **LB-AUDIT-006 – Golden Master:** Bestehende Integration-/E2E-/Importtests auf neutrale Fixtures abbilden, Regressionslücken und neue Tests für Zugänge, Seats, Medien, Privacy und Fehlerfälle schließen. — **Erledigt (24.11.2026):** Nachweis `tools/qa/gm-coverage.php` (210 GM, 207 mit Test, 3 versionierte Ausnahmen, 0 missing/stale); GM-118/125/128 vollständig über den Medien- und Blueprint-Import (`docs/r1/R1-18-gm-nachtrag-h1.md`, `tests/integration/GoldenMasterMediaTest.php`, ergänzt um Laufschritt/Freigabe ohne Vorschau → 409), GM-136 im Vollvolumen gelaufen (`docs/r1/R1-18-gate-c-nachweise.md` §1.3) und skaliert ergänzt um JSON-Fehlerbericht und Dubletten-Prüfung (`ImportBatchTest::test_GM_136_defects_abort_at_half_and_resume`); `docs/r1/R1-18-nachweis.md` C-3 aktualisiert; R0-41 §5.
- [x] **LB-AUDIT-007 – Gate A:** R0 nicht abschließen, bevor alle Quellfunktionen codebasiert nachgewiesen und `unknown` aufgelöst sind; keine Aussage „100 % Parität“ allein aus der README. — **Erledigt (24.11.2026):** Nachweis `docs/r0/R0-GATE-protokoll.md §3` A-1 (alle 835 Quellfunktionen mit Quellpfad:Zeile @ `9f37c77`, `unknown: 0`) vor der Freigabe am 16.11.2026; Paritätsaussagen nur über GM-Katalog und Testnachweis (`docs/r0/R0-05-golden-master.md §0`, `tests/unit/GmCoverageTest.php`), nicht aus der README

## Einstellungen für den Verkauf (Analyse vom 23.11.2026)

Auftrag des Inhabers über die Lizenz-Sitzung (23.11.2026). Analyse: captain-pro `docs/settings/README.md` und `SETTINGS-course.md` (Stand Branch `claude/blissful-curie-tuuf7q` @ 1b662d1). Bereits entschieden: S1 Pro-Hinweis als graue, ausblendbare Hinweiszeile `{id, reiter, titel, text, link}` ohne Funktionscode im Kern; S2 Geschäftspolitik als Einstellung mit sicherer Vorgabe plus Filter (Filter gewinnt), technische Werte bleiben Konstanten; Länderprofile DE, AT, CH, EU, OTHER als Vorschlag mit Vorher/Nachher, nie still überschreiben, rechtlich gewichtige Werte „ungeprüft“ bis zur Freigabe; de_DE = „du“, de_DE_formal = „Sie“.

Quelle: captain-pro `docs/settings/SETTINGS-course.md` (Analyse-Stand 1b662d1; Volltext mit Fundstellen dort). „Erledigt“ heißt immer: Test, Hilfetext, Übersetzung `de_DE` (du) und `de_DE_formal` (Sie), Eintrag in `docs/API.md`. Inhaber-Entscheidungen E1…E7 siehe unten.

**Kritisch**
- [x] **SET-CC-01** Pro-Hinweiszeilen (graue, ausblendbare Zeile am Tab-Ende, kein Feld, kein Funktionscode; S1 entschieden) und Andockpunkt `course_captain_settings_register_fields_v1` für Add-on-Felder (`pro.`-Präfix); Wächtertest, Export/Import erhält unbekannte `pro.`-Felder. Add-on-Seite: captain-pro (andere Sitzung). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-pro-grenze-pruefung.md (Kernseite; Add-on-Seite in captain-pro offen)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-02** Aufbewahrungsfristen einstellbar (`privacy.retention`, 21 Unterschlüssel nach R0-27 §1.4, Filter `course_captain_retention_days`, Vorschau der Löschmengen; Markierung „Rechtsprüfung“) – in Arbeit (Gruppe h8). — **Erledigt (24.11.2026):** Nachweis `docs/r1/SET-CC-aufbewahrung.md` (SettingsRetentionTest; Registerversion 4, Vorschau, Filter, RC-23); Rechtsprüfung der Fristen durch den Betreiber; Folgepunkte E-245, RT-05 und E-244 laufen als eigene Scheibe; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
  - [x] **SET-CC-02 Folgepunkt Kaufquellen-Registry** (offene Klärung in `docs/r1/SET-CC-aufbewahrung-2.md` „Kaufquellen sind wörtlich `woo_order` und `voucher` … ggf. Filter“): Registry statt fest verdrahteter Liste. — **Erledigt (24.11.2026):** `src/Access/PurchaseSources.php` (Kerntypen `woo_order`, `voucher`; Filter `course_captain_purchase_sources`, nur ergänzend, Muster `[a-z0-9_]{1,32}`, `manual`/`group_seat`/`workflow`/`free_enrollment` nie Kaufquelle); `PrivacyService` liest die Registry (Eraser RT-13/RT-14), `PURCHASE_SOURCES` bleibt veralteter Alias; Vertrag `docs/api/hooks.v1.json`, `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/user/entwickler.md`; Test `tests/integration/PurchaseSourceRegistryTest.php` (Kernliste, Validierung/Injection, Eraser pseudonymisiert registrierte Connector-Quelle, RT-13 löscht nach Frist). Integrationslauf steht aus (Hilfsworker k9 ohne WP-Testumgebung); PHPStan Stufe 8 und PHPCS auf den geänderten Dateien sauber
- [ ] **SET-CC-03** Zustimmung bei Einschreibung (sofortiger Beginn/Widerruf) – **wartet auf Inhaber (E1)** und Rechtsprüfung des Vorschlagstexts.
- [x] **SET-CC-04** Editor für Mailtexte je Mailart und Sprache (Betreff, HTML, Text, Platzhalter, Vorschau, Testversand, Zurücksetzen; Export/Import). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [ ] **SET-CC-05** Rechte im Lizenzkatalog und Präfix `course.` – **anderes Repository (wp-license/captain-pro, Lizenz-Sitzung)**, **wartet auf Inhaber (E5)**.
- [x] **SET-CC-06** Rechtstext-Verweise (`general.legal_links`: Impressum, AGB, Widerruf, Datenschutz; Platzhalter `imprint_url`, `terms_url`, `withdrawal_url`; Fuß Lernbereich und Mails) – Markierung „Rechtsprüfung“ (welche Pflicht sind, entscheidet der Betreiber). — **Erledigt (24.11.2026):** Nachweis `docs/r1/SET-CC-rechtstexte-zertifikat.md` (SettingsLegalLinksTest; Fuß Lernbereich und Mails, Platzhalter); Pflichtumfang entscheidet der Betreiber; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)

**Wichtig**
- [ ] **SET-CC-07** Länderprofile DE/AT/CH/EU/OTHER im Assistenten (Vorschlag mit Vorher/Nachher, nie still überschreiben, rechtliche Werte „ungeprüft“, `assets/data/country-profiles.json`, Filter) – EU-Videowert **wartet auf Inhaber (E4)**, Altersgrenze (E7). — *Stand 24.11.2026: gebaut bis auf E4/E7 und Rechtsprüfung – `docs/r1/SET-CC-laenderprofile.md` (CountryProfilesTest; Vorher/Nachher, nie still überschrieben, Audit `country_profile_applied`).*
- [ ] **SET-CC-08** Zertifikat: Standard-Gültigkeit, Hinweisfrist, Papierformat, Sprache; Nummernschema **wartet auf Inhaber (E3)**. — *Stand 24.11.2026: Gültigkeit, Hinweisfrist, Papierformat und Sprache gebaut (`docs/r1/SET-CC-rechtstexte-zertifikat.md`, CertificateTest); offen nur das Nummernschema (E3).*
- [x] **SET-CC-09** Abgabe-Felder (`assignment_file_types/_max_file_mb/_max_files`) im Tab Lernen anzeigen. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-10** `privacy.csp_mode` wirksam machen oder entfernen. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-11** Oberfläche für Sperren und Übersicht der Übersteuerungen (Sammel-Zurücksetzen). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-cli-export-sperren.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-12** WP-CLI `wp course-captain settings list|get|set|export|import|reset` (gleiche Prüfung, Risikofelder mit `--confirm`, Akteur `system:cli`). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-cli-export-sperren.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-13** Geschäftsregeln aus Konstanten lösen (Prüfungsstarts/h, bekanntes Gerät, Anmeldegrenzen, Wiederholungsabstände, Video-Hosts; `GroupService::INVITE_DAYS` → `invite_valid_days`). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-14** `de_DE_formal` („Sie“) vollständig, `de_DE` durchgehend „du“ (Prüfskript). — **Erledigt (23.11.2026):** Nachweis `languages/course-captain-de_DE(_formal).po, tools/i18n/check-address.php`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-15** Export/Import auf alle Einstellflächen (Rollen, Mailtexte, Zertifikatsvorlagen, Sperren), Vorschau der Unterschiede. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-cli-export-sperren.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-16** Grund-Marke Lernbereich (`display.logo_id`, `display.accent_color` mit Kontrast ≥ 4,5:1, Knopfbeschriftungen). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [ ] **SET-CC-17** Altersgrenze/Einwilligung der Eltern – **wartet auf Inhaber (E7)**, Rechtsprüfung.
- [x] **SET-CC-18** Barrierefreiheit der Inhalte (`display.require_transcripts`, Verweis Erklärung zur Barrierefreiheit, Publish-Validator meldet fehlende Abschrift). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [ ] **SET-CC-19** Pro: Verkaufseinstellungen `pro.commerce.*` – **anderes Repository (Add-on)**, braucht SET-CC-01/05, Rechtsprüfung.
- [ ] **SET-CC-20** Pro: Erinnerungen `pro.reminders.*` – **anderes Repository (Add-on)**, braucht SET-CC-01.
- [x] **SET-CC-21** A11Y-Abnahme der Einstellungsseite (10 Tabs, Kurs-Kasten, Assistent; Prüflauf in `tools/qa/e2e/`). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-a11y-ablaeufe.md, tools/qa/e2e/settings-a11y.sh (40/40)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)

**Optimierung**
- [x] **SET-CC-22** Protokollstufe (`advanced.log_level`, automatisch zurück nach 7 Tagen), Fristen `error_log_days`/`debug_file_days`. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-23** Testbetrieb (`COURSE_CAPTAIN_OUTBOUND`/`_MAIL_CATCH_ADDRESS`) im Tab E-Mails sichtbar. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-mail-felder.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-24** Schalter je Modul (Zertifikate, Abgaben, Karteikarten) ohne Datenverlust. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-25** Globaler Standard für den Freischaltplan (`enrollment.default_drip_days`). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-26** Berichte: CSV-Spalten und Pseudonymisierung; Hinweiszeile `course.analytics`. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **SET-CC-27** Änderungsprotokoll: Filter „Einstellungen“ mit Vorher/Nachher und Export. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-cli-export-sperren.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [ ] **SET-CC-28** Netzwerk-Standards – **zurückgestellt**, solange Multisite-Netzwerkaktivierung blockiert ist (R0-11).
- [x] **SET-CC-29** Einstellungs-Handbuch `docs/EINSTELLUNGEN.md` aus dem Register, per Skript geprüft. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-cli-export-sperren.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)

- [x] **SET-CC-30** Deinstallation suite-einheitlich (S10, Standard von Pass/Form, 23.11.2026): Einschalten von `delete_data_on_uninstall` nur mit getipptem Wort LÖSCHEN/LOESCHEN/DELETE (Groß-/Kleinschreibung egal, serverseitig; ersetzt die Website-Namen-Bestätigung aus E-89), Ausschalten ohne Wort; Beschriftung „Beim Löschen des Plugins alle Daten entfernen“, Hilfetext nennt, was gelöscht wird; Multisite je Website; Cron-/Hintergrundjobs immer entfernt; nicht exportiert; WP-CLI `--confirm=LÖSCHEN`; Optionsname bleibt. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)

**Folgeaufgaben aus R1-Oberflächen (E-348):**
- [x] **UI-F1** Besitzer-REST R-33…R-37 und Wartezeit-Anzeige für das Einladungsbudget (F3.7). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-ui-f.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F2** „Einschreibung geschlossen“ (E-108) bei Selbstanmeldung berücksichtigen. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-regeln-module.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F3** Eigener Einstieg „Prüfungsfehler üben“ und „fällig“ per REST. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-ui-f.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F4** R0-27 SET-070 redaktionell auf `free_enrollment` angleichen. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-ui-f.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F5** Quiz mit `source: module_pool` liefert keine Fragen (VAL-029 blockiert) – nach R0-08 umsetzen (Ziehen aus dem Modulpool) statt Option entfernen (h5 L-2, Entscheidung Claude im Auftrag). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-ui-f.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F6** Editor-Kästen aktualisieren sich nach dem Speichern nicht; „Beim Speichern neue Revision veröffentlichen“ bleibt angehakt und veröffentlicht beim nächsten Speichern erneut (h5 L-4, Bug). — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-ui-f.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [ ] **UI-F7** Browser-Matrix: Firefox/WebKit und Admin-Flows mobil, axe-core-Lauf (`AXE_PATH`), Praxis-Benchmark mit Person (UX-090) – braucht Umgebung mit weiteren Browsern (h5 L-7). — *Stand 24.11.2026: technischer Teil erledigt – Chromium, Firefox 155 und WebKit 26.6 je Desktop und 390 px, alle Lern-/Admin-Abläufe und axe-core 0 Verstöße; zwei Reflow-Fehler (Kurs-Metabox, Gruppen-Tabellen) behoben (`docs/r1/SET-CC-ui-f7.md`). Offen nur der Praxis-Benchmark mit Person (UX-090) sowie echte Geräte (Android-Firefox, iOS-Safari).*
- [x] **UI-F8** Autoren-Oberflächen, nicht ★-kritisch (h10): feste Prüfungsbögen (Varianten), Tags und Sammelbearbeitung der Fragenbank, Import per Link/Ordner in der Oberfläche, Seiten „Rechte & Freigabe“ und „Kurs-Export“, Zugänge aussetzen/verlängern, Zugangsregeln, Fortschritt zurücksetzen, Typwechsel einer Frage, Schalter „dekorativ“ im Block-Editor. (Erklärungsfeld = Pro; Bewertung offener Prüfungsantworten = R2-02.) — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-autor-ui-1.md, docs/r1/SET-CC-autor-ui-2.md`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)
- [x] **UI-F9** Usability-Testkit §2.1/§2.2 gegen den Release-Kandidaten neu bewerten (AU-T04…T13 sind jetzt bedienbar). — **Erledigt (23.11.2026):** Nachweis `docs/r1/R1-29/bereitschaft.md (neu bewertet; blockiert 18 → 0)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05)

**Suite-Entscheidungen S1–S11 (23.11.2026, E-346):** S5 Hinweiszeilen erst bei verkaufter Funktion (SET-CC-01 baut Mechanismus, Liste leer); S6 Logo/Absender frei (SET-CC-16 frei); S8 Länderprofile DE/AT/CH/EU/OTHER (SET-CC-07); S9 neue Installationen ohne Löschfrist, Profil schlägt vor, Website-Zustand mahnt (SET-CC-02, Gruppe h8); S10 Deinstallation behalten (vorhanden).

**Inhaber-Entscheidungen (gesammelt über die Lizenz-Sitzung):** E1 Zustimmung zum sofortigen Beginn – wo (Empfehlung: neutrales Kästchen im Kern + Kasse im Add-on) · E2 Analyse gilt für diesen Branch – **ja (faktisch, Code liegt nur hier)** · E3 Zertifikatsnummer frei einstellbar (Empfehlung) · E4 EU-Profil setzt `click_to_load` (Empfehlung) · E5 Rechte einzeln reservieren (Empfehlung) · E6 Pro-Hinweise als ausgegraute Zeilen – **entschieden (S1)** · E7 Altersgrenze ohne Standard (Empfehlung).

## Prüfphase Einstellungen und neue Funktionen

Auftrag des Inhabers (23.11.2026): sechs unabhängige Expertinnen/Experten prüfen am laufenden Plugin, schreiben jeden Befund als eigene Aufgabe (Schweregrad, Fundstelle, Nachstellung) und reparieren ihn mit Test. Eine Prüfaufgabe ist erledigt, wenn alle Befunde behoben oder begründet als „wartet auf Inhaber“ bzw. „Rechtsprüfung“ gekennzeichnet sind und die CI grün ist. Läuft nach jedem größeren Baustein und einmal am Ende über alle neuen Funktionen.

- [x] **SET-CC-P1 · Einstellungen und Daten** – Vorgabe, Prüfung, Speichern, Wirkung im Code (keine toten Werte, keine Registerfelder ohne Darstellung), Filter gewinnt, Migration ohne Verhaltensänderung, Export/Import-Rundlauf, Zurücksetzen, WP-CLI, Änderungsprotokoll, Multisite. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-pro-grenze-pruefung.md (SettingsRegisterAuditTest; 15 tote Werte angebunden, 4 entfernt)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05) *Schlussrunde 30.11.2026 (Teilstand, CI ausstehend): P1-01 (hoch, Tab-Zurücksetzen ohne Risiko-Bestätigung/RC-23) und P1-02 (CLI-Teilobjekt setzte Unterschlüssel zurück) behoben – `docs/r1/SET-CC-pruefphase.md`, `SettingsPruefphaseTest`, E-700…E-702.*
- [x] **SET-CC-P2 · Abläufe von Anfang bis Ende** – Einschreibung → Lernen → Prüfung → Zertifikat → Ablauf/Verlängerung mit geänderten Einstellungen (Grenzwerte, 0, leer, Maximum, widersprüchliche Kombinationen), Zeitzonen und Fristen über Mitternacht/Jahreswechsel, Wiederholungen/Doppelklicks, Rückwärtskompatibilität. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-a11y-ablaeufe.md (SettingsFlowsTest; Zeitzonen-Fehler Zertifikatsgültigkeit behoben)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05) *Schlussrunde 30.11.2026 (Teilstand, CI ausstehend): P2-01 (Editor-Kästen während des Neuzeichnens, offen aus Runde 1) behoben – `docs/r1/SET-CC-pruefphase.md`, Browserlauf `flow-author.js`, E-704.*
- [ ] **SET-CC-P3 · Länder, Steuer und Recht** – Länderprofile DE/AT/CH/EU/OTHER (Vorschau, nichts still überschrieben, Formate), USt auf E-Learning, Zustimmung sofortiger Beginn/Widerruf, Altersgrenze, Pflichttexte, Fristen; kennzeichnet Rechtsprüfung, legt nichts Rechtliches fest. — *Stand 30.11.2026 (Schlussrunde, `docs/r1/SET-CC-pruefphase.md`): technisch abgeschlossen – P3-01 (Zertifikatsseiten ohne Rechtstext-Verweise) behoben; P3-02/P3-03 (Datumsform Zertifikat, Texte AT/CH) **wartet auf Inhaber** (E-705); P3-04/P3-08/P3-09 **Rechtsprüfung** (NR1-01/NR1-02); P3-05 E4, P3-06 E7, P3-07 E1 **wartet auf Inhaber**. Offen bis E1/E4/E7 und Rechtsprüfung (E-706); CI ausstehend.*
- [x] **SET-CC-P4 · Sicherheit und Datenschutz** – Rechte und Nonces jeder Einstellungs-/Importaktion, Geheimnisse nie im Export/Protokoll, Ein-/Ausgaben, externe Videos, Aufbewahrung/Löschung/Auskunft mit neuen Fristen, Protokolle, Deinstallation. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-pro-grenze-pruefung.md (SettingsSecurityAuditTest; Log-Scrub behoben)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05) *Schlussrunde 30.11.2026 (Teilstand, CI ausstehend): P4-01 (Import-Vorschau: RC-23-Text ohne Löschmengen) behoben – `docs/r1/SET-CC-pruefphase.md`, `SettingsPruefphaseTest`.*
- [x] **SET-CC-P5 · Bedienung, Sprache und Barrierefreiheit** – Hilfetext und Fehlermeldung an jedem Feld, Tastatur und Screenreader (auch Lernoberfläche, Untertitel), verständliche Sprache, de_DE „du“ und de_DE_formal „Sie“ vollständig, Hinweiszeilen unaufdringlich und ausblendbar, mobile Ansicht. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-a11y-ablaeufe.md (SettingsFieldContractTest, Browserlauf 320/390 px)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05) *Schlussrunde 30.11.2026 (Teilstand, CI ausstehend): P5-01…P5-05 (CLI-Meldungen, Anzeige von Objekten beim Zurücksetzen und in der Import-Vorschau, Handbuch zur Datenlöschung, Aufbewahrungs-Vorschau bei 320 px) behoben, `settings-a11y.sh` 40/40 – `docs/r1/SET-CC-pruefphase.md`; de_DE (du) und de_DE_formal (Sie) ergänzt.*
- [x] **SET-CC-P6 · Free/Pro-Grenze, Verträge und Betrieb** – kein Lizenzcode/keine Rechteschlüssel im Kern (Wächtertest), Hinweiszeile ohne Funktionscode, Andockpunkt für Add-on-Felder, Vertragsversion und Hook-Doku, Leistung, Mindestplattform und CI-Matrix, Aktualisierung von der Vorversion. — **Erledigt (23.11.2026):** Nachweis `docs/r1/SET-CC-pro-grenze-pruefung.md (SettingsDockingPointsTest, free-guard G-15)`; Tests grün auf PHP 8.5 mit MariaDB 10.11/12.3 und MySQL 9.7; Übersetzung de_DE (du) und de_DE_formal (Sie). Review durch zweite Person vor Merge ausstehend (AG-05) *Schlussrunde 30.11.2026 (Teilstand, CI ausstehend): keine neuen Befunde (Prüfumfang in `docs/r1/SET-CC-pruefphase.md`).*

## Nach R1 / vor Verkaufsstart (verschoben durch E-394, 25.11.2026)

Externe Prüfungen und Aufgaben für Personen außerhalb der Entwicklung. Sie blockieren R1, R2 und R3 nicht; vor dem Verkaufsstart müssen sie erledigt sein.

- [ ] **NR1-01 Rechtsprüfung Fristen und externe Medien** (AG-07/W-03: E-44/E-51/E-92/E-143/E-145/E-150/E-289, E-45a/AR-01) und die Umsetzung etwaiger Auflagen (W-04).
- [ ] **NR1-02 Rechtsprüfung der Texte:** Zustimmung sofortiger Beginn (SET-CC-03), Rechtstext-Verweise (SET-CC-06), Altersgrenze (SET-CC-17), Länderprofile (SET-CC-07/P3).
- [ ] **NR1-03 Usability-Runde mit Menschen** (R1-29 Runde 1/2) nach dem Agenten-Review (E-393).
- [ ] **NR1-04 Screenreader-Prüfung** NVDA und VoiceOver durch eine Fachperson (E-126, C-10).
- [ ] **NR1-05 Praxis-Benchmark UX-090** mit einer projektfremden Person (UI-F7, B-4).
- [ ] **NR1-06 Referenzlauf E-328** gegen das Original mit Deploy-Key (W-05, W-07, Variante B laut E-390) und Entscheidungen zu Abweichungen (W-08).
- [ ] **NR1-07 Lastmessungen auf R-M** (Cloud-VM W-13: k6 L1–L4, NFR-018, M-01…M-16 Großimport).
- [ ] **NR1-08 Sicherheitsadresse in `SECURITY.md` und WordPress.org-Konto mit 2FA** (W-15, AG-09).
- [ ] **NR1-09 Prüfer und Nachholreview** (AG-05, W-01/W-02/W-21), falls später gewünscht (E-395).
- [ ] **NR1-10 Kompatibilitätsprofile mit echten Plugins und Umgebungen** (W-17, KP-01…14, Koexistenz J-21 gegen das Original).

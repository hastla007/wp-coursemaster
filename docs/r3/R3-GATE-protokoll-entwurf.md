# R3-GATE · Protokoll R3-Integrations-Gate (Entwurf)

**Stand:** 01.12.2026 · **Status:** **Entwurf**, nicht zur Abzeichnung reif. Das Gate wird erst mit der Unterschrift der Inhaberin in §7 abgehakt (TODO Z. 589).
**Code-Stand:** `main` c3012be + Branch `r11-h` (R3-14-Kern, R3-09-Kern).
**Grundlage:** TODO R3-GATE („Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert“), Gate D aus `docs/r0/R0-12-tests-gates-backlog.md` §3.4 (D-1, D-3…D-7), Konzept 32.3 (Go/No-Go), R3-FIRST-105…107; **Inhaberentscheidung vom 30.11.2026:** Pro-Code (WooCommerce, Voucher Captain, Mitgliedschaft, Lizenz) liegt nur in `hastla007/captain-pro` (`addons/course-captain-pro`); E-53 (Woo/Voucher sind Pro), E-38 (öffentliche Events/Pull-API Pro), E-394 (externe Prüfungen nach R1), E-395 (kein Prüfer).
**Lesehilfe:** **Kern erfüllt** = in diesem Repository mit Doubles nachgewiesen und lokal grün; **Pro** = Teil liegt in captain-pro und ist hier nicht prüfbar; **offen** = Arbeit fehlt; **Inhaberin** = braucht eine Entscheidung oder Unterschrift.

---

## 1. Ergebnis in Kürze

| Größe | Wert |
|---|---|
| R3-Aufgaben abgehakt | 12 / 20: R3-01, 02, 04, 05, 10, 11, 12, 13, 16, 17, 19, 20 (R3-02/04/05/20 in zwei Teilen, Pro-Teil in captain-pro) |
| R3-Aufgaben mit erledigtem Kern-Teil, offen wegen Pro-Teil oder Freigabe | R3-03, R3-06, R3-09, R3-14 |
| R3-Aufgaben offen ohne Kern-Arbeit | R3-07 (nach R3-GATE), R3-08, R3-15, R3-18 (Pro) |
| Gate-D-Kriterien | D-1 Kern erfüllt (CI ausstehend); D-3, D-4, D-5, D-6 Kern-Anteil erfüllt, Pro-Anteil offen; D-7 offen |
| Go/No-Go (Konzept 32.3) | alle sieben Bedingungen im Kern erfüllt (`docs/r3/R3-06-nachweis.md` §2.4); mit echten Partnern: Pro |
| Freigabe | **nicht reif**: Pro-Abnahmen fehlen; siehe §6 |

## 2. R3-Aufgaben

| Aufgabe | Kern (dieses Repository) | Pro (captain-pro) | Status |
|---|---|---|---|
| R3-01 Connector-Schnittstelle | Vertrag v1, CONN-001…016 (`docs/r3/R3-01-nachweis.md`) | – | abgehakt |
| R3-02 Woo Mapping/Checkout | E-462, SSG-001…006 | Connector `woocommerce`, WOO-001…012 | abgehakt (zwei Teile) |
| R3-03 Woo Refund/Recovery | E-462, FX-05…FX-08, FES-001…003 | WOO-101…112, Dispute-Webhooks, FIN-030…038, FIN-002 mit Shop | **offen (Pro)** |
| R3-04 Voucher Reserve/Grant/Commit | R-52, CRD-001…007 | Saga, VCH-001…012 | abgehakt (zwei Teile); Rest E-283 |
| R3-05 Voucher Race-Tests | CRD-003, Kerngarantien | VRC-001…009 | abgehakt (zwei Teile) |
| R3-06 Integrations-Gate | IGT-001…009, Gate-Matrix G-01…G-18 | echter Woo/Voucher, Lizenzserver offline | **offen (Pro + Inhaberin)** |
| R3-07 weitere Suite-Connectoren | Vertrag, Katalog, `flow_owner`, R3-14-Brücke | Partner-Plugins | **offen** (Voraussetzung R3-GATE) |
| R3-08 Pro-Funktionen/Lizenz | Andockpunkte, FG-05 | captain-pro | **offen (Pro)** |
| R3-09 Abnahme/Kompatibilitätsmatrix | `docs/KOMPATIBILITAET.md`, CMX-001…004 | Partner-/Pro-Zeilen, E2E, Leistung | **offen (Pro + Inhaberin)** |
| R3-10 Monitoring/Recovery | MON-001…012 | connector-spezifisch | abgehakt |
| R3-11 Upgrade-Kompatibilität | UPG, E90, CC, CB | Woo-Matrix, Pro-Versionen | abgehakt |
| R3-12 Event-/Vertragskompatibilität | EVC, EVU, Katalog | Webhook-Transport | abgehakt; Frage E-38 (§6) |
| R3-13 Kauf-/Einlöse-UX | RUX-001…009, `redeem-a11y.sh` | Shop-/Voucher-E2E | abgehakt |
| R3-14 Woo-/Voucher-Settings, Partnerdiagnose | `ConfigurableConnector`/`DiagnosticConnector`, CST-001…010 | Woo-/Voucher-Felder, Mapping-UI/-Diagnose | **offen (Pro)** |
| R3-15 Pro-Admin-Settings/Lizenzrückfall | – | captain-pro | **offen (Pro)** |
| R3-16 Providerstatus | PST-001…007 | – | abgehakt |
| R3-17 Workflow-Fallback | FLW-001…012 | Workflow-Connector | abgehakt |
| R3-18 Pro-Build/Lizenzclient | Core-ZIP ohne Lizenzcode (J-17, Free-Guard) | Pro-ZIP, Lizenzclient | **offen (Pro)** |
| R3-19 Vertragsfehler/Finanzereignisse | FX-01…13, FES-001…004 | E2E mit echten Partnern | abgehakt |
| R3-20 Membership-Adapter | E-482, SDG-001…005 | MBR-001…010 | abgehakt (zwei Teile) |

## 3. Gate-D-Kriterien (R0-12 §3.4)

| Nr. | Kriterium | Kern-Nachweis | Pro-Anteil | Status |
|---|---|---|---|---|
| D-1 | R1-Pflichtmenge bleibt grün | Unit/Integration/Multisite PHP 8.5 lokal grün (§5); CI-Zeilen M-Z/M-U/M-M9/M-MS | – | **Kern erfüllt (CI ausstehend)** |
| D-3 | R3.1/R3.2-Kataloge: GRANT-023…026/029, SEAT-020, ID-015, SEC-024/025, COMMERCE-01…10, Shop-Rechtspflichten, PayPal/Klarna (E-33), Produkt-Sync (E-34), Mitgliederrabatt (E-25a), zwei Gutscheinziele (E-31) | Kern-Teile der Kataloge über Doubles und Fixtures (FX-01…13, IGT, CRD, SSG) | Woo-/Voucher-Kataloge, E-33/E-34/E-25a, E-31 Zieltyp B | **offen (Pro)** |
| D-4 | R3.3: Woo allein, Woo + Voucher, beide deaktiviert; CORE-01…12 mit Adaptern | IGT-001…004, Gate-Matrix G-01…G-07 (`docs/r3/R3-06-nachweis.md` §2.1), `CoreAcceptanceTest` CORE-01…12 mit Doubles | Wiederholung mit echten Adaptern | **Kern erfüllt / Pro offen** |
| D-5 | R3.4 (Pro): öffentliche Events, Read-API, Registry (E-38), CT-06…12, SEC-026/030, Event-Klassen E-120, schreibende Workflow-Aktionen (E-39) | Registry, Katalog, Envelope, Replay, Signaturvektoren (R3-01, R3-12), E-120-Filter, `flow_owner` (R3-17) | Hook `course_captain_event_v1`, Pull-API, Webhook-Transport, Workflow-Connector | **Kern erfüllt / Pro offen**; Frage E-38 |
| D-6 | Pro: Lizenzende, Grace, Server offline; Core-ZIP ohne Lizenzcode | CORE-10, LIC-007/008, Free-Guard G-9, J-17-Negativliste | Lizenzclient, Grace, Server offline (R3-15/R3-18) | **Kern erfüllt / Pro offen** |
| D-7 | Einzelfreigabe dokumentiert | dieser Entwurf | – | **offen (Inhaberin)** |

## 4. Go/No-Go und Querschnitts-Gates

Die vollständige Matrix mit Testnamen steht in `docs/r3/R3-06-nachweis.md` §2 (G-01…G-18, Go/No-Go). Ergänzungen dieses Durchgangs:

| Bereich | Ergänzung | Test |
|---|---|---|
| Admin-Diagnose (G-17) | Partnerdiagnose des Connectors, nur bei registriertem Connector, im Diagnosepaket nur ID/Status | CST-009 |
| Settings nur mit Connector (SET-127) | Einstellungsbrücke, Rechte #20, Nonce je Connector, Audit ohne Werte, Geheimnisse nur aus Konstanten | CST-001…008, CST-010 |
| Kompatibilität (G-14) | maschinenlesbare Matrix gegen Code/CI | CMX-001…004 |

## 5. Läufe (PHP 8.5, lokal, 01.12.2026)

Siehe `docs/r2/R2-GATE-protokoll.md` §4 (gleicher Code-Stand). Zusätzlich: `ConnectorSettingsTest` 10/10, `ApiContractTest` grün (Hook-Snapshot um `course_captain_connector_settings_changed` ergänzt). CI-Lauf-ID: `<…>`.

## 6. Blocker und Fragen an die Inhaberin

| # | Blocker / Frage | Zuständig |
|---|---|---|
| B-1 | Pro-Abnahmen R3-03 (WOO-1xx, Dispute-Webhooks, FIN-002 mit Shop), R3-06 (echter Woo/Voucher, Lizenzserver offline), R3-09 (Partner-/Pro-Zeilen, E2E, Leistung), R3-14 (Woo-/Voucher-Felder über `ConfigurableConnector`/`DiagnosticConnector`) | captain-pro |
| B-2 | R3-08, R3-15, R3-18 (Pro-Funktionen, Pro-Settings, Pro-Build/Lizenzclient) | captain-pro |
| B-3 | R3-07 hängt laut TODO an R3-GATE: Soll das Gate **ohne** R3-07 abgezeichnet werden (R3.4 als eigene Freigaben je Connector nach D-5/D-7)? Empfehlung: ja, R3-07 als Folge-Gate je Connector. | Inhaberin |
| B-4 | E-38: Hook `course_captain_event_v1` und Pull-API bleiben Pro (offene Frage aus R3-12)? | Inhaberin |
| B-5 | Wie werden captain-pro-Nachweise im Gate referenziert (Commit/PR in captain-pro, CI-Lauf-ID)? Dieses Repository kann sie nicht prüfen. | Inhaberin |
| B-6 | E-170 (Nutzertest vor R3-GATE) gegen E-394 (Menschen-Runden nach R1): Agententeil reicht für das Gate? | Inhaberin |
| B-7 | E-87: Geheimnisse von Connectoren nur als Konstante (aktueller Kern) oder zusätzlich verschlüsselt in der Datenbank? | Inhaberin |
| B-8 | Kernlücke SEAM-109 (Kennzahlen Zeit bis Zugang, verwaiste `pending`-Grants, Retry-Erfolg, doppelte Seiteneffekte, Supportfälle, E2E-Quote) – vor dem Gate bauen oder Folgeaufgabe? | Inhaberin |

## 7. Freigabe

| Rolle | Name | Datum | Entscheidung |
|---|---|---|---|
| Inhaberin | `<…>` | `<…>` | `<freigegeben / nicht freigegeben, Auflagen>` |

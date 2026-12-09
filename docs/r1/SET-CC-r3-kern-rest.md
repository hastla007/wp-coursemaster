# Nachweis Slice „r3-kern-rest“ (Branch `r11-h`)

Stand 01.12.2026, Basis `main` c3012be. Auftrag: Free-Kern-Teile der offenen R3-Aufgaben fertigstellen, R2- und R3-GATE vorbereiten; Pro-Teile gehören nach der Inhaberentscheidung vom 30.11.2026 in `captain-pro`.

## 1. Gebaut

| Aufgabe | Ergebnis | Nachweis |
|---|---|---|
| R3-14 (Kern) | Connector-Einstellungsbrücke `ConfigurableConnector` und Partnerdiagnose `DiagnosticConnector` (R0-04 K-11, R0-27 SET-127), `ConnectorSettings`, Abschnitte auf der Connector-Seite, Diagnosepaket, Merkmale `connectors.settings.v1`/`connectors.diagnostics.v1`, Action `course_captain_connector_settings_changed` | `docs/r3/R3-14-nachweis.md`, `tests/integration/ConnectorSettingsTest.php` CST-001…CST-010 |
| R3-09 (Kern) | maschinenlesbare Kompatibilitätsmatrix `docs/KOMPATIBILITAET.md`, Drift-Test gegen Code/Kopf/readme/CI | `docs/r3/R3-09-nachweis.md`, `tests/unit/CompatibilityMatrixTest.php` CMX-001…CMX-004 |
| R3-03 (Kern) | geprüft: kein Kerncode offen (Dispute-Pfad FX-07/FX-08, FIN-002-Kernanteil FES-003); Rest ist Woo-Adapter (E-53) | Statusnotiz TODO Z. 500 |
| R3-06, R3-07 | Statusnotizen (Kern vollständig bzw. Vertrag bereit) | TODO Z. 515, Z. 520 |
| R2-GATE | Protokoll zur Abzeichnung | `docs/r2/R2-GATE-protokoll.md` |
| R3-GATE | Protokollentwurf | `docs/r3/R3-GATE-protokoll-entwurf.md` |

## 2. TODO-Häkchen (mit Nachweis, Zeilen in place)

Abgehakt: Z. 752, 753, 869 (R2-Duplikate), Z. 784 SUITE-109 mit Z. 814 SEAM-105 und Z. 876 FLOW-204, Z. 810 SEAM-101, Z. 836 R3-FIRST-101, Z. 841 R3-FIRST-103. Statusnotizen: R2-GATE, R3-03, R3-06, R3-07, R3-09, R3-14, R3-GATE, SUITE-101…108/110/111, SEAM-102…104/106…110, R3-FIRST-102/104/108, FLOW-201…203/205. Nicht abgehakt: R2-GATE, R3-GATE (Unterschrift der Inhaberin).

R0-24 §1.2/§1.4 nachgezogen (auch die schon vorher abgehakten Z. 656, 659, 744, 745, 751 und die Abweichung R2-01); Skript §5: `Fehler {}`, `§1.4 Abweichungen []`. Weiterhin vorbestehend (nicht in diesem Slice): Register ohne Zeilen für die TODO-Abschnitte ab Z. 928 (`fehlend`) und DoR-Abweichungen durch spätere E-Nummern.

## 3. Gates

Siehe Abschlussbericht des Slices (phpcs, PHPStan, Unit, Integration, Multisite, Free-Guard, Textdomain, Settings-Doku, Adressprüfung, ApiContractTest mit Hook-Snapshot).

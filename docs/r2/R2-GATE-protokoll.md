# R2-GATE · Protokoll R2-Freigabe (Entwurf zur Abzeichnung)

**Stand:** 01.12.2026 · **Status:** **Entwurf** – technisch vorbereitet, **nicht abgezeichnet**. Das Gate wird erst mit der Unterschrift der Inhaberin in §6 abgehakt (TODO Z. 486).
**Code-Stand:** `main` c3012be + Branch `r11-h` (R3-14-Kern, R3-09-Kern; keine R2-Änderung).
**Grundlage:** TODO R2-GATE („Alle Pflichtaufgaben dieser Phase abgenommen, offene Blocker dokumentiert und Freigabe protokolliert“), Gate D aus `docs/r0/R0-12-tests-gates-backlog.md` §3.4 (D-1, D-2, D-7), Beschlüsse E-168 (R2-02 vorgezogen), E-170 (Nutzertest vor R2-GATE), E-393/E-394 (Agenten-Review, externe Prüfungen nach R1), E-395 (kein Prüfer), E-396 (R1 freigegeben, R2/R3 starten).
**Lesehilfe:** **erfüllt** = Nachweis vorhanden und lokal grün; **erfüllt (CI ausstehend)** = wie erfüllt, die CI-Lauf-ID des Gate-Commits fehlt noch; **offen** = Arbeit fehlt; **verschoben** = nach E-394 in „Nach R1 / vor Verkaufsstart“, blockiert das Gate nach diesem Beschluss nicht.

---

## 1. Ergebnis in Kürze

| Größe | Wert |
|---|---|
| R2-Pflichtaufgaben abgehakt | 6 / 6 (R2-01, R2-03, R2-04, R2-05, R2-06, R2-07; R2-02 nach R1-46 vorgezogen, E-168) |
| R2-Duplikate im TODO abgehakt | Z. 656, 657, 658, 659, 749, 750, 751, 752, 753, 869 (Z. 752, 753, 869 am 01.12.2026 mit Nachweis) |
| Gate-D-Kriterien für R2 | D-1 erfüllt (CI ausstehend), D-2 erfüllt bis auf den Menschen-Teil des UX-Nachtests (verschoben, E-394), D-7 erfüllt |
| Offene Blocker | keine technischen; Freigabe der Inhaberin; Klärung E-170 ↔ E-394 (§5 Frage 1) |

## 2. Pflichtaufgaben

| Aufgabe | Status | Nachweis | Offene Reste (blockieren nicht) |
|---|---|---|---|
| R2-01 Private Lernnotizen | abgehakt 30.11.2026 | `docs/r2/R2-01-nachweis.md`, `tests/integration/NotesTest.php` NOTE-001…012 | Lernkarten aus Notizen (optional), Modulschalter, Browser-E2E |
| R2-02 Text-/Dateiaufgaben | vorgezogen nach R1-46 (E-168) | `docs/r1/R1-46-nachweis.md`, `tests/integration/AssignmentTest.php` | – |
| R2-03 Kursvorlagen und neutrale Demos | abgehakt 30.11.2026 | `docs/r2/R2-03-nachweis.md`, `CourseTemplatesTest` | Lerntipps-Starttexte, Vorlage im Setup-Assistenten |
| R2-04 Verbesserter Builder-Workflow | abgehakt 30.11.2026 | `docs/r2/R2-04-nachweis.md`, `BuilderWorkflowTest`, `tools/qa/e2e/builder-a11y.sh` | Menschen-Runde/Screenreader (E-394) |
| R2-05 R2-Abnahme und Free-/Pro-Check | abgehakt 30.11.2026 | `docs/r2/R2-05-nachweis.md`, `tests/unit/R2FreeBoundaryTest.php`, `tests/integration/R2AcceptanceTest.php` | UX-Nachtest mit Menschen (E-394) |
| R2-06 Lizenz- und Datenschutzgrenzen | abgehakt 30.11.2026 | `docs/r2/R2-06-nachweis.md` (Matrix Funktion × Prüfung → Test) | Ordner-Schritt der Deinstallation (R1-23 O-5) |
| R2-07 Autorenproduktivität messen | abgehakt 30.11.2026 (Agententeil, E-393) | `docs/r2/R2-07-nachweis.md`, `tools/qa/e2e/author-productivity.sh`, `AuthorProductivityTest` | Runde mit Menschen, Screenreader (E-394) |

## 3. Gate-D-Kriterien (R0-12 §3.4)

| Nr. | Kriterium | Nachweis | Status |
|---|---|---|---|
| D-1 | R1-Pflichtmenge bleibt grün | Unit, Integration und Multisite auf PHP 8.5 lokal grün (Lauf vom 01.12.2026, §4); CI-Zeilen M-Z/M-U/M-M9/M-MS nach dem Merge | **erfüllt (CI ausstehend)** |
| D-2a | eigener Katalog je R2-Feature (positiv, negativ, Rechte, Export/Eraser, Migration) | R2-01 NOTE-001…012; R2-03 `CourseTemplatesTest` + R2A-Lücken; R2-04 `BuilderWorkflowTest` (D-2-Katalog) + R2A; R1-46 `AssignmentTest` | **erfüllt** |
| D-2b | erfüllt R2-06 | `docs/r2/R2-06-nachweis.md`: Export/Eraser inkl. Dateien, IDOR (Person, Kurs, Trainer, Multisite), Nonce aller neuen Schreibrouten, Migration 1.0.0 → 1.1.0, `COMPAT_MIN`, Deinstallation, keine Personendaten in Duplikat/Vorlagen; E-90 nachgezogen (E-520) | **erfüllt** |
| D-2c | UX-Nachtest nach E-170 für geänderte Flows | Agententeil nach E-393: Tastatur + axe 4.10.2 (R2-04 `builder-a11y.sh` 0 Befunde; R2-07 14 Bildschirme 0 Befunde, 15/15 Läufe); Menschen-Runde und Screenreader nach E-394 verschoben (NR1-03, NR1-04) | **erfüllt (Agententeil) / verschoben (Menschen)** – siehe §5 Frage 1 |
| D-7 | Einzelfreigabe nach Nutzen, Abhängigkeiten und Aufwand dokumentiert | Free-/Pro-Einstufung je Feature in R2-05 (R0-11 F2/BS-05/BS-07/BS-24/BS-29), Nutzenmessung R2-07 (F1 gegen R1: Zeit −79 %, Aktivierungen −95 %) | **erfüllt** |
| R2-GATE | Freigabe protokolliert | §6 | **offen** |

## 4. Läufe (PHP 8.5, lokal, 01.12.2026)

| Lauf | Ergebnis |
|---|---|
| phpcs | 0 Befunde |
| PHPStan | keine Fehler |
| Unit | 292 Tests grün (einschließlich `R2FreeBoundaryTest`, `CompatibilityMatrixTest`) |
| Integration (MariaDB, `ccap_test`) | siehe Abschlussbericht des Branches `r11-h` |
| Multisite | siehe Abschlussbericht des Branches `r11-h` |
| Free-Guard / Textdomain | 0 Befunde / 0 Probleme |
| `tools/docs/settings-doc.php --check`, `tools/i18n/check-address.php` | aktuell / OK |

Die CI-Lauf-ID wird beim Abzeichnen eingetragen: `<CI-Lauf-ID, Commit, Datum>`.

## 5. Offene Punkte und Fragen an die Inhaberin

1. **E-170 ↔ E-394:** E-170 verlangt Nutzertests geänderter Flows vor R2-GATE; E-394 verschiebt alles mit externen Personen nach „Nach R1 / vor Verkaufsstart“. Gilt E-394 auch für den Nutzertest vor R2-GATE (Gate mit Agententeil nach E-393 abzeichnen, Menschen-Runde vor Verkaufsstart)? Empfehlung: ja.
2. **Reste ohne Gate-Wirkung** (bitte bestätigen): Lernkarten aus Notizen, Modulschalter Notizen, Lerntipps-Starttexte, Vorlage im Setup-Assistenten, Ordner-Schritt der Deinstallation (R1-23 O-5).
3. **Kein Prüfer** (E-395): Freigabe ohne Zweitreview; Merge nach grünem Volltest auf drei Datenbanken.

## 6. Freigabe

| Rolle | Name | Datum | Entscheidung |
|---|---|---|---|
| Inhaberin | `<…>` | `<…>` | `<freigegeben / nicht freigegeben, Auflagen>` |

Nach der Unterschrift: TODO Z. 486 mit `— **Erledigt (<Datum>):** Nachweis docs/r2/R2-GATE-protokoll.md, Freigabe <Name>` abhaken.

# FLOW-205 · Kundenreisen (Kern): Spezifikation und E2E-Abnahme

Stand 07.12.2026 · Paket P3 · Entscheidungen E-848, E-849 · TODO Z. 815 (SEAM-106), Z. 816 (SEAM-107), Z. 877 (FLOW-205)

Dieses Dokument beschreibt die Reisen, die der freie Kern selbst trägt: Lernende, Trainer bzw. Kursverwaltung und Betrieb. Jeder Schritt nennt, was die Person sieht (Bildschirm, Statusmeldung) und was im System passiert. Die Skripte unter `tools/qa/e2e/` spielen genau diese Schritte in einem echten Browser durch; ein Schritt gilt nur als abgenommen, wenn das Skript ihn grün durchläuft.

## 1. Umfang und Abgrenzung

| Reise | Wer | Im Kern | Skript |
|---|---|---|---|
| Lernende | Person ohne Zugang, die einen Code einlöst und den Kurs bis zum Nachweis durchläuft | ja | `journey-learner.sh` / `.js` |
| Trainer/Kursverwaltung | Course Manager, dazu Rollenrechte von Course Trainer, Course Support und Lernenden | ja | `journey-trainer.sh` / `.js` |
| Betreiber | Systemstatus, Kennzahlen (`wp course-captain status`, `wp course-captain metrics`), Site Health | ja, als Teil beider Skripte | beide `.sh` |
| Käufer | Kauf im Shop, Zahlung, Erstattung im Shop | **nein** – Kauf und Zahlung gehören in die Connector-Pakete (captain-pro, ADR-002). Der Kern sieht nur das Ergebnis: Grant über einen Connector, Code-Einlösung, Widerruf durch die Quelle. Diese Kern-Seite ist in der Lernenden-Reise abgedeckt (J-L02, J-L03, J-L07). | – |

Der „Shop“ der Lernenden-Reise ist der neutrale E2E-Code-Einlöser `tools/qa/e2e/mu-e2e-code-redeemer.php` (Fähigkeiten `grant_source` und `code_redeemer`, Quellentyp `fake`). Eine Erstattung spielt `live-setup.php source grant.revoke <login> <code>` über denselben Connector-Client ein, so wie es ein Shop-Connector tut.

## 2. Lernenden-Reise (SEAM-106)

Konto `cc_e2e_ina` (ohne Zugang), Kurs „Kurs Alpha“ aus `cc-fixture-neutral-v1`.

| Schritt | Bildschirm | Was die Person sieht (Status) | Was im System passiert |
|---|---|---|---|
| J-L01 | Mein Lernen | Kein Kurs; Link „Redeem code“ | – |
| J-L02 | Code einlösen | Ausstehender Code: Hinweis „wird bestätigt“ (kein Fehler, keine `alert`-Rolle); Kursraum zeigt **nicht** „Access active“ | Einlöser antwortet `pending`; kein aktiver Zugang |
| J-L03 | Code einlösen → Kursraum | Gültiger Code: Erfolgsmeldung mit Kurslink; Kursraum „Access active“; Mein Lernen listet den Kurs | Grant über den Connector-Client (`grant.create`), genau eine Zugangs-Mail |
| J-L04 | Lektion | Lektion L-A-01 abgeschlossen, Lernfrage richtig beantwortet | Fortschritt gespeichert |
| J-L05 | Prüfungsraum | Prüfung gestartet; **offline** beantwortete Frage bleibt im Gerät, Hinweis „No connection …“ unten fest; wieder online wird sie gesendet; Person verlässt den Raum, Kursraum bietet „Continue exam“; derselbe Versuch mit allen Antworten; Abgabe → „Passed“ | Puffer in `localStorage` (Schlüssel = Sitzungs-UID), danach leer; Antworten serverseitig gespeichert |
| J-L06 | Nachweis | Ein gültiges Zertifikat, Seite öffnet | Outbox → Zertifikat ausgestellt |
| J-L07 | Kursraum, Mein Lernen | Nach der Erstattung im Shop: Kursraum zeigt nicht mehr „Access active“; Zertifikat bleibt gelistet (Nachweis der bestandenen Prüfung) | `grant.revoke` der Quelle; Wiederholung ändert nichts |

Nachlauf (`journey-learner.sh`): Mails an die Person gezählt, ein zweiter Outbox-/Mail-Lauf sendet nichts mehr; `wp course-captain metrics` meldet bei M-02 (verwaiste Pending-Grants) und M-04 (doppelte Seiteneffekte) `ok`; keine PHP-Meldung im Server-Log.

Nicht im Browser abgedeckt, sondern als Integrationstest: das Auslaufen eines Pending-Grants nach 24 h (E-201; `OpsMetricsTest::test_SEAM_109_orphaned_pending_grants`, `test_SEAM_109_read_only_rights_cli_and_site_health`) – 24 h lassen sich in einem Browserlauf nicht abwarten.

## 3. Trainer-/Kursverwaltungs-Reise (SEAM-107)

Konto `cc_e2e_author` (Course Manager), dazu `cc_e2e_trainer` (Course Trainer), `cc_e2e_support` (Course Support), `cc_fx_lea` (Lernende).

| Schritt | Bildschirm | Was die Person sieht (Status) | Was im System passiert |
|---|---|---|---|
| J-T01 | Kursliste, „Learners“ von Kurs Alpha | Kurs gelistet; Einschreibestatus; Tabelle der Lernenden mit Zugang; Formular „Give access“ | – |
| J-T02 | „Learners“ → „Give access“ | Dasselbe Formular dreimal gesendet (Doppelklick, Neuladen des POST): Meldung „Saved. 1 access changed.“, Ina **einmal** gelistet | Ein Grant (idempotent je Formularschlüssel), genau eine Zugangs-Mail |
| J-T03 | Lernenden-Detail | Fortschritt je Modul/Lektion, Link zurück | – |
| J-T04 | „Quizzes & exams“, „Grading“, „Certificates“, Zugangsregeln | Ergebnisse, Bewertung offener Antworten (wenn das Aufgaben-Modul an ist), Zertifikate, Regeln (Freischaltung, Drip, Teilzugang) | – |
| J-T05 | „System status“ | Prüfungen mit Status, keine Fehlerseite | – |
| J-T06 | Rollen | Course Trainer: kein Systemstatus, kein „Give access“, aber „Grading“; Course Support: Systemstatus ja, kein „Give access“; Lernende: kein Course-Captain-Bildschirm im Admin | Rechte aus `Roles::capabilities()` |

Nachlauf (`journey-trainer.sh`): genau eine Mail an Ina; `wp course-captain status` und `wp course-captain metrics` laufen ohne Fehler (Exit 0 oder 2 = Warnung, nie 1); keine PHP-Meldung im Server-Log.

## 4. Barrierefreiheit in den Reisen

Jede Seite beider Reisen wird geprüft: DOM-Prüfungen aus `a11y-checks.js` (Sprache, Titel, Landmarke, eine h1, Überschriftenfolge, zugängliche Namen, Alternativtexte, eindeutige IDs; im Admin zusätzlich Feldprüfungen) und axe-core (WCAG 2.0/2.1 A/AA, 2.2 AA) über `AXE_PATH`. Die Lernenden-Seiten J-L01…J-L03 laufen bei 390 px Breite und dürfen nicht seitlich scrollen. Im Admin wird nur der Inhalt (`#wpbody-content .wrap`) geprüft, nicht die Oberfläche von WordPress selbst.

Gefundene und behobene Befunde (07.12.2026):

| Befund | Seite | Behebung |
|---|---|---|
| axe `link-in-text-block`: Namen in den Zeilenköpfen der Lernenden-Tabelle nur farblich als Link erkennbar | Learners | `AdminUi::SETTINGS_CSS` unterstreicht Links in `th`; der Bildschirm lädt die Layoutregeln (`LearnersScreen::register`) |
| axe `target-size`: gestapelte Kontrollkästchen (Module, Spalten) mit weniger als 24 px Abstand | Learners | 4 px Außenabstand oben/unten für Kontrollkästchen und Optionsfelder im Admin-Inhalt |
| axe `target-size`: der feste Offline-Hinweis unten verdeckt Fragen-Links und am Seitenende „Submit exam“ | Prüfungsraum (offline) | Solange der Hinweis sichtbar ist, bekommt die Seite unten 8 rem Platz und `scroll-padding-block-end` (fokussierte Felder rollen über den Hinweis). Das Skript prüft am Seitenende, dass kein Bedienelement unter dem Hinweis liegt |

## 5. Läufe

```
AXE_PATH=<axe.min.js> CCAP_E2E_OUT=<dir> tools/qa/e2e/journey-learner.sh ccap_test_p3
AXE_PATH=<axe.min.js> CCAP_E2E_OUT=<dir> tools/qa/e2e/journey-trainer.sh ccap_test_p3
```

Lauf 07.12.2026 (Chromium, axe-core 4.10.2, PHP 8.5, frische Seite je Lauf):

| Lauf | Schritte | Seiten geprüft (axe an) | Mails | Kennzahlen | Ergebnis |
|---|---|---|---|---|---|
| `journey-learner.sh` | J-L01…J-L07 grün | 13 | 1 an Ina, Wiederholung 0 | M-01…M-04, M-06 `ok`, M-05 `info` | OK |
| `journey-trainer.sh` | J-T01…J-T06 grün | 10 | 1 an Ina | Status `warn` (Wartung/Permalinks der Testseite), Kennzahlen `ok` | OK |

## 6. Offene Punkte

- Ein zweites „Give access“ mit **neuem** Formular für dieselbe Person legt einen weiteren manuellen Grant an (kein Hinweis „already has this access“; der Hinweistext existiert, wird aber nur bei Quellen-Grants mit dauerhaftem Zugang ausgelöst). Keine zweite Mail. Frage an die Inhaberin (E-849).
- Course Trainer und Course Support öffnen „Learners“ (Leserecht `ccap_view_learner_details`), sehen aber kein „Give access“ – so gewollt laut R0-07 §3.1; im Lauf nur protokolliert.
- Käufer-Reise im Shop: in den Connector-Paketen abzunehmen.

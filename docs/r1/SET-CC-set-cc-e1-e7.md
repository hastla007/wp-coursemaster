# Nachweis SET-CC-03 / -07 / -08 / -17 / -P3 – Inhaber-Entscheidungen E1, E3, E4, E7 (E-383…E-386)

Stand: 01.12.2026 · Branch `r10-g` (main c3012be + WIP `r8-g` vom 25.11.2026) · Slice `set-cc-e1-e7`. Bezug: `TODO-WETTBEWERBSANALYSE.md`, Abschnitt „Einstellungen für den Verkauf“, und `docs/r0/ENTSCHEIDUNGEN.md` E-383…E-386. Frühere Nachweise: `docs/r1/SET-CC-laenderprofile.md`, `docs/r1/SET-CC-rechtstexte-zertifikat.md`.


> **Nachtrag 08.12.2026 (Merge mit main):** SET-CC-08 (Nummernschema) ist jetzt die Umsetzung von main (E-820…E-824: `{SEQ}`/`{SEQ:n}`/`{YEAR}`, Tabellen `ccap_counter` und `ccap_certificate_number`, Schema 1.3.0, Tests `CertificateNumberTest`; Nachweis `docs/r3/P2-pro-seams-nachweis.md`). Die hier beschriebene eigene Variante dieses Slices (Option `course_captain_certificate_numbers`, `{COURSE}`, Leerzeichen erlaubt, `test_SET_CC_08_number_scheme*`, zweiter CON-009-Eintrag) ist beim Merge entfernt worden. Der Abschnitt „SET-CC-08 · Nummernschema“ und die SET-CC-08-Tests unten sind nur noch Historie. Der Admin-Menü-Hook ist ebenfalls main's Umsetzung (E-832). SET-CC-03/-07/-17 bleiben unverändert aus diesem Slice.

## Ergebnis

| Punkt | Entscheidung | Stand |
|---|---|---|
| SET-CC-03 | E-383: neutrales Kästchen im Kern, Kassentext im Add-on | gebaut; **Rechtsprüfung** des Vorschlagstexts nach E-394 in NR1-02 (bleibt „ungeprüft“) → abgehakt mit Vermerk |
| SET-CC-07 | E-385: EU schlägt `click_to_load` vor; E-386: Altersgrenze legt der Betreiber fest | E4/E7 erledigt; **Rechtsprüfung** der Profilwerte in NR1-02 → abgehakt mit Vermerk |
| SET-CC-08 | E-384: Nummernschema frei mit `{YEAR}` `{SEQ}` | vollständig gebaut; seit 08.12.2026 gilt die Umsetzung von main (E-820…E-824) |
| SET-CC-17 | E-386: ohne Standard, der Betreiber legt sie fest | gebaut; **Rechtsprüfung** des Bestätigungstexts in NR1-02 → abgehakt mit Vermerk |
| SET-CC-P3 | – | Länderprofile, Zustimmung, Altersgrenze, Pflichttexte (SET-CC-06), Fristen (SET-CC-02) sind gebaut und als „Rechtsprüfung“ gekennzeichnet; USt auf E-Learning ist Verkaufslogik (Pro, SET-CC-19) und gehört nicht in den Kern; nach E-706 hing P3 nur noch an E1/E4/E7 und der Rechtsprüfung (NR1-01/NR1-02, E-394) → abgehakt mit Vermerk; P3-05…P3-07 in `docs/r1/SET-CC-pruefphase.md` nachgetragen |

## SET-CC-03 · Zustimmung zum sofortigen Beginn (E-383)

- **Register** (Tab Einschreibung, Abschnitt „Confirmations at self-enrollment“): `enrollment.withdrawal_consent` (bool, Standard aus) und `enrollment.withdrawal_consent_text` (Text ≤ 1000 Zeichen, leer = Standardtext). Beide tragen das neue Registermerkmal `legal_review = 'unreviewed'`: Das Formular zeigt am Feld zusätzlich zum bisherigen Absatz „Legal review“ den Zusatz **„unreviewed – legal review needed“** (de: „ungeprüft – Rechtsprüfung nötig“). Im Handbuch steht an der Bezeichnung „(ungeprüft – Rechtsprüfung)“, dazu ein Satz in der Legende. Der Hilfetext von `withdrawal_consent_text` zitiert den Standardtext in der Sprache der Oberfläche.
- **Dienst** `src/Access/EnrollmentConfirmations.php`: `required()` (verlangte Arten), `text( $kind, $course_id, $context )` (eigener Text oder Standardtext, dann Filter), `version( $text )` (`sha256:` + 16 Hex des Texts), `collect()` (prüft und baut den Datensatz), `from_meta()`.
- **Pflicht beim Einschreiben:** `SelfEnrollment::enroll( $actor, $course, $confirmations )` prüft die Bestätigung nur, wenn eine neue Einschreibung entsteht; ein laufender Grant wird wie bisher ohne Rückfrage zurückgegeben. Fehlt das Häkchen: `422 ccap_validation_failed` mit `reason: confirmation_required` und `errors {confirm_withdrawal: required}`. Es wird nichts angelegt.
- **Kursraum ohne JS:** Das Formular zeigt eine `fieldset` mit `legend` „Required confirmations“ und je Art ein beschriftetes Kästchen (`required`). Nach einem Versand ohne Häkchen erscheint `ccap_status=confirmation_required` als `role=alert`, und die Kästchen tragen `aria-invalid="true"`. **REST:** `POST /courses/{course}/enrollment` nimmt `confirm_withdrawal` / `confirm_min_age` an.
- **Speicherung:** im Grant `ccap_grant.meta.confirmations.withdrawal {confirmed_at, text, version, locale}`. `GrantService::create()` nimmt dafür neu das optionale Feld `meta` an. Die Audit-Aktion `grant.self_enrolled` erhält den Kontext `confirmations {withdrawal: <version>}`. Der Text selbst steht nur im Grant.
- **Datenschutz-Export:** neue Gruppe `cc-enrollment-confirmations` (Kurs, Art, Zeitpunkt, Version, Text, Sprache, bei Alter das Mindestalter) in `PrivacyService::export()`. Der Selbstbedienungs-Export `DataExport` nutzt denselben Exporter. Beim Löschen des Kontos verschwinden die Grants der Quelle `free_enrollment` wie bisher.
- **Add-on-Andockpunkt (kein Kassen-Code im Kern):** Filter `course_captain_enrollment_confirmation_text( $text, $kind, $course_id, $context )` mit `$context` `enrollment` oder `checkout`. Das Add-on liest den Kerntext mit `EnrollmentConfirmations::text( 'withdrawal', $course, 'checkout' )` oder ersetzt ihn. Gespeichert wird immer der angezeigte Text mit seiner Version. free-guard: 0 Befunde.

## SET-CC-17 · Mindestalter (E-386)

- `enrollment.min_age` (int 1–99 oder leer, Standard leer = keine Grenze, `legal_review = 'unreviewed'`). Ist ein Wert gesetzt, verlangt die Selbsteinschreibung das Kästchen „I am at least N years old or have the consent of a parent or guardian.“ (`_n()`, du/Sie identisch). Das Plugin prüft das Alter nicht. Gespeichert wird wie bei SET-CC-03 unter `confirmations.min_age`, zusätzlich mit `min_age`. Beide Kästchen lassen sich kombinieren.

## SET-CC-07 · Länderprofile (E-385, E-386)

- `assets/data/country-profiles.json`: EU `privacy.external_media_mode = click_to_load` (`legal: true`, ungeprüft). Die Markierung `open: E4` ist entfernt. `open.age_limit` bleibt in allen fünf Profilen `null`; statt `E7` steht jetzt `open: "operator"`.
- `CountryProfiles`: `open` akzeptiert neben `E<n>` den Wert `operator` (`OPEN_OPERATOR`). Für `open.age_limit` zeigt die Spalte „Aktueller Wert“ jetzt `enrollment.min_age` („No limit“ oder „16 years“). Status: „set by the operator; no suggestion, never applied“. Der Satz „… waits for a decision by the owner“ zählt nur noch `E<n>`-Einträge.
- **Umstellen durch den Betreiber:** Der Tab Datenschutz zeigt `privacy.external_media_mode` mit allen drei Werten (Test prüft `always_load` im Formular). „Alle Vorschläge übernehmen“ für EU übernimmt `click_to_load` jetzt nur auf ausdrücklichen Wunsch; die Werte bleiben im Audit-Kontext `unreviewed`.

## SET-CC-08 · Nummernschema (E-384)

- `certificates.number_scheme` (string ≤ 40, Standard leer = **bisheriges Format** `CC-XXXX-XXXX` aus der UID). Platzhalter: `{YEAR}` (Ausstellungsjahr in der Zeitzone der Website), `{SEQ}` (laufende Nummer, mindestens vier Stellen, **Pflicht, genau einmal**), `{COURSE}` (Kurs-ID). Erlaubte Zeichen sonst: `A–Z a–z 0–9 - _ / . #` und Leerzeichen. Feldregel `number_scheme` in `SettingsRules::check()` gilt für Formular, Import und WP-CLI. Meldung im Feld nach dem Muster „Error: …“.
- `src/Certificate/CertificateNumber.php`: Zähler in **einer** Option `course_captain_certificate_numbers` (JSON `{"2026": 12, "*": 3}`), mit `{YEAR}` je Jahr, sonst ein Zähler über alle Jahre. Die Zeile entsteht vor der Transaktion (`prepare()`, autocommit, `INSERT IGNORE`). In der Ausstell-Transaktion sperrt `SELECT … FOR UPDATE` die Zeile, das Hochzählen folgt danach. Parallele Ausstellungen warten aufeinander; eine zurückgerollte Ausstellung gibt ihre Nummer zurück, deshalb entstehen keine Lücken. Die Nummer wird vor jedem anderen lesenden Zugriff der Transaktion vergeben. Damit sieht die **Eindeutigkeitsprüfung** jede bestätigte Nummer (Suche im kanonischen Snapshot-JSON). Eine schon vorhandene Nummer wird übersprungen, etwa nach einem Wechsel des Schemas. Die Option steht im Deinstallations-Manifest.
- **Bestand bleibt unverändert:** Die Nummer steht einmalig im Snapshot (`display_id`). Korrekturen kopieren den Snapshot, Prüfseite und Liste lesen ihn. Ältere Zertifikate behalten `CC-XXXX-XXXX` samt Hash.

## Zusammenführung mit main (01.12.2026)

- WIP `r8-g` in `r10-g` (main c3012be) gemergt. Konflikte:
  - `SelfEnrollment::enroll()`: main hat inzwischen die Sperre je Lernende/Kurs (`NamedLock`/`Lease`, R0-21 §2.5). Die Prüfung der Bestätigungen (`EnrollmentConfirmations::collect()`), das Feld `meta` und der Audit-Kontext `confirmations` liegen jetzt **innerhalb** der Sperre. Doppelte Anfragen sehen also den ersten Grant und fragen nicht erneut.
  - `LearningArea`: die Kursraum-Zeile von main (`GrantNotices`, `code_hint`) übernommen, `enrollment()` erhält zusätzlich `$status`.
  - TODO, `docs/API.md` (Zeile `course_captain_country_profiles` aus dem WIP, Rest von main), `docs/API-CHANGELOG.md` (beide Seiten), `.po` per Vereinigung, `.mo` neu erzeugt.
- **Schon auf main vorhanden:** nichts von E-383…E-386. Die Schlussrunde (E-700…E-706) führte P3-05/P3-06/P3-07 als „wartet auf Inhaber“. Diese Zeilen sind jetzt nachgetragen.
- **Code-Einlösung (R3-13, `/lernen/code-einloesen`, `POST /me/codes/redeem`) und andere Zugangswege:** Die Bestätigungen gelten **nur** für die kostenlose Selbsteinschreibung des Kerns. Gründe:
  - E-383 legt den Kassentext ins Add-on.
  - Ein Code stammt aus Kauf oder Gutschein des Connectors. Das Zielkurs-Ergebnis kennt erst der Redeemer (Kurs optional), und der Grant gehört der Quelle des Connectors.
  - Eine Pflichtbestätigung dort würde den R3-04-Vertrag der Route ändern.

  Das Add-on holt die Zustimmung an seiner Kasse ein, mit `EnrollmentConfirmations::text( 'withdrawal', $course, 'checkout' )` bzw. dem Filter. Dasselbe gilt für Gruppenplätze, Einladungen und manuelle Zugänge. Diese Abgrenzung steht im Handbuch (`docs/user/admin.md` §3) und ist als Frage an den Inhaber offen (siehe unten).
- **Handbuch:**
  - `docs/user/admin.md`: §3 Bestätigungen, §6 Nummernschema; die Notiz „`enrollment.*` ohne Wirkung“ ist korrigiert.
  - `docs/user/datenschutz.md`: Speicherort, Exportgruppe `cc-enrollment-confirmations`, EU-Vorschlag `click_to_load`.
  - `docs/user/lernende.md`: Selbst einschreiben mit Bestätigung.

## Tests

- `tests/integration/SettingsEnrollmentConfirmationsTest.php` (4 Tests, Gruppen `SET-CC-03`, `SET-CC-17`):
  - aus als Standard
  - Pflicht, Speicherung, Audit und Export
  - wiederholte Anfrage ohne Rückfrage
  - eigener Text erzeugt eine neue Version
  - Filter mit Kontext `checkout`
  - REST 422/200
  - Mindestalter mit Grenzen 0/100 und Kombination
  - Tab mit Markierung „unreviewed“, Handbuch, Export/Import, WP-CLI
  - A11yDom-Prüfung von Kursraum und Tab
- `tests/integration/CertificateTest.php`:
  - `test_SET_CC_08_number_scheme`:
    - Standard = UID-Format
    - 7 ungültige Schemata
    - `CERT-{YEAR}-{SEQ}` → `-0001`, `-0002`
    - altes Zertifikat byte-gleich
    - Prüfseite und Korrektur behalten die Nummer
    - Zählerschlüssel je Jahr/alle Jahre
    - doppelte Nummer wird übersprungen (`-0003`)
    - `{COURSE}`
    - Manifest
  - `test_SET_CC_08_number_scheme_parallel_issue`: 6 parallele Ausstellungen (RaceRunner, eigene Verbindungen) plus ein Duplikat derselben Evidenz. Erwartet werden genau `P-<Jahr>-0001…0006` ohne Lücken, ein Zertifikat je Evidenz und Zählerstand 6. Lokal dreimal hintereinander grün.
- `tests/integration/CountryProfilesTest.php`: Datei ohne `E4`/`E7`, EU-Video `differs` und anwendbar, Alter `open`/`operator` mit aktuellem Betreiberwert, Tab Datenschutz bietet `always_load`, „Alle übernehmen“ übernimmt `click_to_load` und nie die Altersgrenze.
- `tests/integration/SettingsRegisterAuditTest.php`: Testwert für `certificates.number_scheme` im Rundlauf.

- `tests/integration/ConcurrencyGaps2Test.php` (CON-009, von main): `CertificateNumber.php` steht jetzt in der Liste der geprüften sperrenden Lesezugriffe. Gesperrt wird eine `wp_options`-Zeile über den eindeutigen Schlüssel `option_name`; die Zeile wird vorher außerhalb der Transaktion angelegt.
- **Gates 01.12.2026 (PHP 8.5, DB `ccap_test_g`):**
  - phpcs: 0
  - phpstan: keine Fehler
  - Unit: 288 Tests grün
  - Integration: 929 Tests, 3 übersprungen. Der einzige Fehler war CON-009, er ist behoben (Test danach einzeln grün).
  - Multisite: 944 Tests grün, 3 übersprungen
  - free-guard: 0
  - textdomain-lint: 0
  - `settings-doc --check`: grün
  - `check-address`: OK
  - POT neu erzeugt; alle 3392 msgids sind in du und Sie übersetzt.

## Doku, Vertrag, Übersetzung

- `docs/EINSTELLUNGEN.md` neu erzeugt (`settings-doc.php --write`, `--check` grün).
- `docs/API.md`: Hook-Zeile, Absatz „Einstellungen SET-CC-03/-07/-08/-17“, Ergänzung `open: "operator"`.
- `docs/API-CHANGELOG.md`: neue Zeile.
- `docs/api/hooks.v1.json`: Snapshot mit `CCAP_UPDATE_SNAPSHOTS=1`.
- `docs/user/entwickler.md`: Hook-Zeile.
- 19 neue msgids (davon 1 Pluralform) in `course-captain-de_DE.po` (du) und `-de_DE_formal.po` (Sie); `.mo` neu erzeugt; `check-address`: 0 Befunde; textdomain-lint: 0.

## Offen

- **Frage an den Inhaber:** Soll das Mindestalter (E-386) auch vor einer Code-Einlösung abgefragt werden? Dafür müsste `POST /me/codes/redeem` ein optionales Feld erhalten (additiv); heute holt sie nur die Selbsteinschreibung ein.

- **Rechtsprüfung** von Standardtext Widerruf, Bestätigungstext Alter und EU-Profilwert. Bis dahin bleiben sie „ungeprüft“. Nach der Prüfung genügt in den Profilen `reviewed: true`. Für die Registerfelder ersetzt man `legal_review = 'unreviewed'` durch `true`.
- USt auf E-Learning (SET-CC-P3): Verkaufslogik im Add-on (SET-CC-19), im Kern bewusst nicht gebaut.
- E-705 (Datumsform Zertifikat, Texte AT/CH) wartet weiter auf den Inhaber; kein Teil dieses Slices.

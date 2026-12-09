# R0 – Offene Entscheidungen für den Auftraggeber

**Stand:** 16.11.2026 · **Zweck:** Alle Fragen, die aus den R0-Arbeiten entstanden sind und die nicht technisch, sondern vom Auftraggeber zu entscheiden sind. Doppelte Fragen aus verschiedenen Inventurteilen sind zusammengeführt. Jede Zeile nennt eine **Empfehlung**.

**Stand 16.11.2026: Alle Entscheidungen sind getroffen** – teils durch den Auftraggeber (Beschlussprotokoll), teils durch Claude im Auftrag (Abschnitt „Von Claude entschieden“). Die Abschnitte 1–41 darunter sind die ursprünglichen Fragen mit Empfehlung.

~~**So antworten:**~~ z. B. „Alle Empfehlungen annehmen außer E-12 (Option B) und E-30 (nein)“. Erst danach werden die betroffenen R0-Dokumente von „Vorschlag“ auf „beschlossen“ gesetzt und die Tasks abgehakt. **R0-GATE und damit jede Implementierung (R1) bleiben bis dahin gesperrt.**

Quellen: `R0-01-baseline.md`, `R0-02-inventar/A…E`, `R0-32-suite-traceability.md`, `R0-36-suite-vertragsdeltas.md`. Die Kürzel in der Spalte „Herkunft“ verweisen auf die Abschnitte „Entscheidungsbedarf“ dort.


## Beschlussprotokoll (Auftraggeber, 16.11.2026)

| ID | Beschluss | Abweichung von Empfehlung |
|---|---|---|
| E-01 | **Nein – Clean Room.** Kein Code aus learnboating wird übernommen; nur Verhalten wird nach Spezifikation neu implementiert. „reuse/abstract“ in der Inventur bedeutet ab jetzt „Verhalten nachbauen“, nicht „Code kopieren“ | **ja** |
| E-02 | Nur synthetische, neutrale Testpakete | nein |
| E-03 | LB-Import höchstens als separates Migrationswerkzeug | nein |
| E-04 | Keine Rechtstext-Vorlagen, nur Datenschutz-Bausteine | nein |
| E-05 | Keine App-API in R1, nur Web-API mit Cookie+Nonce | nein |
| E-06 | Einheitlicher Fehlercode-Katalog ab R1 | nein |
| E-07 | Offiziell nur Single-Site | nein |
| E-08 | InnoDB und JSON-Funktionen Pflicht | nein |
| E-09 | Free über WordPress.org, Pro über License Captain | nein |
| E-10 | **Website-Härtung im Kern** (Login-Limit, XML-RPC, Security-Header). Folge: E-46 fail-closed gilt auch für Login/Reset im Free-Kern; Konfliktmatrix mit Security-Plugins (R0-20) wird Pflicht; Härtung braucht Schalter und Erkennung vorhandener Security-Plugins | **ja** |
| E-11 | PHPUnit + WP-Testsuite und Playwright | nein |
| E-12 | **Plattformmatrix neu festlegen**, LB-Werte nicht als Startwert (R0-20/E-195 bilden die eigenständige Festlegung) | **ja** |
| E-13 | CI-Deploy zu WordPress.org nur bei grüner CI, Tag auf main und manueller Freigabe | nein |
| E-14 | Einfacher Drip in Free, Kampagnen/Gruppen-Drip in Pro | nein |
| E-15 | Schnupperbereich in R1 Free | nein |
| E-16 | FAQ/Tipps-Mechanik R1 Free, Starttexte R2; öffentliche Website-FAQ bleibt Theme/Drittplugin | nein |
| E-17 | Gruppen in Free, auch ohne Kauf; Besitzer verwaltet; delegierte Verwaltung/Reporting Pro | nein |
| E-18 | Rechtestatus-Sperre in R1 Free, nur für importierte/fremde Inhalte | nein |
| E-19 | Admin-Protokollansicht in R1 Free | nein |
| E-20 | **Lösungserklärungen sind ein eigenes Pro-Feature.** Free zeigt nur richtig/falsch und die richtige Antwort nach E-147; Erklärungstexte werden nur mit Pro ausgeliefert. Folgen: R0-08 §4.5, R0-11 Matrix, E-147 und Entitlement-Zuschnitt E-95 anpassen; Free-Kern speichert Erklärungstexte trotzdem (Import/Export, kein Datenverlust bei Pro-Ende) | **ja** |
| E-21 | Ein Karteikartentyp mit zwei Modi, R1 Free | nein |
| E-22 | **Neutraler Fragetyp „Zahl mit Toleranz“ in R1 Free** (Ersatz für den Navigationstrainer, ohne Code aus NavigationCheck; Fallstudie nicht). Folge: R0-08 §3 Fragetypen, R0-22 Validierung (Toleranz, Einheit), R0-04/E-69 anpassen | **ja** |
| E-23 | Prüfungsmodus „offiziell“ gestrichen; Regel freigegeben/Entwurf + Kennzeichen „verkürzt“ | nein |
| E-24 | Erinnerung vor Ablauf in Pro, nur zahlende Käufer | nein |
| E-25 | **Kursbeziehung „enthält“ (Bundle) und Mitgliederrabatt werden wie in LB übernommen** (Phase siehe E-25a) | **ja** |
| E-26 | **Abhängige Zusatz-Grants in R1** (Zusatzmodul läuft so lange wie der Basiskurs). Folge: R0-09 Grant-Automat um Abhängigkeitskette erweitern | **ja** |
| E-27 | **Zugang je Modul** statt je Kurs mit Scopes. Folge: Grant-Schlüssel in R0-06/R0-09 bekommt `module_id` (NULL = ganzer Kurs), effektiver Zugang und Freischaltprüfung (R0-08 §1) arbeiten je Modul, Gruppenplätze und Woo-Mapping je Modul möglich | **ja** |
| E-28 | Einladungslinks nach LB-Regeln übertragbar, plus Option „nur eingeladene Adresse“ | nein |
| E-25a | Bundle (ein Grant schaltet mehrere Kurse frei) in R1 Free; Mitgliederrabatt im WooCommerce-Adapter R3.1 | nein |
| E-29 | Kein Wiederaufleben nach Refund; neuer Kauf = neue Grant-Revision mit Audit | nein |
| E-30 | R3.1 mit Kontopflicht; Claim-Token später (bewusste Abweichung von CORE-SPEC-002) | nein |
| E-31 | **Gutscheinziel kann beides sein:** neutrales Course-Captain-Zugangsangebot **oder** WooCommerce-Produkt. Folge: Voucher-Connector (R3.2) unterstützt zwei Zieltypen; R0-40 und R3-04 müssen beide Wege spezifizieren | **ja** (erweitert) |
| E-32 | Keine Geld-zurück-Garantie; Kern sendet nur ein neutrales Nutzungsereignis | nein |
| E-33 | **Deutsche Shop-Rechtspflichten und PayPal/Klarna-Webhooks werden wie in LB übernommen** (Widerrufsbutton, Bestellknopf, Preisangaben, Rechtstexte in Mails, OSS-Schwelle, Zahlungs-Dispute). Wegen E-01 Clean Room als Neuimplementierung nach Verhalten; Ort: WooCommerce-Adapter R3.1 (Pro, E-53). Folge: R0-04 BS-Z und R3-02/R3-03 erweitern; juristische Prüfung durch den Betreiber | **ja** |
| E-34 | **Woo-Produkte werden automatisch aus Kursen/Modulen angelegt und gepflegt** (R3.1). Folge: Produkt-Sync mit Konfliktregeln (manuelle Änderungen am Produkt, Löschung, Preis) in R3-02 spezifizieren | **ja** |
| E-35 | Gutschein-Storno entzieht nur den Voucher-Grant; Lernhistorie bleibt | nein |
| E-36 | Ein Gutscheincode pro Gruppenplatz | nein |
| E-37 | Course meldet in v1 keine Verkäufe an Affiliate Captain | nein |
| E-38 | **Öffentliche Course-Events, Read-API und Connector-Registry sind Pro.** Free behält nur die interne Outbox für eigene Zwecke (Mails, Audit). Folge: R1-43 (E-182) wird auf „interne Outbox“ reduziert; Registry, öffentliche Events und Pull-API wandern in R3/Pro; E-119/E-120 gelten für Pro; R0-19 §5 und R0-11 anpassen | **ja** |
| E-39 | **Schreibende Workflow-Aktionen (Zugang anlegen/entziehen) schon in v1**, über die Grant-Quelle `workflow` mit Idempotenz und Audit. Achtung: Das Workflow-Captain-Konzept schließt das für das LMS-Muster aus (R0-32) – Abstimmung mit Workflow Captain nötig; wegen E-38 Teil von Pro/R3 | **ja** |
| E-40 | Connectoren zu Form/Workflow/Review in Course Pro, erst wenn die Partner-Registries existieren | nein |
| E-41 | Review Captain prüft die Kommunikationsberechtigung; Course liefert nur den Empfänger | nein |
| E-42 | Produkt `course-captain-pro` bei License Captain vor R3-18 beauftragen (nach Neuzuschnitt E-95); Zugriff auf captain-pro für die Prüfung nötig | nein |
| E-43 | Automatische Kontolöschung nach Löschantrag standardmäßig aus, Opt-in | nein |
| E-44 | LB-Aufbewahrungsfristen als änderbare Defaults; juristische Bestätigung durch den Betreiber | nein |
| E-45 | **Externe Medien werden ohne Klick-Einwilligung direkt geladen.** Hinweis: Das widerspricht R0-10 §5, R0-17 (Consent) und R0-31 (Privacy by Default) und ist datenschutzrechtlich riskant (Übermittlung an YouTube/Vimeo ohne Einwilligung); WordPress.org verlangt die Offenlegung externer Dienste in der readme. Rückfrage dazu in E-45a | **ja** |
| E-46 | Fail-closed für Login, Reset, Registrierung, Claim, Einlösen, Einladungen, Datenschutzanträge; Lernen fail-open; bekannte Geräte dürfen weiter einloggen | nein |
| E-47 | Hybrid: Inhalte als CPT, Massendaten/Transaktionen in eigenen Tabellen | nein |
| E-45a | Einstellung `external_media_mode`, **Default „immer laden“**, umschaltbar auf „Klick zum Laden“; Hinweis im Setup-Assistenten und Offenlegung der externen Dienste in der readme | ja (Präzisierung zu E-45) |
| E-48 | Harte Fremdschlüssel nur zwischen cc-Tabellen | nein |
| E-49 | Netzwerkaktivierung in R1 blockiert | nein |
| E-50 | Fragenrevisionen werden erst beim Versuchsstart fixiert | nein |
| E-51 | Lernstände bis Kontolöschung, Versuche/Zertifikate 10 Jahre, Rohantworten 2 Jahre nach Kursende (änderbar, juristische Bestätigung durch Betreiber) | nein |
| E-52 | Lastannahmen bestätigt: 10.000 Lernende, 100 Kurse, 100.000 Fragen, 500 gleichzeitige Prüfungen | nein |
| E-53 | WooCommerce- und Voucher-Connectoren sind Pro | nein |
| E-54 | Jede R2-Zuordnung bekommt eine R2-Task oder wandert in den R4-Pool | nein |
| E-55 | Abweichungen vom LB-Verhalten gibt der Auftraggeber schriftlich über die Abweichungsliste in R0-05 frei | nein |
| E-56 | Referenzlauf des LB-Plugins (nur Ausführen, kein Code) für Fälle mit Rechenlogik | nein |
| E-57 | durch E-195 ersetzt, wird dort entschieden | – |
| E-58 | CI: MariaDB 10.11 und 12.3 (bzw. 11.8 LTS), MySQL 8.4; MySQL 8.0/MariaDB 10.6 best effort | nein |
| E-59 | Doku nennt Shared-Hosting-Klasse „bis 50 gleichzeitige Prüfungen“ (wird in R1-22 gemessen) | nein |
| E-60 | Zeitbudgets sind Release-Gate für R1-GATE | nein |
| E-61 | Letzte zwei Versionen von Chrome, Edge, Firefox, Safari + Firefox ESR, iOS Safari, Android Chrome | nein |
| E-62 | „eigen“ aus Fremdpaket wird als „lizenziert“ gespeichert | nein |
| E-63 | Reimport: lokal gewinnt, Wahl je Objekt im Dry-run | nein |
| E-55a | Alle 25 Abweichungen vom LB-Verhalten (R0-GATE-protokoll §6) schriftlich freigegeben | nein |
| E-326 | Kursabschluss/-zertifikat nur mit allen Pflichtmodulen; zusätzlich optionaler Modul-Abschlussnachweis | nein |
| E-327 | Clean Room als Spec-Barriere: R1-Implementierung nur mit docs/r0, ohne LB-Klon; LB-Klon der Spezifikations-Session wird gelöscht; Referenzlauf durch getrennte Prüfrolle | nein |
| E-328 | Fixture-Bau und Referenzlauf als Eingangskriterium von R1-18 statt Gate A | nein |
| E-329 | Juristische Bestätigung der Fristen und von „externe Medien immer laden“ ist Eingangskriterium von R1-GATE, nicht von Gate A | nein |
| E-330 | **R0-GATE (Gate A) freigegeben** am 16.11.2026 mit den Auflagen im Gate-Protokoll | – |
| E-331 (F-1) | Prüfungsteile können mehrere Blueprint-Module umfassen (Teilbestehensregel über Modulgruppen); wird nachgebaut | nein |
| E-332 (F-2) | Kostenloser Teilumfang mit eigener Grenze je Art (Fragen, Lektionen, Prüfungsbögen, Dateien); wird nachgebaut | nein |
| E-333 (F-6/F-7) | Freigegebene Abweichungen: Join-Token nicht frei setzbar (nur Hash, E-112); paralleler Prüfungsstart 409 `ccap_exam_start_busy`; fremder Kurs 404 statt 403 | nein |
| E-334 (GM-180) | Freigegebene Abweichung (23.11.2026): kein Einstellungsschlüssel `default_access`; Zugang entsteht nur über Grants und `free`-Regeln (R1-31 A-2, GM-081) | nein |
| E-335 (GM-068) | Backfill für Altzeilen ohne `due_at` bleibt nur im Migrationswerkzeug (E-03), nicht in `Migrator::core_backfills()` (23.11.2026) | nein |
| E-336 | Redaktionelle Angleichung der R0-Dokumente an R0-19/R0-10 (23.11.2026): Monitor `GET /monitor` (Alias `/health`) mit Header `X-CC-Monitor-Key` (R0-13); `package_id` der Fixture-Pakete aus dem Inhalt gebildet (R0-05 §2.6); `ccap_access_exists` (409) und `ccap_user_required` (401) im Fehlerkatalog R0-19 §3 | nein |
| E-337 (E-332) | Karteikarten zählen im kostenlosen Teilumfang als Fragen; keine eigene Kartengrenze (23.11.2026) | nein |
| E-338 (GM-038/GM-150/GM-136) | R0-19 gilt für Statuscodes: abgelaufene Prüfung `410 ccap_exam_expired`, fehlender Antwortschlüssel `428 ccap_idempotency_key_required`; R0-05 angeglichen. GM-136 wird einmal lokal im Vollumfang (20 000 Fragen) gefahren, sonst gilt der skalierte Nachweis (23.11.2026) | nein |
| E-339 (AG-05) | Einmalige, dokumentierte Abweichung von E-204: Für den ersten R1-Merge (PR hastla007/wp-coursemaster#3) zählt das Code-Review der Koordinations-Sitzung (KI) als zweites Review. Entscheidung der Inhaberin am 23.11.2026, im Chat bestätigt. Ab dem nächsten Merge gilt wieder das Vier-Augen-Prinzip mit menschlichem Reviewer (AG-05 bleibt offen) | nein |
| E-340 (E-328) | Referenzlauf in Variante A: die getrennte Prüfrolle führt die Quelltests des Originals für die 9 Rechenlogik-Fälle aus (nur Ausführen, E-56); kein Paket-Zwilling im Originalformat (Spec-Barriere E-327). Entscheidung durch Claude im Auftrag der Inhaberin („mach was du am besten findest“, 23.11.2026) | nein |
| E-341 (R1-29) | Usability-Abnahme in zwei Teilen: Runde 1a jetzt (Pilot, Expertendurchläufe, testbare Aufgaben), Runde 1b nach den fehlenden Oberflächen; Schwellen E-166 gelten je Runde. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-342 (R1-29 W-12) | Die für ★-Aufgaben fehlenden Oberflächen (Selbstanmeldung B-02, Fragen-/Prüfungs-/Bewertungs-Editor, Import-Oberfläche, Smarttrainer/Fehlertraining/fällig, Abgabe, Besitzer-Oberfläche inkl. R-31/R-32, Vorschau, Alt-Text-Regel B-05, Reihenfolge/Lückentext im Prüfungsraum) werden in R1 nachgebaut, nach den bestehenden R0-Spezifikationen. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-343 (h3 F-1) | Installations-UUID `course_captain_installation_uuid` entsteht beim ersten Bedarf (Export oder Import), nicht bei der Aktivierung (LIC-008/MS-005 bleiben unverändert); der Export schreibt `source.system = site-<uuid8>` und `exported_from_site` nach R0-10 §6.1; `backup-check` meldet eine fehlende UUID als Hinweis (`ok`), eine unlesbare als `fail`. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-344 (h3 F-2/F-3) | Cookie `ccap_exam_purge` (Session, nur Flag „Puffer leeren“) wird ins Speicherinventar R0-17 §5.1 und den Datenschutz-Textvorschlag aufgenommen; nach Sitzungsablauf ohne Abmelden wird der Prüfungspuffer nicht aktiv geleert (Schutz unbestätigter Antworten, GM-050; anderes Konto sieht ihn nicht). Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-345 (h3 F-4) | „Erneut prüfen“ (Ablage-Selbsttest) ist eine lesende Prüfung und läuft als `job_retried` ohne Pflichtbegründung; begründungspflichtig bleiben nur datenverändernde Wartungsaktionen (`maintenance_action`, R0-13 §4.1). Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-346 (Suite S1–S11) | Suite-weite Inhaber-Entscheidungen zur Einstellungs-Analyse (23.11.2026, über die Lizenz-Sitzung): S1 Pro-Hinweis als graue, ausblendbare Textzeile am Tab-Ende, kein Funktions-/Lizenzcode im Kern; S2 Geschäftspolitik ist Einstellung mit sicherer Vorgabe, Filter gewinnt; S4 de_DE = „du“, de_DE_formal = „Sie“, englische Quelltexte; **S5 Pro-Rechte nur „geplant“, Hinweiszeilen erscheinen erst, wenn die Funktion verkauft wird**; S6 Logo und Absender auf Belegen/E-Mails frei; S8 Länderprofile DE, AT, CH (Prüfung vor Verkaufsstart) + EU + OTHER neutral, als „nicht geprüft“ gekennzeichnet, immer Vorschlag mit Vorher/Nachher; **S9 Aufbewahrung: neue Installationen technische Vorgabe „nie löschen“, Länderprofil schlägt Fristen vor, Website-Zustand mahnt; bestehende Installationen unverändert** (ersetzt für Neuinstallationen die bisherigen Standardwerte von E-44/E-51/E-92/E-143/E-145/E-150/E-289; die Werte bleiben als Vorschläge und für bestehende Installationen); S10 Deinstallation: Vorgabe „Daten behalten“ (Course Captain bereits so). S3/S7/S11 betreffen andere Plugins | nein |
| E-347 (h9 F-1/F-2) | Query-Budgets R0-14 werden kalt gemessen (leerer Objekt-Cache). OP-04 (Antwort speichern im Lernen): Budget 16 Abfragen gesamt, davon ≤ 4 Schreibzugriffe in der Transaktion – die Mehrkosten stammen aus beschlossenen Schutzmechanismen (Idempotenz E-299/R0-19 §2.1, Rate-Limit in der DB, Zugriffsprüfung je Anfrage). OP-06 (Prüfungsantwort speichern): 8 kalt / 6 mit Objekt-Cache, weil die sofortige Bewertung die Revision braucht. Keine Schema- oder Ablaufänderung. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026); Messung auf R-M bleibt maßgeblich | nein |
| E-348 (h11 F-1…F-11) | Lesarten der Lernenden-/Gruppen-Oberflächen (E-342) bestätigt, wie in `docs/r1/R1-16-ui-nachtrag-h11.md` umgesetzt: Grant-Quelle `free_enrollment` (R0-11; R0-27 SET-070 redaktionell angleichen); Selbstanmeldung mit Scope `all` wie manuelle Freischaltung; Gruppe anlegen und Plätze ändern bleiben Verwaltung (A-10, R0-09 §4.2), Besitzer sieht Plätze; R-32 liefert `seat_id` bis eine Platz-UID nötig wird; R-31 nur angemeldet (GM-104 hat Vorrang vor L-17); Besitzer-REST R-33…R-37 und Wartezeit-Anzeige F3.7 als Folgeaufgabe; Rate-Limits Vorschau 60/Konto · 120/IP, Beitritt 10/30 je Stunde als Startwerte (Filter, Geschäftsregel S2); Lückentext-Marker `{{id}}`; „Einschreibung geschlossen“ (E-108) als Folgeaufgabe; Fehlertraining über Modus `wrong`. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |
| E-349 (h10 F-1…F-5) | Autoren-Oberflächen (E-342): Usability-Kit schreibt den absichtlich fehlenden Alt-Text ohne `role="presentation"`, damit VAL-140 ihn meldet; „dekorativ“ = `alt_text = ''` bzw. im HTML `data-ccap-decorative`/`role`/`aria-hidden`, `NULL` = fehlend (leerer Alt-Text aus dem Block-Editor ist damit Blocker nach E-131); Fragebild als `<figure>` vor dem Fragetext (kein neues Vertragsfeld nach R0-19); Entwurfssicherung ungespeicherter Eingaben im Browser (UX-012). Nicht gebaute Teile als Folgeaufgaben UI-F8. Entscheidung durch Claude im Auftrag der Inhaberin (23.11.2026) | nein |

### Von Claude entschieden (Auftrag des Auftraggebers vom 16.11.2026: „überlege was am besten ist“)

Alle folgenden Punkte sind technische, gestalterische oder Prozessentscheidungen. Jede Empfehlung wurde gegen die Beschlüsse oben geprüft; wo ein Beschluss sie berührt, steht „angepasst“. Der Auftraggeber kann jeden Punkt jederzeit ändern.

| ID | Beschluss | Entschieden von |
|---|---|---|
| E-64 | Empfehlung übernommen: **Nein**; das Feld wird im Format nur reserviert | Claude |
| E-65 | Empfehlung übernommen: **Standardmäßig geschützt über PHP ausliefern** (LB: öffentlich in `uploads/`, nur die Frage gesperrt) | Claude |
| E-66 | Empfehlung übernommen: **Nur per Opt-in** mit Hinweis | Claude |
| E-67 | Empfehlung übernommen: **1:1 in R1**, aber mit eigener `activity_uid`, damit 1:n später ohne Fortschrittsmigration möglich ist | Claude |
| E-68 | Empfehlung übernommen: **Ja** (`cc_exam_session`, Modus `quiz`); unbewertete Quizze nutzen die Lernmodus-Engine | Claude |
| E-70 | Empfehlung übernommen: **Nur `manual_confirm` durch den Lernenden**; nachweisbasierte Abschlüsse nie; Reset durch die Kursverwaltung mit Audit | Claude |
| E-71 | Empfehlung übernommen: **Ja, wenn ein Limit gesetzt ist**; sonst könnte man Fragen durch Abbruch sichten | Claude |
| E-72 | Empfehlung übernommen: **Einstellung** „automatisch abgeben nach x Tagen Inaktivität“, standardmäßig aus | Claude |
| E-73 | Empfehlung übernommen: **Nein**: abgeleitet aus Versuchen und Zertifikaten plus `competency_validity_days`; Tabelle erst mit manuellen bzw. externen Nachweisen | Claude |
| E-74 | Empfehlung übernommen: **Im Datenvertrag ab R1** (`evaluation_no`, Revision mit Audit), Oberfläche erst mit dem Gradebook (Pro); nie automatisch | Claude |
| E-75 | Empfehlung übernommen: **`evaluated` mit `end_reason`** (LB-Parität); Konzept 28.3 wird redaktionell angepasst | Claude |
| E-76 | Empfehlung übernommen: **`manual_confirm`** als Standard; „≥ 90 % angesehen“ als Option mit Hinweis auf Selbstauskunft des Players | Claude |
| E-77 | Empfehlung übernommen: **`all_or_nothing` und `proportional_penalty`**; `per_option` erst nach didaktischem Review | Claude |
| E-78 | Empfehlung übernommen: **Ja** (Delta zu R0-06) | Claude |
| E-79 | Empfehlung übernommen: **Ja**; LB hat keine Konto- oder Lernsperre | Claude |
| E-80 | Empfehlung übernommen: **In R1 site-weit**, kursbezogene Kursmanager erst später | Claude |
| E-81 | Empfehlung übernommen: **Minimieren**: Name bzw. Anzeigename, E-Mail-Adresse nur maskiert oder per eigener Cap | Claude |
| E-82 | Empfehlung übernommen: **Ja, mit Audit-Eintrag** | Claude |
| E-83 | Empfehlung übernommen: **Nur `administrator`**; `editor` und `shop_manager` nicht automatisch | Claude |
| E-84 | Empfehlung übernommen: **Nein, er darf nur einschränken.** Zugang entsteht ausschließlich über einen Grant | Claude |
| E-85 | Empfehlung übernommen: **Ja**, bis ein Admin bestätigt | Claude |
| E-86 | Empfehlung übernommen: **`catch`** (zurückhalten und anzeigen) | Claude |
| E-87 | Empfehlung übernommen: **Konstante in `wp-config.php`**, sonst verschlüsselt in der DB mit `COURSE_CAPTAIN_SECRET_KEY` | Claude |
| E-88 | Empfehlung übernommen: **Admin-Liste**; Standardaktion „verwerfen“ | Claude |
| E-89 | Empfehlung übernommen: **Setting plus Eingabe des Site-Namens**, mit Audit | Claude |
| E-90 | Empfehlung übernommen: **Ja**, aber nur, wenn das Release keinen Contract-Migrationsschritt enthält | Claude |
| E-91 | Empfehlung übernommen: **RPO 24 h, RTO 4 h** als Empfehlung, nicht als Zusage | Claude |
| E-92 | Empfehlung übernommen: **Abweichend vom Agentenvorschlag („nur dokumentieren“): Lösch-Tombstones außerhalb des normalen Datenbestands führen und nach jedem Restore automatisch erneut anwenden.** „Nur dokumentieren“ reicht für Art. 17 DSGVO voraussichtlich nicht; rechtliche Bestätigung durch den Betreiber | Claude |
| E-93 | Empfehlung übernommen: **Ja, Grants und Widerrufe laufen weiter** (sonst zahlen Kunden ohne Zugang oder behalten ihn trotz Erstattung). Nur neue Zuordnungen und Konfigurationsänderungen sind gesperrt | Claude |
| E-94 | Empfehlung übernommen: **Lizenzende:** Konfiguration wirkt eingefroren weiter. **Add-on deaktiviert:** Rückfall auf Free-Verhalten, Daten bleiben erhalten | Claude |
| E-95 | Entitlement-Schlüssel neu zuschneiden; neu `course.explanations` (wegen E-20), `course.events`/`course.connectors` (wegen E-38); `drip_content`, `certificates`, `groups` entfallen als Free-Funktionen | Claude: angepasst an Beschlüsse |
| E-96 | Empfehlung übernommen: **HTML- und Druckansicht in Free**; serverseitiges PDF und Designer erst in Pro | Claude |
| E-97 | Empfehlung übernommen: **Standardmäßig aus**, je Nachweis vom Lernenden freizugeben | Claude |
| E-98 | Berichte Basic in Free: Fortschritt je Lernendem, Bestehensquote je Prüfung, CSV-Export | Claude: angepasst an Beschlüsse |
| E-99 | Empfehlung übernommen: **`cc_trainer` in R1 anlegen** (für Ergebnis-Einsicht und Support gebraucht, R0-07); Tutor-Bewertungsfunktionen erst mit dem Gradebook (Pro). Damit ist der Widerspruch zwischen R0-07 und R0-11 aufgelöst | Claude |
| E-100 | Empfehlung übernommen: **Nein**; höchstens ein Hinweis auf der Seite „Erweiterungen“ (WordPress.org-Richtlinie) | Claude |
| E-101 | Empfehlung übernommen: **Free R1** | Claude |
| E-102 | Empfehlung übernommen: **Leeres Kursgerüst** in R1; Demo-Kurse mit Inhalt in R2-03 | Claude |
| E-103 | Empfehlung übernommen: **Vorwärtsrollen mit Besitzstand:** Alle sehen die neue Revision, Erreichtes bleibt. Harter Bestandsschutz nur über eine neue Kursausgabe (eigener Kurs); Fortschrittsanrechnung zwischen Ausgaben erst R2/Pro | Claude |
| E-104 | Empfehlung übernommen: **Nicht öffentliche Staging-Kopie** für Import und Editor, Übernahme in einer Transaktion je Kurs. Folge: Änderungen an veröffentlichten Kursen werden erst mit „Kurs veröffentlichen“ sichtbar | Claude |
| E-105 | Empfehlung übernommen: **Ja**, beim Veröffentlichen, nur für Lernende ohne Kursabschluss, mit Audit und Hinweis | Claude |
| E-106 | Empfehlung übernommen: **Unverändert** (Parität), plus ausdrückliche Aktion „Lernstand dieser Frage zurücksetzen“ mit Audit; nie automatisch | Claude |
| E-107 | Empfehlung übernommen: **Ja als Standard**; der Autor kann beim Veröffentlichen „Versuchszähler zurücksetzen“ wählen (Audit) | Claude |
| E-108 | Empfehlung übernommen: **Zweistufig:** erst „Einschreibung geschlossen“ (bestehende Lernende lernen bis zum Grant-Ende weiter), dann „archiviert“. Sofortarchivierung nur mit Bestätigung und Anzahl der Betroffenen. Ein Abbruch wegen Rückzug zählt **nicht** gegen `max_attempts` (Ausnahme zu E-71) | Claude |
| E-109 | Empfehlung übernommen: **Frage bei der Auswertung neutralisieren** (aus Punkten und Maximum, Grund im Ergebnis) | Claude |
| E-110 | Empfehlung übernommen: **Nicht in R1** (alte Template-Version wird weiter gerendert); Sammel-Neuausstellung als Pro-Kandidat | Claude |
| E-111 | Empfehlung übernommen: **Automatisch** beim Umstellen; Zertifikat nach Kurseinstellung | Claude |
| E-112 | Empfehlung übernommen: **Ja** (LB speichert Tokens im Klartext) | Claude |
| E-113 | Empfehlung übernommen: **Wird gewertet**; automatisches Zertifikat nur, wenn bei Start **und** Abgabe ein Grant aktiv war | Claude |
| E-114 | Empfehlung übernommen: **Nein**; nur die Support-Aktion „Zugang übertragen“ mit Audit | Claude |
| E-115 | Empfehlung übernommen: **Keine Grenze** | Claude |
| E-116 | Empfehlung übernommen: **90 Tage**, danach löschen | Claude |
| E-117 | Empfehlung übernommen: **Neue Grant-Revision** statt stillem Umhängen wie in LB | Claude |
| E-118 | Empfehlung übernommen: **Mindestens 2 Minor-Releases und 6 Monate**; ein alter Major-Namespace bleibt 12 Monate parallel. Ausnahme bei Sicherheitsproblemen, mit Changelog | Claude |
| E-119 | Event-Speicherung ohne Abonnent 30 Tage – gilt wegen E-38 nur mit Pro; Free speichert nur die interne Outbox | Claude: angepasst an Beschlüsse |
| E-120 | Freigabe personenbezogener Event-Klassen je Connector – Pro (E-38) | Claude: angepasst an Beschlüsse |
| E-121 | Empfehlung übernommen: **Englisch (en_US)**, Deutsch als erste Übersetzung. Voraussetzung für translate.wordpress.org; LB nutzt Deutsch | Claude |
| E-122 | Empfehlung übernommen: **Ja:** Zeitfaktor 100–400 % oder ohne Limit je Lernendem, nur durch Berechtigte, ohne Begründungstext, im Snapshot eingefroren, in Ergebnis und Nachweis nicht sichtbar. Datenschutzbewertung (Art. 9) in R0-17 | Claude |
| E-123 | Empfehlung übernommen: **`strict`** (Standard für Nachweise) und **`practice`** (von Lernenden abschaltbar und verlängerbar, nicht nachweisfähig) | Claude |
| E-124 | Empfehlung übernommen: **Einstellung „Profilsprache“**, standardmäßig an bei mehr als einer installierten Sprache; Fristen mit Zonenkennung, keine eigene Nutzerzeitzone in R1 | Claude |
| E-125 | Empfehlung übernommen: **Ja**, WCAG-2.2-AA-Tabelle in der Doku. Keine Vorlage für die Barrierefreiheitserklärung (vgl. E-04), nur ein neutraler Hinweis, welche Angaben der Betreiber braucht | Claude |
| E-126 | Empfehlung übernommen: **NVDA und VoiceOver (macOS, iOS)**; TalkBack best effort, JAWS nicht zugesichert | Claude |
| E-127 | Empfehlung übernommen: **Ja**, getaggtes PDF (an PDF/UA orientiert) als Pro-Abnahmekriterium | Claude |
| E-128 | Empfehlung übernommen: **Nein**; Warnungen werden bestätigt (Fingerabdruck + Audit), Blocker nicht | Claude |
| E-129 | Empfehlung übernommen: **Nein.** Übungsprüfungen sind veröffentlichte Regeln mit `purpose=practice`. R0-08 §4.1 wird entsprechend angepasst | Claude |
| E-130 | Empfehlung übernommen: **Blocker** nur bei Nachweis- und Pflichtprüfungen, sonst Warnung | Claude |
| E-131 | Empfehlung übernommen: **Alt-Text fehlt (ohne `decorative`) = Blocker** wie R0-15; fehlende Untertitel = Warnung, per Site-Einstellung zum Blocker machbar. Damit ist der Widerspruch zwischen R0-15 und R0-22 aufgelöst | Claude |
| E-132 | Empfehlung übernommen: **Einstufig** (Autor reicht ein, Kursmanager veröffentlicht); mehrstufige Freigaben in Pro | Claude |
| E-133 | Empfehlung übernommen: **Nein** | Claude |
| E-134 | Empfehlung übernommen: **Durchspielbar ohne Speicherung** | Claude |
| E-135 | Empfehlung übernommen: **Nur melden**, nie automatisch zurückziehen | Claude |
| E-136 | Empfehlung übernommen: **Mail** bei Freischaltung, Übertragung (nur an das Ziel), technisch verworfenem Versuch, Annullierung, Zertifikatskorrektur/-widerruf; **keine Mail** bei Widerruf, Sperre, Aussetzung, Reset, Reconcile; im Dialog abwählbar | Claude |
| E-137 | Empfehlung übernommen: **Zählt nicht** (`end_reason = support_void`, zweite Ausnahme zu E-71 neben E-108); plus Aktion „Zusatzversuch“ für belegte Störungen | Claude |
| E-138 | Empfehlung übernommen: **Ja**, über ein Reset-Journal (30 Tage), nur solange kein neuer Fortschritt entstand | Claude |
| E-139 | Empfehlung übernommen: **Append-only plus Hash-Kette** mit täglicher Prüfung in R1; externer Sink (syslog/Webhook) als Pro-Kandidat | Claude |
| E-140 | Empfehlung übernommen: **Free**: gefilterter CSV/JSON-Export für Admins mit Pflichtbegründung. Prüfer und Betroffenenanfragen brauchen ihn auch ohne Pro. R0-07 §4.9 wird angepasst | Claude |
| E-141 | Empfehlung übernommen: **Nein**; stattdessen Ansicht des effektiven Zugangs mit Begründung; Lesevorschau ohne fremde Daten als spätere Option | Claude |
| E-142 | Empfehlung übernommen: **Kein Konto**, nur das Diagnosepaket (Domain standardmäßig gehasht); sonst würde der Hersteller Auftragsverarbeiter | Claude |
| E-143 | Empfehlung übernommen: **Debug-Fenster höchstens 24 h** (Standard 2 h), Dateien 7 Tage; Fehlertabelle und Job-Fehler 30 Tage | Claude |
| E-144 | Empfehlung übernommen: **Eine Rolle `cc_support`** (lesen + Lernsperre); Grant-Korrekturen durch den Kursmanager oder per gezielter Cap-Zuweisung | Claude |
| E-145 | Empfehlung übernommen: **Nur als Rolle** („Support“, „Administrator“, „System“), keine Namen der Mitarbeitenden | Claude |
| E-146 | Empfehlung übernommen: **Kennzeichen `exam_only`** je Frage bzw. Pool in Free, standardmäßig aus; Hinweis im Editor | Claude |
| E-147 | Nach Abgabe zeigt Free richtig/falsch und (nach Einstellung) die richtige Antwort; Erklärungstexte nur mit Pro (E-20) | Claude: angepasst an Beschlüsse |
| E-148 | Empfehlung übernommen: **Nein**: unzuverlässig und Verhaltensüberwachung ohne echten Integritätsgewinn | Claude |
| E-149 | Empfehlung übernommen: **Letzter Stand gewinnt** plus sichtbarer Hinweis „in anderem Fenster geöffnet“ | Claude |
| E-150 | Empfehlung übernommen: **Eraser löscht standardmäßig.** Einstellung „Nachweise trotz Löschantrag pseudonymisiert aufbewahren“ (Default aus, Pflichtbegründung, im Eraser-Ergebnis sichtbar). Präzisiert E-51; juristische Bestätigung durch den Betreiber | Claude |
| E-151 | Empfehlung übernommen: **Tabelle plus Journal** außerhalb des Backups (`COURSE_CAPTAIN_PRIVACY_JOURNAL_DIR`); Frist = maximales Backup-Alter + 30 Tage (Default 120 Tage); zurückgehaltene Mails 30 Tage | Claude |
| E-152 | Empfehlung übernommen: **Tabelle R0-17 §3.4 als Defaults**; fail-closed zusätzlich für Einladungsversand, Datenschutzanträge und Import/Export | Claude |
| E-153 | Empfehlung übernommen: **Doku-Vorlage plus generierte Verarbeitungsübersicht im Systemstatus**; keine fertige DSFA, keine Rechtsbewertung | Claude |
| E-154 | Empfehlung übernommen: **Optionaler Job** „Lerndaten nach x Jahren ohne Anmeldung und ohne aktiven Grant löschen“, Default aus, mit Vorschau | Claude |
| E-155 | Empfehlung übernommen: **Eigener Kurs je Sprache**, verknüpft über eine Übersetzungsgruppe; Fortschritt, Grants und Zertifikate gelten je Kurs | Claude |
| E-156 | Empfehlung übernommen: **Nein, kein Übertrag in R1**; Sammelvergabe durch den Kursmanager möglich | Claude |
| E-157 | Empfehlung übernommen: **Erlaubt** mit `lang`-Kennzeichnung und Validator-Warnung | Claude |
| E-158 | Empfehlung übernommen: **Kurssprache**, im Snapshot eingefroren | Claude |
| E-159 | Empfehlung übernommen: **Ja, schon in Free** | Claude |
| E-160 | Empfehlung übernommen: **Nein in R1**, kein `tenant_id` | Claude |
| E-163 | Empfehlung übernommen: **6 Autoren, 5+4 Lernende** (davon 4 mit Hilfstechnik), **5 Gruppenverwalter, 5 Admins**; Nachtest mit mindestens 3 neuen Personen | Claude |
| E-164 | Empfehlung übernommen: **Eine Person, die nicht an der Entwicklung beteiligt ist**; extern für die Barrierefreiheitssitzungen | Claude |
| E-165 | Empfehlung übernommen: **10 Fragen manuell, 40 per Import**; alle 50 manuell nur im Praxis-Benchmark | Claude |
| E-166 | Empfehlung übernommen: **Erfolg ≥ 80 % je Aufgabe, SUS ≥ 70**, Referenzkurs veröffentlichen im Median ≤ 90 min, Setup ≤ 10 min, Prüfung fortsetzen ≤ 1 min ohne Antwortverlust; jede Person mit Hilfstechnik löst jede kritische Aufgabe ohne sehende Hilfe | Claude |
| E-167 | Empfehlung übernommen: **Mit Einwilligung**, Löschung 6 Monate nach R1-GATE | Claude |
| E-169 | Empfehlung übernommen: **de_DE** plus eine Admin-Sitzung in en_US | Claude |
| E-170 | Empfehlung übernommen: **Ja**, gezielt für geänderte Flows vor R2-GATE und R3-GATE | Claude |
| E-171 | Empfehlung übernommen: **Nur mit dokumentierter Akzeptanz** durch den Auftraggeber, nie bei WCAG-Bezug in Lernenden-Flows; S1 muss immer behoben sein | Claude |
| E-172 | Empfehlung übernommen: **Nie automatisch**; nur nach Admin-Freigabe mit Backup-Bestätigung oder per CLI-Flag | Claude |
| E-173 | Empfehlung übernommen: **Frist = Ende des Wartungsfensters + 120 s**, höchstens 30 min Verlängerung | Claude |
| E-174 | Empfehlung übernommen: **Aufschieben**, höchstens 24 h | Claude |
| E-175 | Empfehlung übernommen: **Schreibzugriffe bleiben gesperrt**, Lesen weiter möglich; kein Notbetrieb; Admin-Hinweis mit Runbook | Claude |
| E-176 | Empfehlung übernommen: **Fehler am einzelnen Objekt isolieren**; der Rest läuft weiter, Abhängige werden mitmarkiert | Claude |
| E-177 | Empfehlung übernommen: **Hintergrund** (Action Scheduler bzw. WP-Cron) mit Fortschrittsanzeige; Browser-Polling und WP-CLI als Alternativen, mitten im Lauf wechselbar | Claude |
| E-178 | Empfehlung übernommen: **Ablageordner auf dem Server oder WP-CLI**, mit höheren Grenzwerten | Claude |
| E-179 | Empfehlung übernommen: **Zurückstellen**, die übrigen Kurse aktivieren | Claude |
| E-180 | Empfehlung übernommen: **max(100 Fehler, 2 % der Objekte)** | Claude |
| E-181 | Empfehlung übernommen: **Ja**, nach Vorprüfungen (Lease abgelaufen, Paketkopie unverändert) | Claude |
| E-182 | R1-43 wird auf **interne Outbox** (Mails, Audit, spätere Pro-Anbindung) reduziert; öffentliche Events, Read-API und Connector-Registry sind Pro (E-38) | Claude: angepasst an Beschlüsse |
| E-183 | Empfehlung übernommen: **R1-44 aufnehmen** (Domäne und Ausstellung), R1-35 bleibt Verwaltung und UI | Claude |
| E-184 | Empfehlung übernommen: **100 % der R1-Pflichttests grün**, Ausnahmen nur per E-Nummer oder freigegebener GM-Abweichung (E-55); Abzeichnung durch den Auftraggeber | Claude |
| E-185 | Partnererkennung lesend in R1 (nur Anzeige); alle Aktionen und die Registry mit Pro (E-38) | Claude: angepasst an Beschlüsse |
| E-186 | Empfehlung übernommen: **Eingangsbedingung von R3-01**, nicht von Gate A | Claude |
| E-187 | Empfehlung übernommen: **In R0-27 spezifizieren** | Claude |
| E-189 | Empfehlung übernommen: **GitHub Artifact Attestation + Sigstore keyless**, keine eigene Schlüsselverwaltung | Claude |
| E-190 | Empfehlung übernommen: **License Captain signiert beim Upload**, der Pro-Client prüft vor der Installation (abhängig vom License-Captain-Vertrag, E-42) | Claude |
| E-191 | Empfehlung übernommen: **Playwright je PR/nightly**; echtes iOS/Android/Safari **manuell vor jedem Minor-Release** | Claude |
| E-195 | PHP-Untergrenze 8.3 (ersetzt E-57); vor R1-GATE auf php.net verifizieren | Claude: angepasst an Beschlüsse |
| E-197 | Empfehlung übernommen: **Nur `cc_course` bekommt eine öffentliche URL**, Standard-Slug `kurs` (in den Einstellungen änderbar); Lernbereich `/lernen/` | Claude |
| E-198 | Empfehlung übernommen: **Nicht unterstützt**, mit Warnung im Systemstatus (Gefahr veralteter Zugriffsentscheidungen) | Claude |
| E-199 | **Entfällt** durch Beschluss E-69 (Fragetypen schon in R1, keine R2-08) | Claude: angepasst an Beschlüsse |
| E-200 | Empfehlung übernommen: **R4-Pool**; R1 importiert nur cc-package | Claude |
| E-201 | Empfehlung übernommen: **24 h**, danach `failed` mit Grund `pending_timeout`, Support-Hinweis und Event | Claude |
| E-202 | Empfehlung übernommen: **Eigenes Course-Captain-Hauptmenü**, Suite-Status als Unterseite „Integrationen“; gemeinsames Suite-Menü frühestens mit R3-16 | Claude |
| E-203 | Empfehlung übernommen: **Kein eigener Vertrag**: Mitgliedschaft ist eine Grant-Quelle über den GrantSourceAdapter, Adapter erst in R3 | Claude |
| E-205 | Empfehlung übernommen: **Slug vor R1-Start prüfen und früh einreichen**; Ersatz `course-captain-lms` | Claude |
| E-207 | Präfix `ccap_` für CPTs, Caps, Rollen, Cron, Meta und Tabellen (WordPress.org-Review, mindestens 4 Zeichen); vor R1-01 gegen aktuelle Richtlinie prüfen | Claude: angepasst an Beschlüsse |
| E-208 | Empfehlung übernommen: **Sprachpaket über translate.wordpress.org**, bis zur Freigabe zusätzlich im ZIP | Claude |
| E-209 | Empfehlung übernommen: **1.0.0** | Claude |
| E-210 | Empfehlung übernommen: **Keine** | Claude |
| E-213 | Pro-Add-on unter GPL-2.0-or-later (als WordPress-Erweiterung faktisch erforderlich); Lizenzschlüssel regelt Updates und Support | Claude: angepasst an Beschlüsse |
| E-214 | Empfehlung übernommen: **Erst ab R2-03** | Claude |
| E-215 | Empfehlung übernommen: **Kein echter Widerspruch:** Inbox und zugestellte Outbox-Einträge 90 Tage; Events ohne Abonnent 30 Tage; Benachrichtigungsprotokoll 90 Tage | Claude |
| E-216 | Empfehlung übernommen: **Pflicht:** Claim/Einladung, Sicherheits- und Kontomails, Datenschutzanträge; alle übrigen abbestellbar (Tabelle R0-27 §3.2) | Claude |
| E-217 | Empfehlung übernommen: **Vorhanden, standardmäßig aus**, ohne Kauf- oder Verlängerungslink | Claude |
| E-218 | Empfehlung übernommen: **Retry 5×** (5 min, 30 min, 2 h, 12 h); max. 10 Mails je Empfänger und 24 h; 3 Neuversendungen je Einladung; 5 Testmails je Admin und Stunde | Claude |
| E-219 | Empfehlung übernommen: **Optionale Felder Name/Adresse**, leer = WordPress-Standard | Claude |
| E-220 | Empfehlung übernommen: **Frühere Slugs dauerhaft merken und per 301 weiterleiten**, solange keine andere Seite den alten Slug belegt | Claude |
| E-221 | Empfehlung übernommen: **Nein, nur per Filter**; die wirksamen Werte werden im Tab „Erweitert“ angezeigt | Claude |
| E-222 | Empfehlung übernommen: **Aus**, im Setup-Assistenten aktivierbar | Claude |
| E-223 | Empfehlung übernommen: **An** (LB-Parität), Download-Link an die bestätigte Adresse | Claude |
| E-224 | Empfehlung übernommen: **Erzwingen (`enforce`)**, Umschalten auf `report_only` mit Bestätigung | Claude |
| E-225 | Empfehlung übernommen: **Ab dem nächsten Versuchsstart**; laufende Versuche bleiben unverändert | Claude |
| E-226 | Empfehlung übernommen: **Ja**, nur in Entwürfen, mit Rückgängig | Claude |
| E-227 | Empfehlung übernommen: **Ja**, Änderung wird im Veröffentlichungs-Diff angezeigt | Claude |
| E-228 | Empfehlung übernommen: **Explizit übernehmen**, damit die Prüfung gleich bleibt | Claude |
| E-229 | Empfehlung übernommen: **Nicht in R1**: Prüfungseinstellungen nur global und je Prüfungsregel | Claude |
| E-230 | Empfehlung übernommen: **Ja** | Claude |
| E-231 | Empfehlung übernommen: **Nur ein Gruppenfilter im Basisbericht** in Free; eigene Gruppenberichte in Pro | Claude |
| E-233 | Empfehlung übernommen: **Nur Einladungen erzeugen**, keine Konten | Claude |
| E-234 | Empfehlung übernommen: **Nur innerhalb derselben Stammgruppe** | Claude |
| E-235 | Empfehlung übernommen: **Layout-Revision**; der alte Link bleibt gültig und zeigt die neue Fassung | Claude |
| E-236 | Empfehlung übernommen: **Nein**, weder Initialen noch Ergebnis (präzisiert E-97) | Claude |
| E-237 | Empfehlung übernommen: **Besitzer und Admins** | Claude |
| E-238 | Empfehlung übernommen: **Kein externer Dienst.** Findet der Technik-Spike keine Bibliothek für getaggte PDFs, liefert Pro kein PDF (HTML/Druck bleibt) | Claude |
| E-239 | Empfehlung übernommen: **Neue Task R1-45 „Härtungsmodul“ in Free** | Claude |
| E-240 | Härtung: zunächst aus, bis der Admin im Assistenten bestätigt (E-260); danach je Funktion `auto` (zieht sich bei erkanntem Security-Plugin zurück) | Claude: angepasst an Beschlüsse |
| E-241 | Empfehlung übernommen: **Registrierungslimit und Geräte-Cookie ja**; Schutz gegen User-Enumeration nur als Opt-in | Claude |
| E-242 | Empfehlung übernommen: **Konstante `COURSE_CAPTAIN_HARDENING` in wp-config.php** schaltet ab; bekannte Geräte (Cookie) dürfen weiter | Claude |
| E-243 | Empfehlung übernommen: **Beendete Grants 10 Jahre, entfernte Plätze 365 Tage, geschlossene Gruppen 3 Jahre, aufgehobene Lernsperren 30 Tage, Exportdateien 24 h** | Claude |
| E-244 | Empfehlung übernommen: **Späterer von: letzter aktiver Grant endet oder letzte Aktivität im Kurs** | Claude |
| E-245 | Empfehlung übernommen: **Nur mit Pflichtbegründung und Audit** | Claude |
| E-246 | Consent-Kategorie `marketing` – wirkt nur, wenn der Betreiber nach E-45a auf „Klick zum Laden“ umstellt | Claude: angepasst an Beschlüsse |
| E-247 | Empfehlung übernommen: **Nein**; Schnupperzugang (E-15) erfordert Login | Claude |
| E-248 | Empfehlung übernommen: **Aus**, einschaltbar | Claude |
| E-249 | Empfehlung übernommen: **Einführen**, Default „gelistet“ | Claude |
| E-250 | Empfehlung übernommen: **404** | Claude |
| E-251 | Empfehlung übernommen: **Nein** | Claude |
| E-252 | Empfehlung übernommen: **Standardmäßig aus**, je Kurs einschaltbar | Claude |
| E-253 | Empfehlung übernommen: **Course-Captain-Typen über deren Filter ausschließen** plus Systemstatus-Warnung; Relevanssi getestet, andere best effort | Claude |
| E-254 | Unterseite „Integrationen“ schon in R1, nur lesend (Partnererkennung); Aktionen mit Pro/R3 | Claude: angepasst an Beschlüsse |
| E-255 | Empfehlung übernommen: **Auch `cc_support` und Kursmanager** (lesend) | Claude |
| E-256 | Empfehlung übernommen: **Erkannte Partner anzeigen**, mit Hinweis „kein Vertrag verfügbar“; nicht installierte nicht bewerben (E-100) | Claude |
| E-257 | Empfehlung übernommen: **Ja**, gebündelt höchstens einmal je 24 h | Claude |
| E-258 | Empfehlung übernommen: **Offene Zustellungen höchstens 30 Tage**, danach Dead-Letter mit Grund `retention` | Claude |
| E-259 | Empfehlung übernommen: **Erst in R3**, nur mit sichtbarem Hinweis im Admin und Abschaltmöglichkeit | Claude |
| E-260 | Empfehlung übernommen: **Alles aus, bis der Admin im Assistenten oder Tab speichert**; der Assistent schlägt „an“ vor (außer bei erkanntem Security-Plugin), danach gilt `auto` (E-240) | Claude |
| E-261 | Empfehlung übernommen: **Login-Limit, Reset-Limit, bekanntes Gerät, XML-RPC, 4 Security-Header**; übrige LB-Funktionen (Enumeration, Anwendungspasswörter) in den R4-Pool (ergänzt E-241) | Claude |
| E-262 | Empfehlung übernommen: **Eigener 11. Tab „Website-Härtung“** | Claude |
| E-263 | Empfehlung übernommen: **Login auf bekannten Geräten bleibt möglich** + Notausschalter per Konstante und WP-CLI (ergänzt E-242) | Claude |
| E-264 | Empfehlung übernommen: **Bereichsnavigation innerhalb bestehender Menüpunkte**; Protokoll unter Systemstatus | Claude |
| E-265 | Empfehlung übernommen: **Ausblenden**, solange aus und keine Gruppe existiert | Claude |
| E-266 | Empfehlung übernommen: **Erlaubt** mit Status „abgeschlossen mit Hinweisen“; Blocker bleiben sichtbar, geschützte Medien werden weiter nicht ausgeliefert | Claude |
| E-267 | Empfehlung übernommen: **Entfällt in R1**: nur „manuell“ und „Selbstanmeldung“; Gäste sehen nur den Schnupperbereich (E-15) | Claude |
| E-268 | Empfehlung übernommen: **Ja, eingefroren** wie bei E-94; neue Erklärungen lassen sich nicht mehr anlegen | Claude |
| E-269 | Empfehlung übernommen: **Ausblenden**, vorhandene Texte bleiben gespeichert | Claude |
| E-270 | Empfehlung übernommen: **Wie `expired`** behandeln (eingefroren) | Claude |
| E-271 | Empfehlung übernommen: **Standardmäßig auf „privat“ setzen**, sonst kann gekauft werden, ohne dass ein Zugang entsteht | Claude |
| E-272 | Empfehlung übernommen: **Signierte Antwort + SHA-256 erfüllt E-190**, ergänzt um eine Build-Attestierung | Claude |
| E-274 | Empfehlung übernommen: **Aktuelle und vorige Free-Minor** | Claude |
| E-275 | Empfehlung übernommen: **Ja** (auf `refunded`/`cancelled`), damit auch Affiliate die Provision storniert | Claude |
| E-276 | Empfehlung übernommen: **Gilt nicht**; Grant entsteht erst bei Zahlung, so lange die Bestellung offen ist | Claude |
| E-277 | Empfehlung übernommen: **Reservierung freigeben, Grant `failed`**, Lernender bekommt Hinweis zum erneuten Einlösen | Claude |
| E-278 | Empfehlung übernommen: **Nein**, Kursgutscheine sind Zugangsgutscheine | Claude |
| E-279 | Empfehlung übernommen: **Nein**, nur über die Course-Einlösung | Claude |
| E-280 | Empfehlung übernommen: **Pflegt der Shop in Woo**; Produkte entstehen als Entwurf | Claude |
| E-281 | Empfehlung übernommen: **Nein**, der bessere Rabatt gilt | Claude |
| E-282 | Empfehlung übernommen: **Einzeln**; mehrere Plätze nur über Gruppenprodukte | Claude |
| E-283 | Empfehlung übernommen: **Ja**, mit Begründung und Audit | Claude |
| E-284 | Empfehlung übernommen: **Ja**, Zeitpunkt des ersten Lernzugriffs wird vermerkt | Claude |
| E-39b | *(Geändert durch E-570: Die Aktionen liegen in Workflow Captain Pro.)* Schreibende Workflow-Aktionen über Grant-Quelle `workflow` im **Course-Pro-Connector**; Änderungsauftrag an das Workflow-Captain-Konzept (`wp-workflowmaster`), dort ist das LMS-Muster bisher ausgeschlossen | ja (Präzisierung) |
| E-69 | **Fragetypen Zuordnung, Sortieren, Lückentext schon in R1 Free.** Folge: R0-08 §3, R0-22 Validierung, R1-06 erweitern; E-199 (R2-08) entfällt | **ja** |
| E-168 | **Text-/Dateiaufgaben mit Bewertung in R1** (R2-02 wird nach R1 vorgezogen). Folge: Upload-Sicherheit (R0-10), Bewertungs-Workflow draft/submitted/returned/graded, Nutzertest-Referenzkurs mit Aufgabe schon in R1 (R0-26), Golden Master ohne LB-Quelle | **ja** |
| E-232 | Fortschrittseinsicht für Gruppenbesitzer nur in Pro als Opt-in, nur Fortschritt/Abschluss, Lernende werden informiert | nein |
| E-188 | Repository privat mit freien Sicherheitswerkzeugen; öffentlich zur ersten WordPress.org-Veröffentlichung | nein |
| E-193 | Deploy-Freigabe durch den Auftraggeber; Vertretung wird später benannt (vor R1-GATE) | nein |
| E-204 | Auftraggeber übernimmt die Reviewer-Rollen vorerst selbst; weitere Personen/Vertretung werden vor R1-Start benannt. Hinweis: Vier-Augen-Prinzip (Autor ≠ Reviewer) bleibt Pflicht | teilweise |
| E-161 | Rekrutierung gemischt: eigene Kontakte für Autoren/Admins, Dienstleister/Verbände für Personen mit Hilfstechnik | nein |
| E-162 | Budget für Nutzertests kommt; Betrag nennt der Auftraggeber vor R1-29 | nein |
| E-192 | Cloud-VM für Performance-Messungen wird gestellt | nein |
| E-196 | **Keine Lizenzen kommerzieller Plugins**; Kompatibilität mit WP Rocket, Elementor Pro u. a. nur „best effort“ (R0-20 Stufen anpassen) | **ja** |
| E-194 | Lesender Deploy-Key für hastla007/learnboating in der CI; nightly Koexistenztest gegen Commit 9f37c77, nur installiert, nie verändert/weitergegeben | nein |
| E-206 | WordPress.org-Konto mit 2FA legt der Auftraggeber an | nein |
| E-211 | Sicherheitsmeldungen über eine Adresse des Auftraggebers; Erstreaktion ≤ 72 h | nein |
| E-212 | Auftraggeber betreut das wp.org-Forum; Pro-Support über eigenen Kanal | nein |
| E-273 | **Pro-Add-on wird in `captain-pro/addons/course-captain-pro` gebaut** (Konzept-Plan). Voraussetzung: Zugriff auf das private Repo captain-pro für Prüfung von Kernel, FeatureRegistry, TARIFE, ARCHITECTURE | **ja** |
| E-195 | PHP 8.3 als Untergrenze bestätigt | nein |

### Folgeklärungen nach Einarbeitung (Claude im Auftrag, 16.11.2026)

| ID | Frage | Beschluss |
|---|---|---|
| E-285 | Präfix für Fehlercodes, AJAX/admin-post-Aktionen, Nonces, Shortcodes, Cache-Gruppe | **Einheitlich `ccap_`** (auch Fehlercodes, z. B. `ccap_setting_invalid`); Optionen/Transients `course_captain_*`; öffentliche Hooks/Funktionen `course_captain_*`. Präzisiert E-207/E-06 |
| E-286 | Zugang je Modul (E-27): Semantik | `module_id NOT NULL DEFAULT 0` (0 = ganzer Kurs). Scopes `view/download/exam` bleiben innerhalb eines Moduls. Eine Kursprüfung ist startbar, wenn Zugang zu allen Modulen besteht, aus denen ihr Blueprint zieht. Kursfortschritt: Nenner = Pflicht-Activities der zugänglichen Module, Anzeige „x von y freigeschalteten Modulen“ |
| E-287 | Abhängige Zusatz-Grants (E-26) | Abhängigkeit vom **effektiven Zugang zum Basiskurs**, nicht von einem bestimmten Grant; der Zusatz-Grant ändert seinen Status nicht, der effektive Zugang wird berechnet |
| E-288 | Wer bewertet Aufgaben in R1 (E-168 vs. E-99)? | **Trainer, Autor und Kursmanager des Kurses bewerten Aufgaben in R1 Free** (Note/bestanden + Feedback, Rückgabe). Gradebook, Bewertungsraster und Tutor-Workflows bleiben Pro. E-99 gilt für die Tutor-Bewertungsfunktionen darüber hinaus |
| E-289 | Grenzwerte für Datei-Abgaben | Erlaubt: pdf, docx, odt, txt, jpg, png; max. 20 MB je Datei, 5 Dateien je Abgabe (änderbar); kein eingebauter Virenscan, aber Hook für Scanner-Plugins; Aufbewahrung wie Rohantworten (E-51, 2 Jahre nach Kursende) |
| E-290 | Benachrichtigungen bei Aufgaben | „Abgabe eingereicht“ an zuständige Trainer, „zurückgegeben“ und „bewertet“ an Lernende; alle informativ (abbestellbar); Events `assignment.*` nur in der internen Outbox |
| E-291 | Schreibende öffentliche PHP-API (`grant_access_v1` u. a.) ohne Pro? | **Nur mit Pro** (E-38); Free vergibt Zugänge über Admin-UI, Gruppen, Selbstanmeldung und CLI |
| E-292 | Nachbewertung (R-47, E-74) | Datenvertrag (`evaluation_no`) in R1, Route und Oberfläche Pro |
| E-293 | Offene (unbezahlte) Woo-Bestellung | **Kein Grant**, auch nicht `pending`, bis zur Zahlung (präzisiert E-276); E-201 gilt nur für Quellen mit bestätigter Zahlung, aber ausstehender Course-Verarbeitung |
| E-294 | Gutschein nach 24 h freigegeben (E-277) | `failed` ist endgültig für diesen Idempotenzschlüssel; ein neuer Einlöseversuch erzeugt einen neuen Schlüssel |
| E-295 | Verlorener Dispute (E-275): `refunded` oder `cancelled`? | `refunded`, wenn Geld zurückgebucht wurde; `cancelled` nur, wenn die Bestellung vor Zahlung storniert wurde |
| E-296 | Speicherort des Reset-Journals (E-138) | Eigene Tabelle `ccap_reset_journal`, 30 Tage |
| E-297 | Verschachtelte Bundles und Bundles in Gruppen | **Eine Ebene** in R1 (Bundle enthält Kurse, keine Bundles); Gruppenplätze auf Bundles erlaubt |
| E-298 | Kursbeziehung „empfiehlt“ (INV-B-068/B-134) | **R4-Pool** (keine Zugangswirkung, reine Darstellung) |
| E-299 | ADR-Nummern aus R0-19 kollidieren mit Kap. 28.2 | R0-19-ADRs werden **ADR-009** (Fehlerformat) und **ADR-010** (Event-Envelope) |
| E-300 | Lease-Name der Migration | `schema-migration` |
| E-301 | Task für den Membership-Adapter (E-203) | **Neue Task R3-20** „Membership-Adapter“ |
| E-302 | WordPress.org-Einreichung (E-205 „früh“ vs. Richtlinie: nur vollständige Plugins) | Slug früh **prüfen**, Einreichung erst, wenn die R1-Release-Checkliste RC-001…078 grün ist |
| E-303 | Sicherheitsfristen (E-211) | Erstreaktion ≤ 72 h; Fix kritisch ≤ 7 Tage, hoch ≤ 30 Tage; zweiter Committer optional |
| E-304 | Shared-Hosting-Aussage (E-59) | Nur „bis 50 gleichzeitige Prüfungen“; keine Zahl für aktive Lernende |
| E-305 | Voucher-Kanal bei zwei Zieltypen (E-31) | Neutrales Ziel über Kanal `course-captain` (Einlöse-API), Woo-Produkt-Ziel über den Woo-Checkout von Voucher Captain |
| E-306 | Pro-Events/Connectoren und geplante Pro-Jobs nach Lizenzende | **Eingefroren** (E-93/E-94): bestehende Abonnements und geplante Jobs laufen weiter, keine neuen |
| E-307 | Doppelte Security-Header (Härtung vs. Security-Plugin) | Course Captain setzt keinen Header, den ein anderes Plugin oder der Server bereits setzt |
| E-308 | User-Enumeration-Schutz (E-241 Opt-in vs. E-261 R4) | **E-261 gilt** (R4-Pool); E-241 insoweit überholt |
| E-309 | Inhalt `Permissions-Policy` | `camera=(), microphone=(), geolocation=(), payment=()` nur auf Course-Captain-Antworten |
| E-310 | Paketserien beim Großimport (E-178) | Nicht Pflicht in R1; R4-Pool |
| E-311 | Integrationsstatus `failed` (D34-4) und Replay zugestellter Events (D34-7) | `failed` nach 3 Dead-Lettern innerhalb 1 h (nicht beim ersten); Replay zugestellter Events nur mit ausdrücklichem Flag, Begründung und Audit |
| E-312 | Widerspruch E-45a zu Konzept Kap. 43.3/R0-10 (externe Medien) | **Beschluss E-45a gilt** (jüngere Entscheidung, Kap. 46.1); Kap. 43.3 wird redaktionell angepasst |

### Neue Fragen aus dem Gate-Protokoll (Claude im Auftrag, 16.11.2026)

| ID | Frage | Beschluss |
|---|---|---|
| E-313 (NF-01) | LB-Vorabfreigabe unbezahlter Bestellungen (`approveOrder`) | **Behalten im Woo-Adapter (Pro):** ausdrückliche Admin-Aktion „vorab freischalten“ erzeugt einen Grant mit Quelle `woo_order` und Grund `preapproved`; wird die Bestellung storniert, wird er widerrufen. Ohne diese Aktion gilt E-293 |
| E-314 (NF-02) | Gutscheinziel Woo-Produkt: E-305 (Woo-Checkout) vs. E-279 (nur Course-Einlösung) | **E-279 gilt:** auch für Zieltyp Woo-Produkt wird über die Course-Einlösung eingelöst, ohne Woo-Bestellung, Quelle `voucher` (wie R0-40 §2.3); E-305 wird entsprechend korrigiert |
| E-315 (NF-04) | Grant auf ein Modul, das eine Kursrevision entfernt | Grant bleibt bestehen und wird im Admin als „Modul entfernt“ gemeldet; Umhängen nur per Support-Aktion als neue Grant-Revision (E-117) |
| E-316 (NF-05) | Aufgabe per Revision entfernt, offener Entwurf vorhanden | Entwurf bleibt schreibgeschützt lesbar und exportierbar, keine Abgabe mehr möglich |
| E-317 (NF-06) | Aufgaben: Standard-Abschluss und Nichtumfang R1 | Abschluss = `graded` (bzw. bestanden, falls Bewertung bestanden/nicht bestanden); nicht in R1: Zurückziehen nach Abgabe, Retakes, Fristen/Spätabgabe |
| E-318 (NF-07) | Supportaktionen für Abgaben | **Ja:** „Abgabe zurückgeben“ und „Bewertung korrigieren“ als K-18/K-19 mit Begründung und Audit |
| E-319 (NF-08) | Edition von `per_option`-Teilpunkten nach didaktischem Review | **Free** |
| E-320 (NF-10) | Deutsche Ersatztexte der Woo-Widerrufsfunktion (INV-B-134) | **Ja, Teil von E-33** |
| E-321 (NF-12) | Auto-Woo-Produkte für Zusatzmodule setzen die Abhängigkeit zum Basiskurs selbst? | **Ja**, aus der Kursbeziehung übernommen |
| E-322 (NF-13) | E-271 „standardmäßig privat“ bei Pro-Deaktivierung: abwählbar? Deinstallation? | Abwählbar im Wirkungsbericht; bei Deinstallation bleiben Produkte privat bestehen (keine Löschung) |
| E-323 (NF-15) | Schalter „Mehrsprachiger Kurs“ schaltet die Validator-Warnung (E-157) ab | **Ja** |
| E-324 (NF-16) | Bedienhilfe „alle Sprachversionen als Bundle vergeben“ | **Ja, in R1-13** (nutzt Bundle E-25a und Übersetzungsgruppe E-155) |
| E-325 (NF-18) | Zusätzliche Einstellung für Gutschein-Storno über E-35 hinaus | **Nein** |

## 1. Rechte und Lizenz (blockiert jede Code-Übernahme)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-01** | Gibst du als Urheber den learnboating-Code (Plugin, Connectors, Tools, Schemas, Tests) **schriftlich zur Übernahme unter GPL-2.0-or-later** in Course Captain frei? Inhalte, Medien, Gerätesimulation und KI-Fotos sind ausgenommen. | **Ja**, mit einer Freigabezeile in `docs/r0/R0-01-baseline.md`; sonst Neuimplementierung ohne Codeübernahme (Clean Room) | R0-01 §3, E/D-E-01 | R1 komplett (reuse/abstract) |
| E-02 | Werden Golden-Master-Tests nur mit synthetischen, neutralen Testpaketen gebaut, also ohne echte LB-Inhalte? | **Ja** | E/D-E-08 | R0-05 |
| E-03 | Bekommt Course Captain einen Importweg für alte LB-Content-Pakete? | **Höchstens als separates Migrationswerkzeug**, nie im Core | E/D-E-05 | R0-10, R1-15 |
| E-04 | Liefert Course Captain Rechtstext-Vorlagen mit (AGB, Widerruf)? | **Nein**, nur Datenschutz-Textbausteine über die WordPress-Datenschutzseite | E/D-E-06 | R0-17 |

## 2. Architektur und Plattform

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-05 | Gibt es in R1 eine eigene Mobile-/App-API mit Token-Auth? | **Nein.** Nur `course-captain/v1` mit Cookie und Nonce; Token-Auth erst, wenn ein App-Client beauftragt ist. Rate-Limit-Speicher und Idempotenz-Muster werden trotzdem übernommen | D/E1, C/E-C-04 | R0-19, R1-28 |
| E-06 | Gilt ab R1 ein einheitlicher, stabiler Fehlercode-Katalog für die Web-API (Format der LB-App-API)? | **Ja** | D/E2 | R0-19 |
| E-07 | Multisite-Unterstützung? | **Offiziell nur Single-Site.** Die Aktivierung je Website wird trotzdem technisch korrekt umgesetzt. Pro-Lizenz zählt je Site | C/E-C-01, Suite D4 | R0-06, R0-25, R0-37 |
| E-08 | Datenbank-Mindestanforderung | **InnoDB und JSON-Funktionen sind Pflicht** (MySQL 8 / MariaDB 10.6+, Details in R0-20) | C/E-C-08 | R0-06, R0-20 |
| E-09 | Wie bekommen Betreiber Updates? | **Free über WordPress.org, Pro über den License-Captain-Client**; keine GitHub-Abfrage | C/E-C-03 | R0-35, R0-39 |
| E-10 | Härtung der ganzen Website (Login-Limit, XML-RPC, Header) im LMS? | **Nicht im Free-Kern**; höchstens als optionales Modul ab R2, standardmäßig aus | C/E-C-02 | R0-17 |
| E-11 | Test- und CI-Werkzeuge | **PHPUnit mit WP-Testsuite und `@playwright/test`**; Schutz- und Isolationsmuster aus LB übernehmen | E/D-E-02 | R0-18 |
| E-12 | Plattform-Matrix (WP/PHP/Browser) | **LB-Matrix als Startwert** für R0-20 | E/D-E-03 | R0-20 |
| E-13 | Staging und Deploy | **Staging und CI-Deploy zu WordPress.org (SVN)** nur bei grüner CI, Tag auf `main` und manueller Freigabe | E/D-E-07 | R0-18, R0-35 |

## 3. Edition und Phase (Free / Pro / R2 / R3)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-14** | **Drip-Freischaltung:** Free oder Pro? (Kap. 5 sagt Pro, Kap. 38 verlangt LB-Parität in R1) | **Einfacher Drip** („Modul X Tage nach Zugangsbeginn“) **in Free**, Kampagnen und Gruppen-Drip in Pro | D/E3 | R0-04, R0-11 |
| E-15 | Kostenloser Teilumfang eines Kurses (Schnupperbereich) | **R1 Free** | D/E4 | R0-11 |
| **E-16** | **Kurs-FAQ und Lerntipps:** R1 Free oder erst R2? (Inventur A empfiehlt R1, Inventur D empfiehlt R2) | **Mechanik in R1 Free**, neutrale Starttexte erst mit R2-03. Das erfüllt die Parität ohne Content-Aufwand. Die öffentliche Website-FAQ (INV-D-056) bleibt Sache von Theme bzw. Drittplugin | A/E-A-05, D/E6 | R0-04 |
| E-17 | Gruppen: Verwaltung durch den Gruppenbesitzer | **In Free**, inklusive Gruppen ohne Kauf (manuell). Delegierte Verwaltung und Reporting in Pro | D/E5, B-Befund 2 | R0-29 |
| E-18 | Rechtestatus mit Auslieferungssperre: Gilt er auch für eigene Inhalte? | **In R1 Free**, aber die Sperre greift **nur für importierte bzw. fremde Inhalte**, nicht für selbst erstellte | D/E7, C/E-C-07 | R0-10, R0-22 |
| E-19 | Admin-Protokollansicht (Audit) | **R1 Free** | D/E8 | R0-13 |
| E-20 | Erklärungen zu Antworten | **Kein eigenes Verkaufsfeature**, sondern Kurseinstellung „Feedback sichtbar: immer / nach Abgabe / nie“ | A/E-A-01 | R0-08, R0-27 |
| E-21 | Karteikarten: ein Modell oder zwei? | **Ein Karteikartentyp mit zwei Modi** (Selbsteinschätzung; „3× gewusst in Folge“), R1 Free | A/E-A-02 | R0-08 |
| E-22 | Neutraler Fragetyp „Zahl mit Toleranz“ bzw. Fallstudie als Ersatz für den Navigationstrainer | **Nicht in R1**; höchstens Kandidat für R2/Pro, ohne Code aus NavigationCheck | A/E-A-03 | R0-08 |
| E-23 | Prüfungsmodus „offiziell/verifiziert“ | **Streichen.** Stattdessen Prüfungsregel „freigegeben/Entwurf“ über den Publish-Validator, plus Kennzeichnung für verkürzte Prüfungen | A/E-A-04, D/E10 | R0-08, R0-22 |
| E-24 | Erinnerung vor Zugangsablauf | **Pro**; Standard „nur an zahlende Käufer“. R1-21 umfasst in Free nur Status und Ablaufanzeige, keine Erinnerungsmails | B/D-9 | R0-11 |
| E-25 | Kursbeziehungen und Mitgliederrabatt | Beziehung „enthält“ (Bundle) in **R2**. Ausnahme: Teilkurs-Relation, falls sie für die Parität nötig ist (INV-A-107/144, D-153), dann in R1; **Rabatt nicht übernehmen**, höchstens im Woo-Adapter (R3) | B/D-8, D/E9 | R0-04 |
| E-26 | Abhängige Zusatz-Grants (Zusatzmodul läuft so lange wie der Basiskurs) | **Nur bei ausdrücklichem Upsell-Bedarf**, nicht in R1 | B/D-7 | R0-09 |
| E-27 | Granularität des Zugangs | **Je Kurs**, mit wenigen neutralen Scopes (Ansicht, Download, Prüfung) | B/D-10 | R0-06, R0-09 |
| E-28 | Einladungslinks für Gruppenplätze: übertragbar? Wer verliert bei Platzreduktion seinen Platz? | **LB-Regeln übernehmen**, plus Option „nur die eingeladene Adresse“ | B/D-11 | R0-09 |

## 4. Zugang, Kauf, Erstattung

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-29** | Darf ein durch Erstattung widerrufener Zugang **wieder aufleben**? (LB macht das, Konzept 35.2/35.3 verbietet es) | **Nein**; stattdessen neue Grant-Revision mit Audit | B/D-1 | R0-09, R3-03 |
| **E-30** | Gastkauf: **Kontopflicht** (wie LB) oder **Claim-Token** (Konzept CORE-SPEC-002)? | **R3.1 mit Kontopflicht starten**, Claim-Token als spätere Erweiterung. Das ist eine **Abweichung von CORE-SPEC-002** und muss ausdrücklich beschlossen werden | B/D-2 | R0-09, R3-02 |
| E-31 | Gutscheinziel: Woo-Produkt oder neutrales Zugangsangebot? | **Neutrales Zugangsangebot** im Course-Kern | B/D-3 | R0-40, R3-04 |
| E-32 | Geld-zurück-Garantie nach Lernfortschritt | **Nicht in R3.1/R3.2 übernehmen**. Der Kern sendet nur ein neutrales Nutzungsereignis, das ein Adapter verwenden kann | B/D-4, D/E9, A/E-A-06 | R0-19, R0-40 |
| E-33 | Deutsche Shop-Rechtspflichten (Widerrufsbutton, Bestellknopf, Preisangaben, OSS) und PayPal-/Klarna-Webhooks in Course Captain? | **Nein**, das gehört zu WooCommerce bzw. Rechtstext-Plugins. Ausnahme: optionales Gate „Grant erst nach Zustimmung zum sofortigen Beginn“ | B/D-5 | R0-04, R3-02 |
| E-34 | Woo-Produkte automatisch aus Kursen anlegen? | **Nein**, nur vorhandene Produkte zuordnen | B/D-6 | R3-02 |
| E-35 | Gutschein nach Einlösung storniert | **Nur den Voucher-Grant entziehen**; Lernhistorie bleibt | Suite D1 | R0-09, R3-04 |
| E-36 | Gruppengutscheine | **Ein Code pro Platz** | Suite D2 | R3-04 |
| E-37 | Meldet Course Verkäufe an Affiliate Captain? | **Nein (v1).** Affiliate bucht Woo-Bestellungen selbst; das verhindert doppelte Provision | Suite D3 | R0-40 |

## 5. Suite-Integration

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-38 | Course-Ereignisse, Read-API und Connector-Registry | **In Free**; Pro nur für fertige Adapter und Webhooks | Suite E1 | R0-19, R0-11 |
| E-39 | Schreibende Workflow-Aktionen (`course.enroll`/`revoke`) | **v1 ohne.** Später nur auf eigene Grants mit Quelle `workflow`. Das Workflow-Konzept schließt direktes Anlegen und Widerrufen von Lernzugängen aus; Konzept Kap. 8/30.2 wird angepasst | Suite E2 | R0-19, R3-17 |
| E-40 | Wo liegen die Connectoren zu Form, Workflow und Review? | **In Course Pro oder als separate Plugins**, erst wenn die Partner-Registries tatsächlich existieren (heute nur Konzept, kein Code) | Suite E3 | R3-07 |
| E-41 | Kommunikationsberechtigung für Bewertungsanfragen | **Prüft Review Captain**; Course liefert nur den Empfänger-Resolver | Suite E4 | R3-07 |
| **E-42** | Auftrag an License Captain bzw. Captain Pro: Produkt `course-captain-pro` und Präfix `course.` anlegen | **Ja, vor R3-18** (fehlt heute in `PRODUCT_KEYS`). `captain-pro` ist privat und konnte nicht geprüft werden; bitte Zugriff geben oder Inhalte bestätigen | Suite D5 | R0-39, R3-18 |

## 6. Datenschutz

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-43 | Konto nach bestätigtem Datenschutz-Löschantrag automatisch löschen? | **Standard aus**, nur als Opt-in | C/E-C-05 | R0-17, R0-31 |
| E-44 | Aufbewahrungsfristen | **LB-Werte als änderbare Defaults** (Audit 4 Jahre, Zugänge 10 Jahre, Import-Protokoll 14/180 Tage); juristische Bestätigung durch Betreiber | C/E-C-06 | R0-31 |
| E-46 | Verhalten der Rate-Limits bei Ausfall des Zählerspeichers (LB: alles durchlassen, nur loggen) | **Login, Passwort-Reset und Einlösen sperren (fail-closed); Lern-Limits durchlassen (fail-open)**; als ADR festhalten | D/E11 (INV-D-146) | R0-17, R0-21 |
| E-45 | Einwilligung für externe Medien (YouTube/Vimeo) | **Standard „Klick zum Laden“**, kein eigenes Cookie-Banner | E/D-E-04 | R0-10, R0-31 |

## 7. Konzept-Widersprüche, die mit diesen Entscheidungen aufgelöst werden

| Widerspruch | Aufgelöst durch |
|---|---|
| Kap. 18 und Kap. 30.3 enthalten zwei verschiedene Event-Envelopes „v1“ | **aufgelöst in R0-19 §5** (Struktur Kap. 30.3 plus Felder aus Kap. 18) |
| Kap. 30.3 und Kap. 33 nennen unterschiedliche Integrationsstatus-Listen | **aufgelöst in R0-19 §6** (8 Zustände aus Kap. 33) |
| Kap. 18.2: Pass-Check-in löst Kursabschluss aus; Kap. 30.2/31: höchstens Zugang | **Kap. 31 gilt** (jüngere Entscheidung nach Kap. 46.1); Kap. 18.2 wird redaktionell korrigiert |
| Kap. 8/30.2: Workflow-Aktion `course.enroll`/`revoke` | E-39 |
| Kap. 32: „Voucher allein“, Voucher setzt aber WooCommerce voraus | Faktenkorrektur: Test „Voucher allein“ entfällt; R3.3-Gate prüft „Woo allein“ und „Woo + Voucher“ |
| Kap. 30.2: Affiliate-Zeile „eigenständiger Course-Verkauf“ | E-37 |
| Kap. 45: bestellgebundene `api_v1` und key-basierte Einlöse-API vermengt | R0-40: Einlösung über `vcap()->redemptions` (technisch) |
| Kap. 5 (Drip Pro) und Kap. 38 (Parität R1) | E-14 |
| CORE-SPEC-002 (Claim-Token) und LB (Kontopflicht) | E-30 |
| Konzept 35.2/35.3 (kein Wiederaufleben) und LB-Code | E-29 |
| `ContentRepository::examRule` mit festem Schwellenwert 0.75 gegen Kap. 26.4 | technisch: Schwellenwert wird Kurs-/Prüfungseinstellung (R0-08/R0-27) |

## 8. Datenmodell (aus R0-06)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-47 | Speicherung hybrid (ADR-001)? | **Ja:** Kurs, Modul, Lektion, FAQ, Tipp als CPT; Lernstände, Versuche, Grants, Revisionen, Zertifikate, Outbox als eigene `cc_`-Tabellen | R0-06 D-2 | R1-02, R1-04 |
| E-48 | Fremdschlüssel | **Nur zwischen `cc_`-Tabellen**, nie auf `wp_posts`/`wp_users`; Integrität dorthin über Lösch-Hooks und Orphan-Check | R0-06 D-1 | R1-02 |
| E-49 | Netzwerkaktivierung auf Multisite in R1 | **Blockieren** wie LB; Schema trotzdem je Site (ergänzt E-07) | R0-06 D-3 | R0-25, R0-37 |
| E-50 | Fixiert eine veröffentlichte Kursrevision auch die Fragenrevisionen? | **Nein:** nur Struktur und Regeln; Fragenrevisionen werden beim Start eines Versuchs fixiert. Feinschnitt in R0-23 | R0-06 D-4 | R0-08, R0-23 |
| E-51 | Aufbewahrung von Lern- und Prüfungsdaten (E-44 deckt das nicht ab; Konzept 35.4 verbietet unbegrenzte Aufbewahrung als stillen Default) | **Änderbarer Default:** Lernstände bis Kontolöschung; Prüfungsversuche und Zertifikatsnachweise 10 Jahre; Rohantworten 2 Jahre nach Kursende. Bestätigung durch Betreiber/Recht | R0-06 D-5 | R0-17, R0-31 |
| E-52 | Lastannahmen A-01…A-18 (10 000 Lernende, 100 Kurse, 100 000 Fragen, 500 gleichzeitige Prüfungen) | **Bestätigen** als Messbasis für R0-14 | R0-06 D-6 | R0-14, R1-22 |

## 9. Phasen-Schnitt (aus R0-04)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-53 | Sind die WooCommerce- und Voucher-Connectoren Free oder Pro? (Kap. 5/6/7: Pro; Kap. 43.3: „Free Connector R3“) | **Pro** (Course Captain Pro). Free bleibt shopfrei und bietet nur die neutrale Grant-Schnittstelle. Begründung: Kap. 5/6/7 sind ausdrücklich, Kap. 43.3 ist eine Settings-Tabelle | R0-04 ED-6/W-06 | R0-11, R3-02, R3-04 |
| E-54 | Dürfen R2-Zuordnungen ohne eigene R2-Task bestehen? (z. B. E-028, D-058, B-068) | **Nein.** Jede R2-Zuordnung bekommt eine Task in R2, oder sie wandert in den R4-Nachfragepool. Die Zuordnung erfolgt in R0-24 | R0-04 ED-9/W-12 | R0-24 |

## 10. Golden Master (aus R0-05)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-55 | Wer gibt bewusste Abweichungen vom LB-Verhalten frei? (z. B. Smarttrainer-Reihenfolge, Kulanz von 120 s, Reihenfolge beim Platzverlust in Gruppen) | **Schriftlich durch den Auftraggeber**, über eine Abweichungsliste in `R0-05-golden-master.md` | R0-05 EGM-01 | R1-18 |
| E-56 | Ist ein Referenzlauf des LB-Plugins mit synthetischem Paket nötig, um die Erwartungswerte zu bestätigen? | **Nur für Fälle mit Rechenlogik** (Smarttrainer, Bewertung, Ablauf); setzt E-01 und E-02 voraus | R0-05 EGM-02 | R1-18 |

## 11. Plattform und Qualitätsziele (aus R0-14)

Die technischen Punkte D-14-03 (kürzere Lock-Wartezeiten), D-14-04 (FULLTEXT-Suche) und D-14-06 (k6 plus PHP-Race-Runner) sind Architekturfestlegungen. Sie gelten als Entwurf in R0-14 und brauchen keine eigene Auftraggeber-Entscheidung.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-57 | PHP-Untergrenze | ~~PHP 8.2~~ → **ersetzt durch E-195** (R0-20 empfiehlt 8.3) | R0-14 D-14-01 | R0-20 |
| E-58 | Welche Datenbankversionen werden getestet? | **MariaDB 10.11 und MySQL 8.4 in der CI**; MySQL 8.0 und MariaDB 10.6 „best effort“ (E-08 bleibt technische Mindestanforderung) | R0-14 D-14-02 | R0-20 |
| E-59 | Kapazitätsaussage für Shared Hosting | **Dokumentierte Klasse** „bis 50 gleichzeitige Prüfungen / 50 aktive Lernende“ (Annahme, Messung in R1-22); darüber VPS empfohlen | R0-14 D-14-05 | R1-22, R1-24 |
| E-60 | Sind Zeitbudgets ein Release-Gate? | **Ja für R1-GATE**; danach Query- und Scan-Gates in jeder CI-Runde und eine Zeitmessung je Minor-Release | R0-14 D-14-07 | R1-18, R1-GATE |
| E-61 | Browser-Support | **Die letzten zwei Hauptversionen** von Chrome, Edge, Firefox und Safari, dazu Firefox ESR, iOS Safari und Android Chrome (LB: nur Chromium) | R0-14 D-14-08 | R0-20, R1-19 |

## 12. Import und Medien (aus R0-10)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-62 | Wie wird der Rechtestatus `own` aus einem fremden Paket beim Import gespeichert? | **Als `licensed`**, weil für den Empfänger „eigen“ nicht stimmt | R0-10 R10-D1 | R1-15 |
| E-63 | Reimport trifft auf ein lokal geändertes Objekt | **Lokal gewinnt**; ob die Quelle übernommen wird, entscheidet der Autor je Objekt im Dry-run-Bericht | R0-10 R10-D2 | R1-15 |
| E-64 | Paketsignaturen in R1? | **Nein**; das Feld wird im Format nur reserviert | R0-10 R10-D3 | R1-15 |
| E-65 | Medien, die an einen Zugang gebunden sind | **Standardmäßig geschützt über PHP ausliefern** (LB: öffentlich in `uploads/`, nur die Frage gesperrt) | R0-10 R10-D4 | R1-14 |
| E-66 | Fremd lizenzierte Inhalte im Kurs-Export | **Nur per Opt-in** mit Hinweis | R0-10 R10-D5 | R1-15 |

## 13. Kurs-, Activity- und Prüfungsverträge (aus R0-08)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-67 | Hat eine Lektion in R1 genau eine Activity oder mehrere? | **1:1 in R1**, aber mit eigener `activity_uid`, damit 1:n später ohne Fortschrittsmigration möglich ist | R0-08 D-01 | R1-04, R1-07 |
| E-68 | Laufen bewertete Quizze über denselben Versuchsautomaten wie Prüfungen? | **Ja** (`cc_exam_session`, Modus `quiz`); unbewertete Quizze nutzen die Lernmodus-Engine | R0-08 D-02 | R1-07, R1-08 |
| E-69 | Fragetypen ohne LB-Beleg (Zuordnung, Sortieren, Lückentext; Konzept 3.3: Free) | **R1:** single, multi, true_false, open_text, flashcard; die übrigen **Free in R2** nach dem Paritäts-Gate | R0-08 D-03 | R1-06, R0-04 |
| E-70 | Darf ein Abschluss zurückgenommen werden? (LB: der Client kann `completed=false` senden) | **Nur `manual_confirm` durch den Lernenden**; nachweisbasierte Abschlüsse nie; Reset durch die Kursverwaltung mit Audit | R0-08 D-04 | R1-10 |
| E-71 | Zählt ein abgebrochener Versuch gegen `max_attempts`? | **Ja, wenn ein Limit gesetzt ist**; sonst könnte man Fragen durch Abbruch sichten | R0-08 D-05 | R1-08, R1-20 |
| E-72 | Versuche ohne Zeitlimit, die nie abgegeben werden (LB: laufen unbegrenzt und sperren Fragen 24 h) | **Einstellung** „automatisch abgeben nach x Tagen Inaktivität“, standardmäßig aus | R0-08 D-06 | R1-08, R1-17 |
| E-73 | Eigene Tabelle für Kompetenznachweise in R1? | **Nein**: abgeleitet aus Versuchen und Zertifikaten plus `competency_validity_days`; Tabelle erst mit manuellen bzw. externen Nachweisen | R0-08 D-07 | R1-10 |
| E-74 | Nachbewertung fehlerhafter Fragen nach Abgabe | **Im Datenvertrag ab R1** (`evaluation_no`, Revision mit Audit), Oberfläche erst mit dem Gradebook (Pro); nie automatisch | R0-08 D-08 | R1-09 |
| E-75 | `expired` als eigener Endzustand (Konzept 28.3) oder als `evaluated` mit `end_reason=expired` (LB)? | **`evaluated` mit `end_reason`** (LB-Parität); Konzept 28.3 wird redaktionell angepasst | R0-08 D-09 | R1-08 |
| E-76 | Standard-Abschlussregel für Videos | **`manual_confirm`** als Standard; „≥ 90 % angesehen“ als Option mit Hinweis auf Selbstauskunft des Players | R0-08 D-10 | R1-07 |
| E-77 | Teilpunkt-Strategien in R1 | **`all_or_nothing` und `proportional_penalty`**; `per_option` erst nach didaktischem Review | R0-08 D-11 | R1-06, R1-09 |

## 14. Rollen und Rechte (aus R0-07)

Wichtigster Sicherheitsbefund in LB: Der Default `default_access = logged_in` gibt jedem angemeldeten Konto Vollzugang zu allen Kursen. Course Captain übernimmt das **nicht**; der Default ist „nur mit Grant“. Das ist technisch zwingend und keine Auftraggeber-Frage.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-78 | Neue Tabelle `cc_course_staff` für die Zuweisung von Autoren und Trainern zu Kursen | **Ja** (Delta zu R0-06) | R0-07 D07-1 | R1-03 |
| E-79 | Eigene Lernsperre (`cc_learner_lock`) zusätzlich zum Rollenentzug | **Ja**; LB hat keine Konto- oder Lernsperre | R0-07 D07-2 | R1-03, R1-14 |
| E-80 | Kursmanager-Rolle | **In R1 site-weit**, kursbezogene Kursmanager erst später | R0-07 D07-3 | R1-03 |
| E-81 | Sichtbarkeit von E-Mail-Adressen für Gruppenbesitzer und Trainer (LB: alle Adressen sichtbar) | **Minimieren**: Name bzw. Anzeigename, E-Mail-Adresse nur maskiert oder per eigener Cap | R0-07 D07-4 | R1-13, R0-17 |
| E-82 | Pflichtbegründung, wenn Support oder Trainer fremde Versuchsdaten lesen | **Ja, mit Audit-Eintrag** | R0-07 D07-5 | R1-03, R0-13 |
| E-83 | Wer bekommt bei der Aktivierung Course-Captain-Caps? | **Nur `administrator`**; `editor` und `shop_manager` nicht automatisch | R0-07 D07-6 | R1-01, R1-03 |
| E-84 | Darf der Zugriffsfilter Zugang gewähren? (LB: `bootspruefung_can_access` kann Zugang beliebig erweitern) | **Nein, er darf nur einschränken.** Zugang entsteht ausschließlich über einen Grant | R0-07 D07-7 | R0-19, R1-14 |

## 15. Backup, Recovery und Deployment (aus R0-16)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-85 | Ausgang (Mails, Webhooks, Outbox) automatisch anhalten, wenn sich die Site-Identität ändert (Restore, Umzug, Kopie)? | **Ja**, bis ein Admin bestätigt | R0-16 D1 | R1-23, R1-40 |
| E-86 | Standard-Ausgangsmodus außerhalb von `production` (`COURSE_CAPTAIN_OUTBOUND`) | **`catch`** (zurückhalten und anzeigen) | R0-16 D2 | R1-23, R1-40 |
| E-87 | Ablage von Integrationsgeheimnissen | **Konstante in `wp-config.php`**, sonst verschlüsselt in der DB mit `COURSE_CAPTAIN_SECRET_KEY` | R0-16 D3 | R1-23, R1-40 |
| E-88 | Zurückgehaltene Mails und Ereignisse nach einem Restore | **Admin-Liste**; Standardaktion „verwerfen“ | R0-16 D4 | R1-23, R1-40 |
| E-89 | Bestätigung für Uninstall mit Datenlöschung | **Setting plus Eingabe des Site-Namens**, mit Audit | R0-16 D5 | R1-23, R1-40 |
| E-90 | Downgrade um eine Minor-Version ohne Restore offiziell unterstützen? | **Ja**, aber nur, wenn das Release keinen Contract-Migrationsschritt enthält | R0-16 D6 | R1-23, R1-40 |
| E-91 | RPO/RTO-Richtwerte für die Betreiberdoku | **RPO 24 h, RTO 4 h** als Empfehlung, nicht als Zusage | R0-16 D7 | R1-23, R1-40 |
| E-92 | Datenschutz-Löschanträge, die nach einem Restore aus einem älteren Stand wieder auftauchen würden | **Abweichend vom Agentenvorschlag („nur dokumentieren“): Lösch-Tombstones außerhalb des normalen Datenbestands führen und nach jedem Restore automatisch erneut anwenden.** „Nur dokumentieren“ reicht für Art. 17 DSGVO voraussichtlich nicht; rechtliche Bestätigung durch den Betreiber | R0-16 D8 | R1-23, R1-40 |

## 16. Free/Pro-Matrix und UX (aus R0-11)

Konzept-Widersprüche C-01…C-18 stehen in `R0-11-free-pro-matrix-ux.md` §4. Der wichtigste: Kap. 4.5/5 machen Zertifikate und Gruppen zu Pro, Kap. 43/46 zu Free-Basis. Nach der Rangfolge in Kap. 46.1 gilt Kap. 43/46.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-93** | Pro-Lizenz ist abgelaufen, das Add-on bleibt aktiv: Erzeugen bestehende Woo-/Voucher-Zuordnungen weiter Grants und Widerrufe? | **Ja, Grants und Widerrufe laufen weiter** (sonst zahlen Kunden ohne Zugang oder behalten ihn trotz Erstattung). Nur neue Zuordnungen und Konfigurationsänderungen sind gesperrt | R0-11 N-02 | R0-29, R0-39 |
| E-94 | Pro-Konfiguration bei Lizenzende bzw. bei deaktiviertem Add-on | **Lizenzende:** Konfiguration wirkt eingefroren weiter. **Add-on deaktiviert:** Rückfall auf Free-Verhalten, Daten bleiben erhalten | R0-11 N-01 | R0-29, R0-39 |
| **E-95** | Entitlement-Schlüssel (`course.*`) neu zuschneiden: Kap. 6 umfasst auch Free-Funktionen, es fehlen Erinnerungen, Gradebook, Frontend-Builder und Mehrtrainer | **Ja, neu zuschneiden vor dem Produktanlage-Auftrag E-42**; Liste in R0-11 §1 | R0-11 N-03 | R0-29, R0-39 |
| E-96 | Basisnachweis (Zertifikat Free) | **HTML- und Druckansicht in Free**; serverseitiges PDF und Designer erst in Pro | R0-11 N-04 | R0-29, R0-39 |
| E-97 | Name der Person auf der öffentlichen Verifikationsseite | **Standardmäßig aus**, je Nachweis vom Lernenden freizugeben | R0-11 N-05 | R0-29, R0-39 |
| E-98 | Umfang von „Berichte Basic“ in Free | **Kursfortschritt je Lernendem, Bestehensquote je Prüfung, CSV-Export**; Kohorten- und Zeitreihenberichte in Pro | R0-11 N-06 | R0-29, R0-39 |
| E-99 | Tutor-Rolle in R1 (R0-07 sieht `cc_trainer` vor, R0-11 empfiehlt nur reservieren) | **`cc_trainer` in R1 anlegen** (für Ergebnis-Einsicht und Support gebraucht, R0-07); Tutor-Bewertungsfunktionen erst mit dem Gradebook (Pro). Damit ist der Widerspruch zwischen R0-07 und R0-11 aufgelöst | R0-11 N-07 | R0-29, R0-39 |
| E-100 | Gesperrte Pro-Schalter in Free-Screens (Upselling) | **Nein**; höchstens ein Hinweis auf der Seite „Erweiterungen“ (WordPress.org-Richtlinie) | R0-11 N-08 | R0-29, R0-39 |
| E-101 | Voraussetzungen zwischen Lektionen innerhalb eines Kurses | **Free R1** | R0-11 N-09 | R0-29, R0-39 |
| E-102 | Demo-Schritt im Setup-Assistenten | **Leeres Kursgerüst** in R1; Demo-Kurse mit Inhalt in R2-03 | R0-11 N-10 | R0-29, R0-39 |

## 17. Revisionen laufender Kurse (aus R0-23)

Außerdem zur Bestätigung: Die Teilumfangsprüfung im laufenden Versuch läuft gegen den Snapshot, nicht wie in LB gegen die Live-Liste (RV-02, technisch begründet).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-103** | Grandfathering-Modell bei Kursänderungen für laufende Lernende | **Vorwärtsrollen mit Besitzstand:** Alle sehen die neue Revision, Erreichtes bleibt. Harter Bestandsschutz nur über eine neue Kursausgabe (eigener Kurs); Fortschrittsanrechnung zwischen Ausgaben erst R2/Pro | R0-23 R23-D1 | R1-27 |
| E-104 | Wie bleiben CPT-Lektionen bis zur Veröffentlichung auf dem alten Stand? | **Nicht öffentliche Staging-Kopie** für Import und Editor, Übernahme in einer Transaktion je Kurs. Folge: Änderungen an veröffentlichten Kursen werden erst mit „Kurs veröffentlichen“ sichtbar | R0-23 R23-D2 | R1-27 |
| E-105 | „Erneut bearbeiten erforderlich“ je Activity nach einer inhaltlichen Änderung | **Ja**, beim Veröffentlichen, nur für Lernende ohne Kursabschluss, mit Audit und Hinweis | R0-23 R23-D3 | R1-27 |
| E-106 | Smarttrainer-Lernstand bei inhaltlicher Korrektur einer Frage | **Unverändert** (Parität), plus ausdrückliche Aktion „Lernstand dieser Frage zurücksetzen“ mit Audit; nie automatisch | R0-23 R23-D4 | R1-27 |
| E-107 | Zählen Versuche unter alter Prüfungsregel gegen `max_attempts` der neuen? | **Ja als Standard**; der Autor kann beim Veröffentlichen „Versuchszähler zurücksetzen“ wählen (Audit) | R0-23 R23-D5 | R1-27 |
| E-108 | Kursrückzug | **Zweistufig:** erst „Einschreibung geschlossen“ (bestehende Lernende lernen bis zum Grant-Ende weiter), dann „archiviert“. Sofortarchivierung nur mit Bestätigung und Anzahl der Betroffenen. Ein Abbruch wegen Rückzug zählt **nicht** gegen `max_attempts` (Ausnahme zu E-71) | R0-23 R23-D6, RV-04 | R1-27 |
| E-109 | Pflichtmedium einer Frage wird während eines laufenden Versuchs rechtlich gesperrt | **Frage bei der Auswertung neutralisieren** (aus Punkten und Maximum, Grund im Ergebnis) | R0-23 R23-D7 | R1-27 |
| E-110 | Bestehende Zertifikate im neuen Layout neu ausstellen | **Nicht in R1** (alte Template-Version wird weiter gerendert); Sammel-Neuausstellung als Pro-Kandidat | R0-23 R23-D8 | R1-27 |
| E-111 | Kursabschluss, wenn eine Revision die letzte offene Pflicht-Activity entfernt | **Automatisch** beim Umstellen; Zertifikat nach Kurseinstellung | R0-23 R23-D9 | R1-27 |

## 18. Identität, Plätze, Grants (aus R0-09)

Technisch festgelegt und nicht abzustimmen: In LB können Grants auf drei Wegen wieder aufleben (nach Refund, per `extend()` nach Ablauf, beim Aufheben eines manuellen Widerrufs). Alle drei sind in Course Captain verboten; das folgt aus E-29 und Konzept 35.2.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-112 | Gruppen-Einladungslink nur als Hash speichern (nach der Anlage nicht mehr anzeigbar, nur neu erzeugbar)? | **Ja** (LB speichert Tokens im Klartext) | R0-09 D09-1 | R1-13, R3-03 |
| E-113 | Prüfungsabgabe nach Verlust des Zugangs (z. B. Refund während der Prüfung) | **Wird gewertet**; automatisches Zertifikat nur, wenn bei Start **und** Abgabe ein Grant aktiv war | R0-09 D09-2 | R1-13, R3-03 |
| E-114 | Werkzeug zum Zusammenführen von Konten in R1? | **Nein**; nur die Support-Aktion „Zugang übertragen“ mit Audit | R0-09 D09-3 | R1-13, R3-03 |
| E-115 | Grenze für das Umverteilen von Gruppenplätzen in Free? | **Keine Grenze** | R0-09 D09-4 | R1-13, R3-03 |
| E-116 | Aufbewahrung von Inbox/Outbox-Ereignissen | **90 Tage**, danach löschen | R0-09 D09-5 | R1-13, R3-03 |
| E-117 | Kundenwechsel in der Quelle (z. B. Woo-Bestellung wird einem anderen Kunden zugeordnet) | **Neue Grant-Revision** statt stillem Umhängen wie in LB | R0-09 D09-6 | R1-13, R3-03 |

## 19. Öffentliche API (aus R0-19)

Technisch festgelegt und nicht abzustimmen (Architektur): öffentliche Hooks und Funktionen heißen `course_captain_*`, interne Kennungen (Tabellen, Caps, Cron, Fehlercodes) `cc_*`. `course_captain_enroll_v1` entfällt, Zugang entsteht nur über `grant_access_v1`. Fehlercodes sind klein mit `cc_`-Präfix, Content-Type `application/json` (WordPress-kompatibel, präzisiert E-06). Die Widersprüche Kap. 18 vs. 30.3 (Event-Envelope) und Kap. 30.3 vs. 33 (Integrationsstatus) sind in R0-19 §5/§6 aufgelöst.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-118 | Deprecation-Frist für stabile öffentliche Verträge (Hooks, REST, PHP-API, Events) | **Mindestens 2 Minor-Releases und 6 Monate**; ein alter Major-Namespace bleibt 12 Monate parallel. Ausnahme bei Sicherheitsproblemen, mit Changelog | R0-19 D19-2 | R1-28, R3-12 |
| E-119 | Werden Events auch ohne aktiven Connector gespeichert? | **Ja, 30 Tage** (änderbar im Datenschutz-Tab), minimal und pseudonym; nötig für Pull, Backfill und Replay | R0-19 D19-3 | R1-17, R3-01 |
| E-120 | Freigabe personenbezogener Event-Klassen (Lernfortschritt, Prüfungsergebnis, Zertifikat) je Connector | **Eigene Betreiberfreigabe je Klasse und Connector**; nur der Zugangsstatus ist ohne Extra-Freigabe dabei | R0-19 D19-4 | R3-01, R3-16 |

## 20. Barrierefreiheit und i18n (aus R0-15)

Zielstandard **WCAG 2.2 AA**. Technisch festgelegt und nicht abzustimmen: axe-Verstöße blockieren die CI (D-15-05); bei unzureichendem Kontrast schlägt das System die nächste konforme Farbe vor (D-15-07); fehlender Alt-Text blockiert die Veröffentlichung, fehlende Untertitel erzeugen eine Warnung (D-15-10); RTL-Fähigkeit ist Release-Gate (D-15-11, Konzept Kap. 21).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-121** | Quellsprache der Oberflächen-Strings | **Englisch (en_US)**, Deutsch als erste Übersetzung. Voraussetzung für translate.wordpress.org; LB nutzt Deutsch | R0-15 D-15-01 | R1-01, R1-19, R0-35 |
| **E-122** | Nachteilsausgleich in Prüfungen | **Ja:** Zeitfaktor 100–400 % oder ohne Limit je Lernendem, nur durch Berechtigte, ohne Begründungstext, im Snapshot eingefroren, in Ergebnis und Nachweis nicht sichtbar. Datenschutzbewertung (Art. 9) in R0-17 | R0-15 D-15-02 | R1-08, R0-17 |
| E-123 | Timer-Modi je Prüfungsregel | **`strict`** (Standard für Nachweise) und **`practice`** (von Lernenden abschaltbar und verlängerbar, nicht nachweisfähig) | R0-15 D-15-03 | R1-08 |
| E-124 | Sprache des Lernbereichs und Zeitzonen | **Einstellung „Profilsprache“**, standardmäßig an bei mehr als einer installierten Sprache; Fristen mit Zonenkennung, keine eigene Nutzerzeitzone in R1 | R0-15 D-15-04 | R1-19, R0-25 |
| E-125 | Konformitätsbericht Barrierefreiheit je Release | **Ja**, WCAG-2.2-AA-Tabelle in der Doku. Keine Vorlage für die Barrierefreiheitserklärung (vgl. E-04), nur ein neutraler Hinweis, welche Angaben der Betreiber braucht | R0-15 D-15-06 | R1-24 |
| E-126 | Zugesicherte Screenreader | **NVDA und VoiceOver (macOS, iOS)**; TalkBack best effort, JAWS nicht zugesichert | R0-15 D-15-08 | R1-29 |
| E-127 | Barrierefreie PDF-Nachweise im Pro-Zertifikatsdesigner | **Ja**, getaggtes PDF (an PDF/UA orientiert) als Pro-Abnahmekriterium | R0-15 D-15-09 | R3 |

## 21. Kursvalidierung und Veröffentlichen (aus R0-22)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-128 | Darf ein Admin einen Publish-Blocker übersteuern? | **Nein**; Warnungen werden bestätigt (Fingerabdruck + Audit), Blocker nicht | R0-22 D22-1 | R1-26 |
| E-129 | Dürfen Entwürfe von Prüfungsregeln als Übung genutzt werden? (R0-08 §4.1 erlaubt es) | **Nein.** Übungsprüfungen sind veröffentlichte Regeln mit `purpose=practice`. R0-08 §4.1 wird entsprechend angepasst | R0-22 D22-2 | R1-26 |
| E-130 | Prüfungsblueprint verlangt mehr Fragen, als der Pool hat | **Blocker** nur bei Nachweis- und Pflichtprüfungen, sonst Warnung | R0-22 D22-3 | R1-26 |
| **E-131** | Fehlende Alt-Texte beim Veröffentlichen (R0-15: Blocker; R0-22: Warnung, per Site-Einstellung erzwingbar) | **Alt-Text fehlt (ohne `decorative`) = Blocker** wie R0-15; fehlende Untertitel = Warnung, per Site-Einstellung zum Blocker machbar. Damit ist der Widerspruch zwischen R0-15 und R0-22 aufgelöst | R0-22 D22-4 | R1-26 |
| E-132 | Freigabeprozess in Free | **Einstufig** (Autor reicht ein, Kursmanager veröffentlicht); mehrstufige Freigaben in Pro | R0-22 D22-5 | R1-26 |
| E-133 | Geplante Veröffentlichung (Zeitpunkt in der Zukunft) in R1 | **Nein** | R0-22 D22-6 | R1-26 |
| E-134 | Prüfungen in der Lernenden-Vorschau | **Durchspielbar ohne Speicherung** | R0-22 D22-7 | R1-26 |
| E-135 | Tägliche Health-Prüfung findet neue Blocker in einem veröffentlichten Kurs | **Nur melden**, nie automatisch zurückziehen | R0-22 D22-8 | R1-26 |

## 22. Support und Betrieb (aus R0-13)

Technisch festgelegt: Der Monitor-Schlüssel wird nur noch im Header akzeptiert, nicht als `?key=` (LB-Befund, Schlüssel würde sonst in Server-Logs landen).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-136 | Benachrichtigung des Lernenden bei Supportaktionen | **Mail** bei Freischaltung, Übertragung (nur an das Ziel), technisch verworfenem Versuch, Annullierung, Zertifikatskorrektur/-widerruf; **keine Mail** bei Widerruf, Sperre, Aussetzung, Reset, Reconcile; im Dialog abwählbar | R0-13 D1 | R1-38 |
| E-137 | Zählt ein vom Support als technisch defekt verworfener Versuch gegen `max_attempts`? Gibt es „Zusatzversuch“? | **Zählt nicht** (`end_reason = support_void`, zweite Ausnahme zu E-71 neben E-108); plus Aktion „Zusatzversuch“ für belegte Störungen | R0-13 D2 | R1-38 |
| E-138 | Undo für „Fortschritt zurücksetzen“ | **Ja**, über ein Reset-Journal (30 Tage), nur solange kein neuer Fortschritt entstand | R0-13 D3 | R1-38 |
| E-139 | Manipulationserkennung im Audit | **Append-only plus Hash-Kette** mit täglicher Prüfung in R1; externer Sink (syslog/Webhook) als Pro-Kandidat | R0-13 D4 | R1-38 |
| **E-140** | Audit-Export in Free? (R0-07 §4.9 sieht ihn in Pro) | **Free**: gefilterter CSV/JSON-Export für Admins mit Pflichtbegründung. Prüfer und Betroffenenanfragen brauchen ihn auch ohne Pro. R0-07 §4.9 wird angepasst | R0-13 D5 | R1-38 |
| E-141 | „Anmelden als Lernender“ (Impersonation) für den Support | **Nein**; stattdessen Ansicht des effektiven Zugangs mit Begründung; Lesevorschau ohne fremde Daten als spätere Option | R0-13 D6 | R1-38 |
| E-142 | Zugang des Course-Captain-Herstellersupports zur Betreiber-Site | **Kein Konto**, nur das Diagnosepaket (Domain standardmäßig gehasht); sonst würde der Hersteller Auftragsverarbeiter | R0-13 D7 | R1-38 |
| E-143 | Debug- und Fehlerprotokolle | **Debug-Fenster höchstens 24 h** (Standard 2 h), Dateien 7 Tage; Fehlertabelle und Job-Fehler 30 Tage | R0-13 D8 | R1-38 |
| E-144 | Eine Supportrolle oder zwei? | **Eine Rolle `cc_support`** (lesen + Lernsperre); Grant-Korrekturen durch den Kursmanager oder per gezielter Cap-Zuweisung | R0-13 D9 | R1-38 |
| E-145 | Akteure in der Betroffenenauskunft | **Nur als Rolle** („Support“, „Administrator“, „System“), keine Namen der Mitarbeitenden | R0-13 D10 | R1-38 |

## 23. Threat Model und Datenschutz (aus R0-17)

Hauptrestrisiko ist die **Prüfungsintegrität**: Fragen und Antworten können über den Lernmodus gesammelt und nach der Abgabe weitergegeben werden. Das lässt sich bremsen (E-146, E-147), aber nicht verhindern; Course Captain verspricht kein Proctoring. **Klarstellung zu E-46 (aktualisiert nach Beschluss E-10 „Härtung im Kern“):** Fail-closed gilt im Free-Kern für Login, Passwort-Reset, Registrierung, Claim, Einlösen, Einladungen und Datenschutzanträge. Siehe R0-31 §3.4.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-146** | Fragen nur für Prüfungen (gegen Scraping: im Lernmodus ist mit Lösungen jeder Pool abrufbar) | **Kennzeichen `exam_only`** je Frage bzw. Pool in Free, standardmäßig aus; Hinweis im Editor | R0-17 D1 | R1-06, R1-08 |
| E-147 | Lösungen nach Abgabe, wenn noch Versuche offen sind | **Einstellung**, Default: nur richtig/falsch je Frage; Lösungen erst ohne Restversuche oder nach Bestehen (präzisiert E-20) | R0-17 D2 | R1-09 |
| E-148 | Tab- und Fokuswechsel in Prüfungen protokollieren? | **Nein**: unzuverlässig und Verhaltensüberwachung ohne echten Integritätsgewinn | R0-17 D3 | R1-20 |
| E-149 | Gleicher Versuch in mehreren Tabs/Geräten | **Letzter Stand gewinnt** plus sichtbarer Hinweis „in anderem Fenster geöffnet“ | R0-17 D4 | R1-20 |
| **E-150** | Löschantrag gegen Nachweis-Aufbewahrung (E-51: Versuche/Zertifikate 10 Jahre). Ohne gesetzliche Pflicht ist Behalten gegen einen Löschantrag riskant | **Eraser löscht standardmäßig.** Einstellung „Nachweise trotz Löschantrag pseudonymisiert aufbewahren“ (Default aus, Pflichtbegründung, im Eraser-Ergebnis sichtbar). Präzisiert E-51; juristische Bestätigung durch den Betreiber | R0-17 D5 | R1-17 |
| E-151 | Tombstones (zu E-92): Ablage und Frist | **Tabelle plus Journal** außerhalb des Backups (`COURSE_CAPTAIN_PRIVACY_JOURNAL_DIR`); Frist = maximales Backup-Alter + 30 Tage (Default 120 Tage); zurückgehaltene Mails 30 Tage | R0-17 D6 | R1-17, R1-23 |
| E-152 | Rate-Limit-Defaults | **Tabelle R0-17 §3.4 als Defaults**; fail-closed zusätzlich für Einladungsversand, Datenschutzanträge und Import/Export | R0-17 D7 | R1-03, R1-42 |
| E-153 | DSFA- und VVT-Baustein für Betreiber | **Doku-Vorlage plus generierte Verarbeitungsübersicht im Systemstatus**; keine fertige DSFA, keine Rechtsbewertung | R0-17 D8 | R1-24, R1-38 |
| E-154 | Lerndaten inaktiver Konten | **Optionaler Job** „Lerndaten nach x Jahren ohne Anmeldung und ohne aktiven Grant löschen“, Default aus, mit Vorschau | R0-17 D9 | R1-17 |

## 24. Multisite und Sprachen (aus R0-25)

Technisch festgelegt: Grenze zu WPML/Polylang/TranslatePress nur dokumentieren, mit Systemstatus-Hinweis (D-25-06). Fallback auf eine andere Variante derselben Sprache, z. B. `de_AT` → `de_DE` (D-25-07). Eine erzwungene Netzwerkaktivierung führt in den Haltemodus (D-25-08). Im Lernbereich gilt für Angemeldete die Profilsprache, für Gäste die Site-Sprache (D-25-10).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-155** | Wie werden Sprachversionen eines Kurses abgebildet? | **Eigener Kurs je Sprache**, verknüpft über eine Übersetzungsgruppe; Fortschritt, Grants und Zertifikate gelten je Kurs | R0-25 D-25-01 | R1-19 |
| E-156 | Gilt ein Grant für alle Sprachversionen eines Kurses? | **Nein, kein Übertrag in R1**; Sammelvergabe durch den Kursmanager möglich | R0-25 D-25-02 | R1-19 |
| E-157 | Gemischte Sprachen innerhalb eines Kurses (z. B. englische Fragen in einem deutschen Kurs) | **Erlaubt** mit `lang`-Kennzeichnung und Validator-Warnung | R0-25 D-25-03 | R1-19 |
| E-158 | Sprache des Zertifikats | **Kurssprache**, im Snapshot eingefroren | R0-25 D-25-04 | R1-19 |
| E-159 | Sprachvarianten für Mailvorlagen | **Ja, schon in Free** | R0-25 D-25-05 | R1-19 |
| E-160 | Mandanten innerhalb einer Site (z. B. mehrere Akademien in einer Installation) | **Nein in R1**, kein `tenant_id` | R0-25 D-25-09 | R1-19 |

## 25. UX-Abnahme mit Nutzertests (aus R0-26)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-161** | Wer rekrutiert die Teilnehmenden für die Nutzertests? | **Gemischt**: eigene Kunden bzw. Netzwerk für Autoren und Admins; Personen mit Hilfstechnik über Dienstleister oder Verbände | R0-26 D-26-01 | R1-29 |
| **E-162** | Budget für Nutzertests | **Pauschale je Sitzung plus Testgeräte** (Mengengerüst in R0-26; Betrag legt der Auftraggeber fest) | R0-26 D-26-02 | R1-29 |
| E-163 | Teilnehmerzahl je Rolle | **6 Autoren, 5+4 Lernende** (davon 4 mit Hilfstechnik), **5 Gruppenverwalter, 5 Admins**; Nachtest mit mindestens 3 neuen Personen | R0-26 D-26-03 | R1-29 |
| E-164 | Wer moderiert? | **Eine Person, die nicht an der Entwicklung beteiligt ist**; extern für die Barrierefreiheitssitzungen | R0-26 D-26-04 | R1-29 |
| E-165 | Umfang der Autorenaufgabe | **10 Fragen manuell, 40 per Import**; alle 50 manuell nur im Praxis-Benchmark | R0-26 D-26-05 | R1-29 |
| E-166 | Abnahmeschwellen | **Erfolg ≥ 80 % je Aufgabe, SUS ≥ 70**, Referenzkurs veröffentlichen im Median ≤ 90 min, Setup ≤ 10 min, Prüfung fortsetzen ≤ 1 min ohne Antwortverlust; jede Person mit Hilfstechnik löst jede kritische Aufgabe ohne sehende Hilfe | R0-26 D-26-06 | R1-29 |
| E-167 | Aufzeichnung der Sitzungen | **Mit Einwilligung**, Löschung 6 Monate nach R1-GATE | R0-26 D-26-07 | R1-29 |
| E-168 | Referenzkurs mit „Aufgabe (Abgabe)“ (Konzept 27.4/28.4 verlangt eine) | **Erst ab R2** (RK-v1.1 nach R2-02), weil Text- und Dateiaufgaben erst dort kommen | R0-26 D-26-08 | R1-29 |
| E-169 | Testsprache | **de_DE** plus eine Admin-Sitzung in en_US | R0-26 D-26-09 | R1-29 |
| E-170 | Wiederholung der Nutzertests vor späteren Gates | **Ja**, gezielt für geänderte Flows vor R2-GATE und R3-GATE | R0-26 D-26-10 | R1-29 |
| E-171 | S2-Befunde (schwer, nicht kritisch) vor R1-GATE | **Nur mit dokumentierter Akzeptanz** durch den Auftraggeber, nie bei WCAG-Bezug in Lernenden-Flows; S1 muss immer behoben sein | R0-26 D-26-11 | R1-29 |

## 26. Schema-Upgrade (aus R0-37)

Technisch festgelegt: Migrationszustand in Tabelle `cc_migration_step` (D37-1); Cron-Hook heißt `cc_migrate` (Widerspruch R0-06 `cc_run_upgrade` und R0-19 aufgelöst zugunsten R0-19); Regel K-2: neuer Code muss das alte Schema lesen können.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-172 | Contract-Schritte (Entfernen alter Spalten/Tabellen) bei Upgrades | **Nie automatisch**; nur nach Admin-Freigabe mit Backup-Bestätigung oder per CLI-Flag | R0-37 D37-2 | R1-40 |
| E-173 | Prüfungsfrist, wenn während eines laufenden Versuchs migriert wird | **Frist = Ende des Wartungsfensters + 120 s**, höchstens 30 min Verlängerung | R0-37 D37-3 | R1-20, R1-40 |
| E-174 | WordPress-Auto-Updates während laufender `strict`-Prüfungen | **Aufschieben**, höchstens 24 h | R0-37 D37-4 | R1-40 |
| E-175 | Verhalten nach dauerhaft fehlgeschlagener Migration | **Schreibzugriffe bleiben gesperrt**, Lesen weiter möglich; kein Notbetrieb; Admin-Hinweis mit Runbook | R0-37 D37-5 | R1-40 |

## 27. Großimporte (aus R0-38)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-176 | Ein fehlerhafter Datensatz im Großimport (LB bricht den ganzen Import ab) | **Fehler am einzelnen Objekt isolieren**; der Rest läuft weiter, Abhängige werden mitmarkiert | R0-38 D1 | R1-41 |
| E-177 | Standard-Ausführungsweg für Importe | **Hintergrund** (Action Scheduler bzw. WP-Cron) mit Fortschrittsanzeige; Browser-Polling und WP-CLI als Alternativen, mitten im Lauf wechselbar | R0-38 D2 | R1-41 |
| E-178 | Pakete über 200 MB (Upload-Grenze im Admin) | **Ablageordner auf dem Server oder WP-CLI**, mit höheren Grenzwerten | R0-38 D3 | R1-41 |
| E-179 | Kurse mit Publish-Blocker nach dem Import | **Zurückstellen**, die übrigen Kurse aktivieren | R0-38 D4 | R1-41 |
| E-180 | Fehlerschwelle, ab der ein Import anhält | **max(100 Fehler, 2 % der Objekte)** | R0-38 D5 | R1-41 |
| E-181 | Automatische Wiederaufnahme abgebrochener Importe | **Ja**, nach Vorprüfungen (Lease abgelaufen, Paketkopie unverändert) | R0-38 D6 | R1-41 |

## 28. Tests, Gates und R1-Backlog (aus R0-12)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-182** | Neuer Task **R1-43** „Domain-Events, Outbox und Connector-Registry im Free-Kern“? (Nach E-38/E-119 gehört das in Free, R1-Tests setzen es voraus, kein R1-Task baut es) | **Ja, aufnehmen** | R0-12 D12-1 | R1-Backlog |
| **E-183** | Zertifikate: neuer Task **R1-44** „Basisnachweis-Domäne“ oder R1-35 teilen? (R1-27 braucht Zertifikate, R1-35 hängt von R1-27 ab) | **R1-44 aufnehmen** (Domäne und Ausstellung), R1-35 bleibt Verwaltung und UI | R0-12 D12-2 | R1-27, R1-35 |
| E-184 | Gate-Schwelle und Abzeichnung | **100 % der R1-Pflichttests grün**, Ausnahmen nur per E-Nummer oder freigegebener GM-Abweichung (E-55); Abzeichnung durch den Auftraggeber | R0-12 D12-3 | R1-GATE |
| E-185 | Partnererkennung (welche Suite-Plugins sind installiert) schon in R1? | **Lesend in R1** (nur Anzeige im Systemstatus), alle Aktionen erst in R3 | R0-12 D12-4 | R1-38, R3-16 |
| E-186 | COMMERCE- und SUITEFLOW-Testkataloge | **Eingangsbedingung von R3-01**, nicht von Gate A | R0-12 D12-5 | R3-01 |
| E-187 | Benachrichtigungsvertrag (Versand-Einmaligkeit, Zustellfehler, Opt-out, Rate-Limit, Mail-Sink) | **In R0-27 spezifizieren** | R0-12 D12-6 | R0-27, R1-21 |

## 29. Release- und QA-Automatisierung (aus R0-18)

Hinweis: E-58 nennt für die CI MariaDB 10.11, R0-14 nimmt MariaDB 12.3 als Zielzeile. Beide sind in der Matrix; R0-20 legt die endgültigen Versionen fest.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-188** | Sichtbarkeit des Repositorys und GitHub-Ausstattung (CodeQL, Secret Scanning, Dependabot-Alerts sind für private Repos kostenpflichtig) | **Privat mit freien Werkzeugen als Pflichtbasis** (Semgrep, Psalm, gitleaks, OSV, composer/npm audit); **öffentlich spätestens zur ersten WordPress.org-Veröffentlichung**, dann GitHub-Funktionen zusätzlich | R0-18 D18-1 | R1-01, R1-39 |
| E-189 | Signatur der Free-Artefakte | **GitHub Artifact Attestation + Sigstore keyless**, keine eigene Schlüsselverwaltung | R0-18 D18-2 | R1-01, R1-39 |
| E-190 | Signatur der Pro-ZIPs | **License Captain signiert beim Upload**, der Pro-Client prüft vor der Installation (abhängig vom License-Captain-Vertrag, E-42) | R0-18 D18-3 | R3-18 |
| E-191 | Browser-Abdeckung über Playwright hinaus | **Playwright je PR/nightly**; echtes iOS/Android/Safari **manuell vor jedem Minor-Release** | R0-18 D18-4 | R1-01, R1-39 |
| E-192 | Messumgebung R-M für Performance-Releases | **Cloud-VM mit festem Instanztyp**, je Lauf erzeugt und danach gelöscht (Kosten beim Auftraggeber) | R0-18 D18-5 | R1-01, R1-39 |
| **E-193** | Wer gibt Deploys zu WordPress.org bzw. License Captain frei? | **Der Auftraggeber** (Vertretung benennen); Selbstfreigabe durch den Tag-Ersteller ausgeschlossen | R0-18 D18-6 | R1-01, R1-39 |
| E-194 | Koexistenztest mit dem LB-Plugin in der CI | **Nightly gegen den festen LB-Commit `9f37c77`**, nur installiert, nie verändert oder weitergegeben; braucht einen lesenden Deploy-Key für learnboating | R0-18 D18-7 | R1-01, R1-39 |

## 30. Kompatibilität und Konflikte (aus R0-20)

Technisch festgelegt: CSS-Präfix `ccap-` (kollidiert sonst mit Cookie-Banner-Bibliotheken, die `cc-` nutzen), Optionen, AJAX-Aktionen und Query-Vars `course_captain_` (Nachtrag zu R0-19 §1.2; D-20-03). Die Rollen `cc_trainer`, `cc_support` und `cc_author` bekommen `view_admin_dashboard`, sonst leitet WooCommerce sie auf „Mein Konto“ um (D-20-10). Ausschlüsse für JS-Optimierer und Purge-Aufrufe für LiteSpeed/WP Rocket (D-20-04/05); der Lernbereich funktioniert auch mit einfachen Permalinks (D-20-08); die Zertifikatsverifikation wird serverseitig gerendert, weil Security-Plugins REST für Gäste oft sperren (D-20-09). Der MariaDB-Widerspruch ist nur scheinbar: E-58 regelt die Untergrenze 10.11, das Ziel ist 12.3 (bzw. 11.8, falls 12.3 keine LTS ist). **Offen:** Verfügbarkeit des Slugs `course-captain` auf WordPress.org prüfen (OP-20-1, kein Internetzugriff).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-195** | PHP-Untergrenze (ersetzt die Empfehlung in E-57) | **PHP 8.3**, getestet 8.3/8.4/8.5. Begründung: 8.2 bekommt laut Modellwissen ab 01.01.2027 keine Sicherheitsupdates, R1 erscheint frühestens 2027. Vor R1-GATE auf php.net verifizieren | R0-20 D-20-01 | R1-01 |
| E-196 | Lizenzen für kommerzielle Plugins in den Kompatibilitätstests (WP Rocket, Elementor Pro u. a.) | **Stellt der Auftraggeber**; ohne Lizenz wird die Kombination als „best effort“ geführt | R0-20 D-20-07 | R1-30 |
| E-197 | Öffentlicher URL-Slug für Kurse (`course`/`courses` sind von LifterLMS, Tutor, LearnDash belegt) | **Nur `cc_course` bekommt eine öffentliche URL**, Standard-Slug `kurs` (in den Einstellungen änderbar); Lernbereich `/lernen/` | R0-20 D-20-11 | R1-04, R1-37 |
| E-198 | DB-Query-Caches (z. B. W3TC-Datenbankcache) | **Nicht unterstützt**, mit Warnung im Systemstatus (Gefahr veralteter Zugriffsentscheidungen) | R0-20 D-20-06 | R1-25, R1-30 |

## 31. Traceability und Definition of Ready (aus R0-24)

Technisch festgelegt: Die Verweise an den 40 Duplikaten im TODO-Register werden eingetragen (D24-9), es gibt keine gestaffelte Readiness (D24-8), PAR-13…15 für BS-19/23/24 werden in Kap. 38 ergänzt (D24-6). Korrekturen aus R0-24 §6.2: Die ADR-Nummern 007/008 in R0-19 kollidieren mit Kap. 28.2 und werden in R0-19 umbenannt. Webhook-Replay antwortet einheitlich `202 duplicate` (RBAC-093/SEC-026 angepasst, RBAC-093 Ziel R3). E-190 blockiert R3-18, nicht R1-01/R1-39. Tests werden per `@group R1-xx` je Task auswählbar.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-199 | Eigene R2-Task für die Fragetypen Zuordnung, Sortieren und Lückentext (E-69) | **Ja, neue R2-08** „Zusätzliche neutrale Fragetypen“ (Voraussetzung R2-04) | R0-24 D24-1 | R2 |
| E-200 | XLSX-Fragenimport (LB-Werkzeug außerhalb des Plugins) | **R4-Pool**; R1 importiert nur cc-package | R0-24 D24-2 | R1-41 |
| E-201 | Timeout für Grants im Zustand `pending` | **24 h**, danach `failed` mit Grund `pending_timeout`, Support-Hinweis und Event | R0-24 D24-3 | R1-13, R3-02 |
| E-202 | Suite-Navigationsmuster | **Eigenes Course-Captain-Hauptmenü**, Suite-Status als Unterseite „Integrationen“; gemeinsames Suite-Menü frühestens mit R3-16 | R0-24 D24-4 | R1-32, R3-16 |
| E-203 | Mitgliedschaften (Membership) als Zugangsweg | **Kein eigener Vertrag**: Mitgliedschaft ist eine Grant-Quelle über den GrantSourceAdapter, Adapter erst in R3 | R0-24 D24-5 | R1-43, R3 |
| **E-204** | Wer besetzt die Reviewer-Rollen (Technik-Lead, Architektur, Security, Barrierefreiheit, Betrieb, Produkt)? | **Der Auftraggeber benennt je Rolle eine Person und eine Vertretung**; Vier-Augen-Prinzip, Autor ≠ Reviewer | R0-24 D24-7 | alle R1-Tasks (DoR) |

## 32. WordPress.org-Distribution (aus R0-35)

WordPress.org-Details beruhen auf Modellwissen und werden über RC-001 vor R1-39 geprüft.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-205 | Ersatz-Slug und Zeitpunkt der Einreichung bei WordPress.org (`course-captain` noch ungeprüft) | **Slug vor R1-Start prüfen und früh einreichen**; Ersatz `course-captain-lms` | R0-35 D35-1 | R1-39 |
| **E-206** | WordPress.org-Konten, Committer und Herstellerangaben | **Organisationskonto**, mindestens zwei Committer mit 2FA | R0-35 D35-2 | R1-39 |
| E-207 | Präfix: `cc_` hat nur 3 Zeichen, das Review verlangt laut Modellwissen mindestens 4 | **`ccap_`** für CPTs, Caps, Rollen, Cron, Meta und Tabellen (revidiert D-20-03/R0-19 §1.2; vor R1-01 prüfen) | R0-35 D35-3 | R1-39 |
| E-208 | Deutsche Übersetzung | **Sprachpaket über translate.wordpress.org**, bis zur Freigabe zusätzlich im ZIP | R0-35 D35-4 | R1-39 |
| E-209 | Erste öffentliche Versionsnummer | **1.0.0** | R0-35 D35-5 | R1-39 |
| E-210 | Telemetrie / Nutzungsstatistik | **Keine** | R0-35 D35-6 | R1-39 |
| **E-211** | Sicherheitsmeldungen: Kanal, Fristen, unterstützte Versionen | **Eigene Sicherheitsadresse**, Erstreaktion ≤ 72 h, Fix für die aktuelle Minor-Version | R0-35 D35-7 | R1-39 |
| **E-212** | Wer betreut das wp.org-Forum, wo läuft Pro-Support? | **Auftraggeber benennt eine Person**; Pro-Support über eigenen Kanal | R0-35 D35-8 | R1-39 |
| E-213 | Lizenz des Pro-Add-ons | **GPL-2.0-or-later** | R0-35 D35-9 | R1-39 |
| E-214 | Live Preview auf WordPress.org | **Erst ab R2-03** | R0-35 D35-10 | R1-39 |

## 33. Settings-Register und Benachrichtigungen (aus R0-27)

Technische Korrekturen aus R0-27 (T27-1…8) sind übernommen, u. a. Optionsnamen `course_captain_*` in R0-06/R0-16 und kein PDF-Link in Free-Mails (E-96).

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-215 | Aufbewahrung: Inbox/Outbox 90 Tage (E-116) und Event-Log 30 Tage (E-119) – Widerspruch? Und welche Frist für das Benachrichtigungsprotokoll? | **Kein echter Widerspruch:** Inbox und zugestellte Outbox-Einträge 90 Tage; Events ohne Abonnent 30 Tage; Benachrichtigungsprotokoll 90 Tage | R0-27 D27-1 | R1-21, R1-31 |
| E-216 | Welche Mails sind Pflicht (nicht abbestellbar), welche informativ? | **Pflicht:** Claim/Einladung, Sicherheits- und Kontomails, Datenschutzanträge; alle übrigen abbestellbar (Tabelle R0-27 §3.2) | R0-27 D27-2 | R1-21, R1-31 |
| E-217 | Mail „Zugang abgelaufen“ in Free | **Vorhanden, standardmäßig aus**, ohne Kauf- oder Verlängerungslink | R0-27 D27-3 | R1-21, R1-31 |
| E-218 | Versand-Grenzwerte | **Retry 5×** (5 min, 30 min, 2 h, 12 h); max. 10 Mails je Empfänger und 24 h; 3 Neuversendungen je Einladung; 5 Testmails je Admin und Stunde | R0-27 D27-4 | R1-21, R1-31 |
| E-219 | Eigener Absender für Course-Captain-Mails | **Optionale Felder Name/Adresse**, leer = WordPress-Standard | R0-27 D27-5 | R1-21, R1-31 |
| E-220 | Slug-Änderung (Lernbereich, Kurs): alte Links auf Zertifikaten und in Mails | **Frühere Slugs dauerhaft merken und per 301 weiterleiten**, solange keine andere Seite den alten Slug belegt | R0-27 D27-6 | R1-21, R1-31 |
| E-221 | Rate-Limits im UI änderbar? | **Nein, nur per Filter**; die wirksamen Werte werden im Tab „Erweitert“ angezeigt | R0-27 D27-7 | R1-21, R1-31 |
| E-222 | Gruppen-Grundfunktion standardmäßig an? | **Aus**, im Setup-Assistenten aktivierbar | R0-27 D27-8 | R1-21, R1-31 |
| E-223 | Automatischer Datenexport nach bestätigtem Datenschutzantrag | **An** (LB-Parität), Download-Link an die bestätigte Adresse | R0-27 D27-9 | R1-21, R1-31 |
| E-224 | Content-Security-Policy für Course-Captain-Antworten | **Erzwingen (`enforce`)**, Umschalten auf `report_only` mit Bestätigung | R0-27 D27-10 | R1-21, R1-31 |

## 34. Settings-Vererbung (aus R0-28)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-225 | Wirkt eine globale Sperre auch auf bereits veröffentlichte Prüfungsregeln? | **Ab dem nächsten Versuchsstart**; laufende Versuche bleiben unverändert | R0-28 D28-1 | R1-33 |
| E-226 | Sammel-Reset von Kurs-Overrides auf „erben“ in R1? | **Ja**, nur in Entwürfen, mit Rückgängig | R0-28 D28-2 | R1-33 |
| E-227 | Geerbte Werte bei einer neuen Prüfungsregel-Version neu auflösen? | **Ja**, Änderung wird im Veröffentlichungs-Diff angezeigt | R0-28 D28-3 | R1-33 |
| E-228 | Importierte Prüfungsregeln: Werte erben oder explizit übernehmen? | **Explizit übernehmen**, damit die Prüfung gleich bleibt | R0-28 D28-4 | R1-33 |
| E-229 | Kurs-Ebene für Prüfungseinstellungen (`exams.*`)? (Widerspruch R0-08 §4.5 / R0-27) | **Nicht in R1**: Prüfungseinstellungen nur global und je Prüfungsregel | R0-28 D28-5 | R1-33 |
| E-230 | Gehören Sperren zum Tab-Reset und zum Settings-Export? | **Ja** | R0-28 D28-6 | R1-33 |

## 35. Gruppen und Zertifikate Free/Pro (aus R0-29)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-231 | Gruppen-Auswertung in Free (E-17: Reporting Pro; R0-07/R0-19 sehen einen Gruppenbericht in R1) | **Nur ein Gruppenfilter im Basisbericht** in Free; eigene Gruppenberichte in Pro | R0-29 D29-1 | R1-35, R1-44, R3-08 |
| **E-232** | Dürfen Gruppenbesitzer/Delegierte den Lernfortschritt der Mitglieder sehen? (Konzept 35.1: Käufer sieht keine Lernleistungen) | **Nur in Pro als Opt-in-Gruppeneinstellung**, nur Fortschritt und Abschluss, nie Antworten oder Punkte | R0-29 D29-2 | R1-35, R1-44, R3-08 |
| E-233 | Massenimport: Konten anlegen oder Plätze direkt zuweisen? | **Nur Einladungen erzeugen**, keine Konten | R0-29 D29-3 | R1-35, R1-44, R3-08 |
| E-234 | Umbuchen eines Platzes ohne neuen Claim (Pro) | **Nur innerhalb derselben Stammgruppe** | R0-29 D29-4 | R1-35, R1-44, R3-08 |
| E-235 | Sammel-Neuausstellung von Zertifikaten (Pro) | **Layout-Revision**; der alte Link bleibt gültig und zeigt die neue Fassung | R0-29 D29-5 | R1-35, R1-44, R3-08 |
| E-236 | Öffentliche Verifikation: Initialen und Ergebnis anzeigen? | **Nein**, weder Initialen noch Ergebnis (präzisiert E-97) | R0-29 D29-6 | R1-35, R1-44, R3-08 |
| E-237 | Wer ernennt Delegierte einer Gruppe (Pro)? | **Besitzer und Admins** | R0-29 D29-7 | R1-35, R1-44, R3-08 |
| E-238 | PDF-Technik und externer Verifikationsdienst | **Kein externer Dienst.** Findet der Technik-Spike keine Bibliothek für getaggte PDFs, liefert Pro kein PDF (HTML/Druck bleibt) | R0-29 D29-8 | R1-35, R1-44, R3-08 |

## 36. Datenschutz- und Sicherheitsdefaults (aus R0-31)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| **E-239** | Phase und Task für das Härtungsmodul (Beschluss E-10) | **Neue Task R1-45 „Härtungsmodul“ in Free** | R0-31 D31-1 | R1-34, R1-45 |
| E-240 | Standardmodus der Härtungsfunktionen | **`auto`**: hält sich vollständig zurück, wenn ein Security-Plugin erkannt wird; sonst aktiv. Je Funktion `auto | force | off` | R0-31 D31-2 | R1-34, R1-45 |
| E-241 | Umfang über E-10 hinaus | **Registrierungslimit und Geräte-Cookie ja**; Schutz gegen User-Enumeration nur als Opt-in | R0-31 D31-3 | R1-34, R1-45 |
| E-242 | Notausgang, wenn das Login fail-closed sperrt | **Konstante `COURSE_CAPTAIN_HARDENING` in wp-config.php** schaltet ab; bekannte Geräte (Cookie) dürfen weiter | R0-31 D31-4 | R1-34, R1-45 |
| E-243 | Fristen für Daten ohne bisherige Regel | **Beendete Grants 10 Jahre, entfernte Plätze 365 Tage, geschlossene Gruppen 3 Jahre, aufgehobene Lernsperren 30 Tage, Exportdateien 24 h** | R0-31 D31-5 | R1-34, R1-45 |
| E-244 | Definition „Kursende“ (Fristbeginn in E-51) | **Späterer von: letzter aktiver Grant endet oder letzte Aktivität im Kurs** | R0-31 D31-6 | R1-34, R1-45 |
| E-245 | Frist über den Default hinaus verlängern | **Nur mit Pflichtbegründung und Audit** | R0-31 D31-7 | R1-34, R1-45 |
| E-246 | Consent-Kategorie für externe Medien (R0-10 konfigurierbar, R0-27 ohne Feld) | **Neues Feld `privacy.consent_category`**, Default `marketing` | R0-31 D31-8 | R1-34, R1-45 |

## 37. Kurs-SEO (aus R0-33)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-247 | Öffentliche, von Suchmaschinen indexierbare Lektionen in R1? | **Nein**; Schnupperzugang (E-15) erfordert Login | R0-33 D33-1 | R1-37 |
| E-248 | Strukturierte Daten (schema.org Course) standardmäßig? | **Aus**, einschaltbar | R0-33 D33-2 | R1-37 |
| E-249 | Kurs-Sichtbarkeit „nicht gelistet“ | **Einführen**, Default „gelistet“ | R0-33 D33-3 | R1-37 |
| E-250 | URL eines archivierten Kurses | **404** | R0-33 D33-4 | R1-37 |
| E-251 | Öffentliche Kategorie-/Schlagwort-Archive in R1? | **Nein** | R0-33 D33-5 | R1-37 |
| E-252 | Trainername auf der Kursseite und im Schema | **Standardmäßig aus**, je Kurs einschaltbar | R0-33 D33-6 | R1-37 |
| E-253 | Fremde Suchindex-Plugins (z. B. Relevanssi) | **Course-Captain-Typen über deren Filter ausschließen** plus Systemstatus-Warnung; Relevanssi getestet, andere best effort | R0-33 D33-7 | R1-37 |

## 38. Integrationsstatus (aus R0-34)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-254 | Lesende Integrationsanzeige in R1: Systemstatus (E-185) oder Unterseite „Integrationen“ (E-202)? | **Unterseite schon in R1, nur lesend** | R0-34 D34-1 | R1-38, R3-10, R3-16 |
| E-255 | Wer darf den Integrationsstatus sehen? | **Auch `cc_support` und Kursmanager** (lesend) | R0-34 D34-2 | R1-38, R3-10, R3-16 |
| E-256 | Partner ohne veröffentlichten Vertrag bzw. nicht installierte Partner anzeigen? | **Erkannte Partner anzeigen**, mit Hinweis „kein Vertrag verfügbar“; nicht installierte nicht bewerben (E-100) | R0-34 D34-3 | R1-38, R3-10, R3-16 |
| E-257 | Alarm-Mail an Admins, wenn eine Integration `failed` ist (R3) | **Ja**, gebündelt höchstens einmal je 24 h | R0-34 D34-5 | R1-38, R3-10, R3-16 |
| E-258 | Offene (noch nicht zugestellte) Zustellungen und Aufbewahrungsfristen | **Offene Zustellungen höchstens 30 Tage**, danach Dead-Letter mit Grund `retention` | R0-34 D34-6 | R1-38, R3-10, R3-16 |
| E-259 | Übernahme einer Course-Aktion durch einen Partner (z. B. Workflow übernimmt einen Mailtyp) | **Erst in R3**, nur mit sichtbarem Hinweis im Admin und Abschaltmöglichkeit | R0-34 D34-8 | R1-38, R3-10, R3-16 |

## 39. Admin-Menü und Setup (aus R0-30)

D30-1 (Task R1-45 für die Härtung) ist identisch mit E-239.

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-260 | Härtung: Standard ohne Bestätigung des Admins (Widerspruch zu E-240 `auto`) | **Alles aus, bis der Admin im Assistenten oder Tab speichert**; der Assistent schlägt „an“ vor (außer bei erkanntem Security-Plugin), danach gilt `auto` (E-240) | R0-30 D30-2 | R1-32, R1-45 |
| E-261 | Umfang der Härtung in R1 | **Login-Limit, Reset-Limit, bekanntes Gerät, XML-RPC, 4 Security-Header**; übrige LB-Funktionen (Enumeration, Anwendungspasswörter) in den R4-Pool (ergänzt E-241) | R0-30 D30-3 | R1-32, R1-45 |
| E-262 | Ort der Härtungs-Einstellungen | **Eigener 11. Tab „Website-Härtung“** | R0-30 D30-4 | R1-32, R1-45 |
| E-263 | Aussperren bei fail-closed, wenn der Zählerspeicher ausfällt | **Login auf bekannten Geräten bleibt möglich** + Notausschalter per Konstante und WP-CLI (ergänzt E-242) | R0-30 D30-5 | R1-32, R1-45 |
| E-264 | Fehlende Menüplätze (Kurs-FAQ, Tipps, Medien, Protokoll, Rechte) | **Bereichsnavigation innerhalb bestehender Menüpunkte**; Protokoll unter Systemstatus | R0-30 D30-6 | R1-32, R1-45 |
| E-265 | Menüpunkt „Gruppen“ bei ausgeschalteten Gruppen | **Ausblenden**, solange aus und keine Gruppe existiert | R0-30 D30-7 | R1-32, R1-45 |
| E-266 | Setup abschließen trotz offener Blocker (z. B. Dateischutz) | **Erlaubt** mit Status „abgeschlossen mit Hinweisen“; Blocker bleiben sichtbar, geschützte Medien werden weiter nicht ausgeliefert | R0-30 D30-8 | R1-32, R1-45 |
| E-267 | Einschreibemodus „öffentlich“ (ganze Kurse ohne Konto/Grant, Kap. 16.1) | **Entfällt in R1**: nur „manuell“ und „Selbstanmeldung“; Gäste sehen nur den Schnupperbereich (E-15) | R0-30 D30-9 | R1-32, R1-45 |

## 40. Lizenzclient-Grenze (aus R0-39)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-268 | Werden Lösungserklärungen (Pro, E-20) nach Lizenzende weiter ausgeliefert? | **Ja, eingefroren** wie bei E-94; neue Erklärungen lassen sich nicht mehr anlegen | R0-39 D39-1 | R3-08, R3-15, R3-18 |
| E-269 | Erklärungsfeld im Free-Frageneditor | **Ausblenden**, vorhandene Texte bleiben gespeichert | R0-39 D39-2 | R3-08, R3-15, R3-18 |
| E-270 | Lizenz `suspended`/`revoked` | **Wie `expired`** behandeln (eingefroren) | R0-39 D39-3 | R3-08, R3-15, R3-18 |
| E-271 | Automatisch angelegte Woo-Produkte (E-34), wenn Pro deaktiviert wird | **Standardmäßig auf „privat“ setzen**, sonst kann gekauft werden, ohne dass ein Zugang entsteht | R0-39 D39-4 | R3-08, R3-15, R3-18 |
| E-272 | Signatur der Pro-Pakete (E-190): License Captain signiert die Update-Antwort samt SHA-256, nicht das ZIP | **Signierte Antwort + SHA-256 erfüllt E-190**, ergänzt um eine Build-Attestierung | R0-39 D39-5 | R3-08, R3-15, R3-18 |
| **E-273** | Wo wird das Pro-Add-on gebaut? | **Eigenes privates Repository `course-captain-pro`** (captain-pro ist für mich nicht prüfbar); alternativ in captain-pro, wenn du Zugriff gibst | R0-39 D39-6 | R3-08, R3-15, R3-18 |
| E-274 | Welche Free-Versionen unterstützt Pro? | **Aktuelle und vorige Free-Minor** | R0-39 D39-7 | R3-08, R3-15, R3-18 |

## 41. Finanzielle Suite-Ereignisse (aus R0-40)

| ID | Frage | Empfehlung | Herkunft | Blockiert |
|---|---|---|---|---|
| E-275 | Setzt ein verlorener Zahlungs-Dispute (Webhook) den Woo-Bestellstatus? | **Ja** (auf `refunded`/`cancelled`), damit auch Affiliate die Provision storniert | R0-40 D40-1 | R3-02…R3-05, R3-19 |
| E-276 | 24-h-Pending-Timeout (E-201) bei unbezahlten Woo-Bestellungen (z. B. Überweisung) | **Gilt nicht**; Grant entsteht erst bei Zahlung, so lange die Bestellung offen ist | R0-40 D40-2 | R3-02…R3-05, R3-19 |
| E-277 | Gutschein-Einlösung hängt länger als 24 h | **Reservierung freigeben, Grant `failed`**, Lernender bekommt Hinweis zum erneuten Einlösen | R0-40 D40-3 | R3-02…R3-05, R3-19 |
| E-278 | Guthaben (Restwert) über die Einlöse-API? | **Nein**, Kursgutscheine sind Zugangsgutscheine | R0-40 D40-4 | R3-02…R3-05, R3-19 |
| E-279 | Kursgutscheine zusätzlich im Woo-Warenkorb einlösbar? | **Nein**, nur über die Course-Einlösung | R0-40 D40-5 | R3-02…R3-05, R3-19 |
| E-280 | Preis automatisch angelegter Woo-Produkte (E-34) | **Pflegt der Shop in Woo**; Produkte entstehen als Entwurf | R0-40 D40-6 | R3-02…R3-05, R3-19 |
| E-281 | Mitgliederrabatt mit Rabattcodes kombinierbar? | **Nein**, der bessere Rabatt gilt | R0-40 D40-7 | R3-02…R3-05, R3-19 |
| E-282 | Kursprodukte einzeln oder als Menge (mehrere Plätze) verkaufen? | **Einzeln**; mehrere Plätze nur über Gruppenprodukte | R0-40 D40-8 | R3-02…R3-05, R3-19 |
| E-283 | Manuelle Support-Aktion „Gutscheinwert zurückgeben“ | **Ja**, mit Begründung und Audit | R0-40 D40-9 | R3-02…R3-05, R3-19 |
| E-284 | Lernbeginn als Vermerk an der Woo-Bestellposition (Widerrufsrecht) | **Ja**, Zeitpunkt des ersten Lernzugriffs wird vermerkt | R0-40 D40-10 | R3-02…R3-05, R3-19 |

## MINVER-1. Einheitliche Mindestversionen der Captain-Plugins (17.11.2026)

| ID | Frage | Beschluss | Herkunft | Wirkung |
|---|---|---|---|---|
| **MINVER-1** | Mindestversionen für alle Captain-Plugins, Pro-Add-ons und Connectoren | **PHP 8.5+** (8.6 experimentell in der CI), **WordPress 7.0+**, WooCommerce 11.2.2+ (wo genutzt, R3; 11.2.0 übernimmt Bestell-/Zahlungsdaten eines früheren Store-API-Checkouts im selben PHP-Prozess, behoben in 11.2.2), **MySQL 9.7+ / MariaDB 12.3+**; ältere Datenbankserver ab der harten Untergrenze (MariaDB 10.6 / MySQL 8.0, E-08) nur mit Warnung im Systemstatus, keine Sperre | Inhaberin, 17.11.2026 (suiteweit abgestimmt) | **Nachtrag 17.11.2026:** MariaDB ≥ 11.6.2 hat `innodb_snapshot_isolation = ON` als Standard (Lesen + späteres `SELECT … FOR UPDATE` auf eine geänderte Zeile → Fehler 1020, Rollback); `Database::transaction()` schaltet die Variable je Verbindung aus und wiederholt 1020 wie einen Deadlock (MySQL 9.7 nicht betroffen). Ersetzt E-195 (PHP 8.3) und die „unterstützt ab“-Werte aus E-58 (MariaDB 10.11 / MySQL 8.4); R0-20 §1.2 und R0-18 §1.3 sind entsprechend zu lesen. Umsetzung: `Requirements`, Plugin-Kopf, `readme.txt`, `composer.json`, PHPCS/PHPStan-Zielversion, CI-Matrix (M-Z, M-U, M-M9, M-M best effort, J-17b PHP 8.4) |

## Inhaber-Entscheidungen 24.11.2026

Antworten der Inhaberin auf die offenen Klärungen aus den Nachweisen R1-xx, SET-CC-* und dem Protokollentwurf R1-GATE §7 (D1–D19 der Abstimmung vom 24.11.2026). „Beibehalten“ heißt: der umgesetzte Stand gilt, die Abweichung zur Spezifikation ist freigegeben.

| ID | Frage | Entscheidung | Herkunft | Betrifft (TODO/Spec) |
|---|---|---|---|---|
| E-350 | Aufbewahrungsfristen einstellbar bauen? Wo liegen `error_log_days`/`debug_file_days`? Wie lange werden Import-Paketkopien aufbewahrt (GM-131/RT-26 „aktiv + jüngstes Rollback-Ziel“ gegen R0-10 §3.6 „aktiv + 2 weitere“)? | **Bauen:** alle 21 Schlüssel nach R0-27 §1.4 unter `privacy.retention`, Filter `course_captain_retention_days`, Vorschau der Löschmengen, Werte als „Rechtsprüfung“ gekennzeichnet. `advanced.error_log_days`/`advanced.debug_file_days` wandern mit Migration nach `privacy.retention`. Paketkopien erhalten einen eigenen Aufbewahrungsschlüssel; Vorgabe = die kürzere Regel aus GM-131 und R0-10 §3.6 | Inhaberin 24.11.2026 (D1) | SET-CC-02, SET-CC-22; R0-27 §1.4; R0-31 RT-26; R0-10 §3.6; R1-17 A-2; SET-CC-mail-felder „Hinweis/Offen“ |
| E-351 | Dürfen Karteikarten in Prüfungen und bewerteten Quizzen gezogen werden (B-03)? | **Nein, nie:** Karteikarten sind aus Prüfungen und bewerteten Quizzen immer ausgeschlossen (Blueprint, feste Bögen/Varianten, Modulpool-Quiz); der Validator warnt, wenn ein Pool nur Karteikarten enthält | Inhaberin 24.11.2026 (D2) | B-03; R1-29 AG-6; R0-08 §3/§6.3; R0-22 (Validatorhinweis); UI-F5 |
| E-352 | Debug-Fenster: R0-13 DL-1 nennt höchstens 24 h, umgesetzt sind 7 Tage | **Beibehalten:** Protokollstufe `info`/`debug` fällt nach 7 Tagen automatisch auf den Standard zurück | Inhaberin 24.11.2026 (D3) | SET-CC-22; R0-13 DL-1; SET-CC-mail-felder „Hinweis/Offen“ |
| E-353 | Zählen Lektionen eines ausgeschalteten Moduls (Zertifikate/Abgaben/Karteikarten) weiter für den Kursabschluss? | **Beibehalten:** ja, sie zählen weiter; nichts wird still neu bewertet | Inhaberin 24.11.2026 (D4) | SET-CC-24; SET-CC-regeln-module „Noch offen“ |
| E-354 | Standard-Freischaltplan zusätzlich je Kurs übersteuerbar? | **Beibehalten:** `enrollment.default_drip_days` nur websiteweit | Inhaberin 24.11.2026 (D5) | SET-CC-25; R0-28 |
| E-355 | VAL-142 bei ausgeschaltetem `display.require_captions` | **Beibehalten:** Video ohne Untertitelspur ergibt einen Hinweis (`notice`), mit eingeschalteter Einstellung einen Blocker | Inhaberin 24.11.2026 (D6) | SET-CC-18, UI-F8; R0-22 VAL-142; SET-CC-pro-grenze-pruefung P1-F05 |
| E-356 | Gilt das Einladungsbudget auch für Administratoren? | **Beibehalten:** ja, das Budget sperrt auch Administratoren | Inhaberin 24.11.2026 (D7) | UI-F1 (F3.7); E-348 |
| E-357 | Rechte-Validatorregeln und Rechtefelder im Import | **Bauen:** Validatorregeln VAL-100…105 (R0-22/R0-38) und Import der `rights`-Felder von Kurs und Modul nach `_ccap_rights`; Verweis auf die Seite „Rechte & Freigabe“ | Inhaberin 24.11.2026 (D8) | R0-22 VAL-100…105; R0-38 §3.2; R0-10 §2.2; UI-F8 |
| E-358 | Risiko-Bestätigung des Login-Limits (RC-14): R0-30 „beim Einschalten“, R0-27/R0-31 „bei `force` und `off`“ | **Beibehalten:** Bestätigung beim Einschalten **und** bei `force`/Abschalten | Inhaberin 24.11.2026 (D9) | R1-32 A-2; R1-45; R0-27/R0-30/R0-31 RC-14 |
| E-359 | Slug-Kollision des Lernbereichs/Kursslugs mit einer bestehenden Seite | **Beibehalten:** harter Feldfehler mit Alternativvorschlag, kein Speichern | Inhaberin 24.11.2026 (D10) | R1-30 F-06 (F4.1); R1-32 F-02…F-05 |
| E-360 | Können beendete Gruppen wieder eingesetzt werden (R1-13 A-4, R1-35 A-7)? | **Ja, durch Administratoren mit Begründung:** neue Quellrevision, Audit; Plätze und Grants werden wieder aktiv, soweit sie noch gültig sind | Inhaberin 24.11.2026 (D11) | R1-35 A-7; R1-13 A-4; R0-09 §4 |
| E-361 | Audit-Pseudonymisierung durch den Eraser bricht die Hash-Kette (RT-23) | **Kette über Pseudonym:** die Hash-Kette läuft über das Pseudonym; der Personenbezug liegt nur in einer getrennten Zuordnung, die bei Löschung entfernt wird; die Kette bleibt gültig | Inhaberin 24.11.2026 (D12) | R1-17 A-1; R0-31 RT-23; R0-13 §4.4; AG-07 J-01 |
| E-362 | GM-178: Klemmung (`500 → 90`) wie im Original oder Ablehnung nach R0-27 S-5? | **Beibehalten:** Werte außerhalb des Bereichs werden mit feldnahem Fehler abgelehnt („alles oder nichts“) | Inhaberin 24.11.2026 (D13) | GM-178; R1-31 A-1; R0-27 S-5; R0-05 |
| E-363 | Darf der Kursmanager die Support-Rolle vergeben (R0-07 §3.5 Nr. 3 gegen „nie Caps über dem eigenen Satz“)? | **Beibehalten:** die Support-Rolle vergeben nur Administratoren | Inhaberin 24.11.2026 (D14) | R1-03 A-1; R0-07 §3.5; R1-GATE §7 |
| E-364 | GM-180 `default_access` | **Erledigt:** die Standard-Zugangsdauer liegt als `enrollment.default_access_days` im Tab Einschreibung; Zugang weiter nur über Grants (bestätigt E-334) | Inhaberin 24.11.2026 (D15) | GM-180; R1-31 A-2; E-334; R1-18 |
| E-365 | Rollen-Tab im Einstellungs-Export/-Import | **Beibehalten:** Rollen nur per Opt-in exportiert; Import nur mit Hochrisiko-Bestätigung RC-07 | Inhaberin 24.11.2026 (D16) | R1-36 A-2; SET-CC-15 |
| E-366 | Setup-Assistent Schritt 7: leere Abschlussprüfung anlegen? | **Beibehalten:** keine leere Prüfung; Kursentwurf mit Modul und Lektion, Prüfungsregel-Entwurf über den Prüfungseditor | Inhaberin 24.11.2026 (D17) | R1-32 A-9; R0-30 Schritt 7, ADM-034 |
| E-367 | Multisite: automatische Löschung von Konten | **Beibehalten:** automatische Löschung entfernt das Konto nur von der Site und löscht deren Course-Captain-Daten; netzweites Löschen bleibt dem Netzwerk-Admin | Inhaberin 24.11.2026 (D18) | R1-34 A-8; R0-25 |
| E-368 | Ist R1 freigegeben, darf R2 beginnen? | **Nein:** R1 ist noch nicht freigegeben; keine R2-Arbeit | Inhaberin 24.11.2026 (D19) | R1-GATE; R2-01…R2-05 |

## Inhaber-Entscheidungen 25.11.2026

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-369 | Netzwerkweite Nutzer-Metadaten `ccap_notice_state`, `ccap_certificate_name_public` (MS-R-05) | **Beide pro Website** speichern (User-Option je Site) mit Migration der bestehenden Werte | Inhaberin 25.11.2026 | MS-R-05, MS-008 |
| E-370 | Datenschutz-Löschung ohne Kontolöschung: Fragenautor leeren? | **Ja:** `ccap_question.author_user_id` wird geleert, die Frage bleibt (bestätigt PRIV-003-Umsetzung) | Inhaberin 25.11.2026 | PRIV-001/003 |
| E-371 | Zugangsende inklusiv oder exklusiv (GRANT-014) | **Inklusiv:** Zugang gilt bis einschließlich `valid_until` (`now <= valid_until`); Code wird angepasst | Inhaberin 25.11.2026 | GRANT-014, R0-09, R0-07 B-6 |
| E-372 | Begründung bei Korrekturaktionen (SUP-007) | **Pflicht, mindestens 10 Zeichen** für alle Korrekturaktionen, im Audit gespeichert | Inhaberin 25.11.2026 | SUP-007 |
| E-373 | Nicht angemeldet bei geschützter Datei (MED-001) | **Weiterleitung zur Anmeldung** mit Rücksprung bei Browser-Aufruf; REST/API weiter `401` | Inhaberin 25.11.2026 | MED-001, R0-10 §4 |
| E-374 | Drip für geschützte Dateien (E-27) | **Ja:** Dateien eines per Drip gesperrten Moduls bleiben gesperrt | Inhaberin 25.11.2026 | E-27, R0-10 §4.3 |
| E-375 | Medien in Prüfungsfragen (MED-004) | **Nur der laufende Versuch:** in Prüfungen nur die Person mit laufendem Versuch; im Übungsmodus normaler Kurszugang | Inhaberin 25.11.2026 | MED-004, R1-20 |
| E-376 | Lösungsmedien (MED-005) | **Jetzt bauen:** Medienrolle `solution`, Auslieferung erst nach Freigabe der Rückmeldung | Inhaberin 25.11.2026 | MED-005 |
| E-377 | Serverseitige Dateiauslieferung (MED-016) | **Nur Filter** `course_captain_protected_file_sendfile` ohne Einstellung; Standard PHP-Auslieferung | Inhaberin 25.11.2026 | MED-016, R0-19 |
| E-378 | HTML-Filter-Warnung im Trockenlauf (IMP-016) | **Ja:** Trockenlauf listet je Objekt, was der Filter entfernen würde | Inhaberin 25.11.2026 | IMP-016, R0-10 §3.2 V6 |
| E-379 | Aktivierung Fragen + Kursrevision (IMP-024) | **Eine Transaktion je Kurs** wie R0-10 §3.4 (ersetzt die getrennte Phase aus E-50) | Inhaberin 25.11.2026 | IMP-024, E-50 |
| E-380 | Rollback während laufendem Import (IMP-027) | **Ablehnen**, solange ein anderer Import läuft | Inhaberin 25.11.2026 | IMP-027 |
| E-381 | Konflikt: Paketfassung übernehmen (IMP-028) | **Ja:** Wahl je Objekt und global bei der Freigabe, Audit je Übernahme; Standard bleibt „lokal gewinnt“ | Inhaberin 25.11.2026 | IMP-028, E-63 |
| E-382 | Export-Umfang (IMP-030) | **Medien und Prüfungsvorlagen exportieren** (R0-10 §6.1); kein Abgleich per UID beim Reimport | Inhaberin 25.11.2026 | IMP-030, R0-10 §6.1 |
| E-383 | E1 Zustimmung zum sofortigen Beginn/Widerruf (SET-CC-03) | **Neutrales Kästchen im Kern** + Kassentext im Add-on; Text mit Rechtsprüfung (bis dahin „ungeprüft“) | Inhaberin 25.11.2026 (Q1) | SET-CC-03 |
| E-384 | E3 Zertifikatsnummer (SET-CC-08) | **Frei einstellbar** mit Platzhaltern `{YEAR}` `{SEQ}` | Inhaberin 25.11.2026 (Q2) | SET-CC-08 |
| E-385 | E4 EU-Profil externe Videos (SET-CC-07) | **`click_to_load` als Vorschlag** im EU-Profil; Betreiber kann in den Einstellungen auf `always_load` umstellen | Inhaberin 25.11.2026 (Q3) | SET-CC-07, E-45a |
| E-386 | E7 Altersgrenze (SET-CC-17/07) | **Ohne Standard**; der Betreiber legt sie fest | Inhaberin 25.11.2026 (Q4) | SET-CC-17, SET-CC-07 |
| E-387 | E5 Rechte im Lizenzkatalog (SET-CC-05) | **Einzeln reservieren** (Umsetzung im Lizenz-/Add-on-Repository) | Inhaberin 25.11.2026 (Q5) | SET-CC-05 |
| E-388 | W-14 überschrittene Query-Budgets OP-01/03/04/05/06 | **Als Abweichung freigegeben**; aktuelle Werte sind die Regressionsgrenze | Inhaberin 25.11.2026 (Q6) | R1-22 B-3, C-6 |
| E-389 | W-09 Medien- und Blueprint-Import | **Wird gebaut** (E-382); keine Teilumfangsfreigabe nötig | Inhaberin 25.11.2026 (Q7) | C-3, R1-18 |
| E-390 | W-06 Prüfrolle Referenzlauf E-328 | **Variante B: die Inhaberin führt den Referenzlauf selbst durch** | Inhaberin 25.11.2026 (Q8) | R1-18, B-1 |
| E-391 | W-12 fehlende Oberflächen vor der Usability-Abnahme | **Bauen**: alle für die ★-Aufgaben nötigen Oberflächen vor R1-29 | Inhaberin 25.11.2026 (Q9) | B-4, B-9, B-10, C-11 |
| E-392 | R1-GATE §7 offene Klärungen | **Alle Vorschläge übernehmen** (Prüfungspuffer beim Abmelden leeren; Rest backup-check als Folgeaufgabe; Einladungsseite mit Besitzer-Oberfläche; `installation_uuid` bei Aktivierung setzen; GM-190/Routennamen/Opt-in E-43/Antwort-IDs so lassen; `intl` als Systemvoraussetzung dokumentieren) | Inhaberin 25.11.2026 (Q10) | W-20 |
| E-393 | W-10 Usability-Abnahme R1-29 | **Zuerst KI-Agenten** (Heuristik-Review, axe/WCAG 2.2 AA, Tastatur-Durchgänge, skriptierte Aufgaben mit Screenshots), **danach eine kleine Runde mit Menschen** plus Screenreader-Prüfung (NVDA/VoiceOver) durch eine externe Person – letztere bleibt offen | Inhaberin 25.11.2026 (W-10) | R1-29, C-10, C-11 |
| E-394 | Externe Prüfungen in R1 | **Raus aus R1:** alles, was externe Prüfung oder externe Personen braucht, wird nach R1 verschoben (Abschnitt „Nach R1 / vor Verkaufsstart“ in der TODO): Rechtsprüfung AG-07/W-03 und Textprüfungen, Usability-Runde mit Menschen und Screenreader-Prüfung (R1-29), Praxis-Benchmark UX-090, Referenzlauf E-328 (W-05/W-07), Cloud-VM-Messungen (W-13), Sicherheitsadresse und WordPress.org-Konto (W-15) | Inhaberin 25.11.2026 | R1-GATE, R1-18, R1-29, AG-07, W-03…W-21 |
| E-395 | Prüfer/Review AG-05 | **Entfällt vorerst:** keine Benennung von Prüfern, kein Nachholreview, keine Prüfer-Unterschrift; Merge nach grünem Volltest auf drei Datenbanken | Inhaberin 25.11.2026 | AG-05, W-01, W-02, W-21, PR-Merges |
| E-396 | R1-Freigabe (ersetzt E-368) | **R1 freigegeben** mit dem technischen Stand; die verschobenen Punkte aus E-394 bleiben offen; **R2 und R3 starten jetzt** | Inhaberin 25.11.2026 | R1-GATE, R2-*, R3-* |

## Umsetzungsentscheidungen R2-01 (Claude, 30.11.2026)

Technische Entscheidungen bei der Umsetzung von R2-01 (Private Lernnotizen) im Rahmen von E-396; die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Entschieden von | Bezug |
|---|---|---|---|---|
| E-397 | Sichtbarkeit, Aufbewahrung und Grenzen der Lernnotizen (R2-01) | **Privat per Voreinstellung:** nur die verfassende Person liest, ändert, durchsucht und löscht ihre Notizen; Administratoren, Kursmanager und Trainer/innen sehen in Course Captain weder Inhalt noch Anzahl (kein Bericht, keine Verwaltungsroute, kein Audit-/Event-Eintrag; fremde UIDs → `404`). Ausweg nur über den eigenen Datenexport und den WordPress-Exporter. Neue Notizen brauchen Lernzugang zur Lektion; vorhandene bleiben nach Zugangsende les-, änder- und löschbar. **Aufbewahrung wie Favoriten** (neu RT-46 = RT-03 in R0-31 §2.1): bis zur Löschung durch die Person, Eraser oder Kontolöschung; kein Retention-Schritt, auch nicht RT-02. Notizen schützen ihre Lektion vor endgültigem Löschen (DeletionGuard). Grenzen: Klartext ≤ 10 000 Zeichen, ≤ 50 je Lektion, ≤ 2 000 je Person, 300 Schreibvorgänge je Stunde. Kein Modulschalter in R2-01 (Free F2, R0-11 BS-07). Schema 1.0.0 → **1.1.0** (Tabelle `ccap_note`, additiv, `COMPAT_MIN` bleibt 1.0.0) | Claude (R2-01) | R2-01, R0-11 BS-07, R0-17 §5, R0-31 RT-03/RT-46, R0-07 §4, E-396 |

## R2-03 · Kursvorlagen und Duplizieren (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung von R2-03 (Nachweis `docs/r2/R2-03-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-410 | Was kopiert „Kurs duplizieren“, und was ist mit fremden Inhalten? | **Tiefe Kopie als neuer Kursentwurf:** Kurs, Module, Lektionen und Kurs-FAQ als neue Beiträge mit neuen IDs/UIDs/Activity-UIDs und `_ccap_copied_from_uid`; Struktur, Voraussetzungen, Activity-Definitionen, Medienverknüpfungen, Zugangsregeln (frei/Drip/Probezugang), Bundle-Beziehungen, Kurseinstellungen, SEO- und Rechteangaben werden mitkopiert und auf die Kopien umgehängt; Prüfungsregeln (Entwurf/veröffentlicht) und feste Varianten werden **Entwürfe** der Kopie. **Fragen, Karteikarten und Medien werden geteilt, nicht kopiert** (Fragenbank mit eigenen Revisionen, R0-06; wie das Modul-/Lektionsduplikat aus R1-05). **Nie kopiert:** Kursrevisionen, Grants, Einschreibungen, Gruppen, Staff-Zuweisungen, Fortschritt, Versuche, Abgaben, Zertifikate, Notizen, Import-Zuordnungen, Audit; der Einschreibeschalter beginnt offen. Rechte: M-03 auf den Quellkurs **und** `ccap_edit_courses`. Kurse mit Kurs-/Modul-/Lektionsbeiträgen aus einer **fremden** Importquelle (R0-10 §2.2) werden mit `ccap_duplicate_foreign` (409) abgelehnt, weil die lokale Kopie die Auslieferungssperre fremder Inhalte verlöre; Reimporte eigener Exporte gelten als eigen | Claude (R2-03) | R2-03, R1-05, R0-07 M-03, R0-10 §2.2, R0-23 |
| E-411 | Wie kommen Starter-Vorlagen auf die Website? | **Als `cc-package` über den normalen Import** (Hochladen → V1–V5 → Trockenlauf → Freigabe → Import), zur Laufzeit aus neutralen Platzhaltertexten in der Website-Sprache gebaut; je Anlage eine eigene Quelle `cctpl-<vorlage>-<8 hex>` (jede Anlage ein neuer Kurs, spätere Importe archivieren nichts); Paket mit Installations-UUID und `rights.status = own` (eigener Inhalt). **Importer-Erweiterung:** ein Kursdatensatz mit `editorial_status` draft/review/approved wird geschrieben, aber nicht veröffentlicht (keine Revision, keine Validatorsperre, seine Prüfungsregeln bleiben Entwürfe; Batch-Statistik `draft_courses`), analog zu Fragen (R0-10 §1.3). Rechte wie beim Import: `ccap_import_content` + `ccap_publish_courses` (Kursmanager, Admin), auch für die reine Prüfung. Drei Strukturvorlagen statt fachlicher Vorlagen (Konzept 27.1 nennt Onboarding, Sprachen, IT, Weiterbildung – die Strukturvorlagen decken diese neutral ab, ohne Fachinhalt): „Strukturierter Kurs“, „Kurs mit Abschlussprüfung“ (Prüfung als Entwurf, Bestehensgrenze 50 % als ausdrücklich markierter Platzhalter, kein Code-Default im Sinne von INV-C-132), „Selbstlernkurs mit Karteikarten“; jede mit fünf neutralen Kurs-FAQ-Starttexten (E-16) über den Starter-Seeder (GM-189) | Claude (R2-03) | R2-03, E-16, E-102, R0-10 §1, GM-189 |

## R3-01 · Öffentliche Connector-Schnittstelle (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung von R3-01 im Rahmen von E-396 (Nachweis `docs/r3/R3-01-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-430 | Wo liegt der Connector-Vertrag, wenn E-38 Registry und öffentliche Events Pro zuordnet? | **Vertrag und neutrale Mechanik im Free-Kern, Connectoren außerhalb:** Interfaces (`Connector`, `GrantSourceConnector`, `EventSubscriber`), Registry mit Versionshandshake, Betreiberfreigabe, Befehle/Abfragen, Dedupe-Speicher und Diagnose sind lizenzfreier Andockpunkt nach FG-05 (R0-39: Pro ändert Free nur über `…_register_connectors_v1`). Der Kern liefert **keinen** Connector; ohne registrierten Connector ist das Free-Verhalten unverändert (kein Datenaustausch, keine Zustellung). WooCommerce-, Voucher-, Mitgliedschafts- und Webhook-Connectoren bleiben Pro (E-53, R3-02/R3-04/R3-20). Die globalen Funktionen `course_captain_grant_access_v1()` u. a. werden **nicht** angelegt (E-291 bleibt); Befehle gibt es nur über den bei der Registrierung ausgegebenen `ConnectorClient`, der an die Connector-ID gebunden ist. Die öffentlichen Hooks `course_captain_event_v1`/Aliase und die Pull-API bleiben Pro (R3-12); `supports('events.v1')` bleibt `false`, neu ist `connectors.v1` | Claude | R3-01, R3-02, R3-04, R3-20, R0-19 §5.7 |
| E-431 | Speicherung (Schema 1.2.0) | **Additiv:** neue Tabelle `ccap_integration` (eine Statuszeile je Connector: Zustand/Grund/seit, Prüfzeitpunkt, Versionen, Vertragsbereich, Freigabe mit Rolle statt Person, freigegebene Event-Klassen, letzte erfolgreiche Kommunikation mit Correlation-ID, letzter Fehler als JSON ohne Payload/Text). Singular statt `ccap_integrations` (R0-34 §2.6), weil alle Kerntabellen singular heißen; Secrets (E-87) sind nicht Teil von R3-01. `ccap_inbox_event` erhält `causation_id`, `object_ref`, `object_version`, `error_class`, `result` und zwei Indizes; Befehle stehen dort mit `event_id` = Idempotenzschlüssel, `event_type` = Befehlsname, `contract_version` = Befehlsschema. Die Inbox speichert **keine Payload** (nur Befehl, Objektreferenz `source_type:source_reference` und SHA-256 des Inhalts), also keine Personendaten; Aufbewahrung wie bisher `privacy.retention.inbox_days` (90 Tage, E-116) | Claude | R3-01, R0-06 §4.6, R0-34 §2.6, R0-17 |
| E-432 | Semantik von Idempotenz, Wiederholung und Reihenfolge | **Wie R0-19 §5.4 Nr. 9/10, präzisiert:** gleicher Schlüssel + gleicher Inhalt → gespeichertes Ergebnis mit `code: duplicate`, `replayed: true`, ohne Wirkung; anderer Inhalt → `ccap_idempotency_conflict`; fachlich abgelehnte Befehle (4xx) werden als derselbe Fehler wiederholt, wiederholbare Fehler (`ccap_temporarily_unavailable`, `ccap_db_busy`, `ccap_conflict`, interne Fehler) laufen beim nächsten Aufruf mit demselben Schlüssel erneut. Bearbeitung unter einer Sperre je Quellobjekt, Lease 60 s; die Grant-Wirkung bleibt über den `grant_source`-Schlüssel idempotent, deshalb genügt „mindestens einmal ausführen, höchstens einmal wirken“ (Inbox-Status und Grant liegen nicht in einer Transaktion). Out-of-order: optional `object_version` (Quellrevision); kleiner als die neueste verarbeitete derselben Quelle → `code: stale`, keine Wirkung; gleiche Version ist erlaubt (mehrere Positionen einer Revision). Der Pull-Weg `source.sync` nutzt zusätzlich `source_seq` des Reconcilers | Claude | R3-01, R3-03, R3-04, R0-40 §2/§6.1 |
| E-433 | Wann tauscht ein Connector Daten aus? | **Nur kompatibel und vom Betreiber freigegeben** (Kap. 33): Befehle, Abfragen `grants`/`command` und Event-Zustellungen erst nach `enable` (Cap `ccap_manage_integrations`, Audit, Rolle statt Person); `contract` ist schon nach dem Handshake abfragbar. Abschalten nimmt nichts zurück (R0-32 V4), offene Zustellungen enden als `skipped/disabled`. Event-Klassen über `personal_ref`/`access_state` hinaus nur mit eigener Freigabe (E-120). Der Zustand `failed/dead_letter_threshold` wird angezeigt, hält in R3-01 aber den Dispatcher nicht an (Pause/Stopp je Abonnent IA-05/AB-6 folgt mit R3-16); Befehle (z. B. Widerrufe nach Refund) bleiben dabei möglich, damit kein Zugang hängen bleibt | Claude | R3-01, R3-10, R3-16, R0-34 §2.3 |
| E-434 | Grenzen des Vertrags v1 | **Connector-ID** `^[a-z0-9][a-z0-9-]{0,47}$` (48 statt 64 Zeichen, weil die Zustellung `connector:<id>` in `subscriber_id varchar(64)` passen muss); **Fähigkeiten** in v1 nur `grant_source` und `event_subscriber` (übrige aus R0-19 §5.7 additiv später); unbekannte Fähigkeit → Registrierung abgelehnt; **Vertragsbereich** mit `>=`, `>`, `<=`, `<`, `=`, `^`, `~`, ungültig = inkompatibel; Befehlsschema Major `1`; Abfrage- und Statusschema `1.0`; Fehlerklassen nach R0-19 §6 plus `conflict` und `not_allowed` für Befehle | Claude | R3-01, R0-19 §1.6/§5.7 |

## R3-20 · Membership-Adapter (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung von R3-20 (Nachweis `docs/r3/R3-20-nachweis.md`); die Inhaberin kann sie jederzeit ändern. **Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur im privaten Repository `hastla007/captain-pro` als Add-on `addons/course-captain-pro` (Produktschlüssel = Ordner = Textdomain = `course-captain-pro`), nie in diesem Repository. Hier bleibt nur die neutrale Kern-Erweiterung des Soll-Grant-Vertrags (E-482).

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-480 | Wo liegt der Membership-Adapter, wenn er Pro ist (E-53-Logik, E-430, R0-19 §5.8 „echte Adapter sind Pro“)? | **Ersetzt durch die Entscheidung der Inhaberin vom 30.11.2026:** nicht als Paket `pro/` in diesem Repository, sondern nur in `captain-pro/addons/course-captain-pro` (Namensraum `CourseCaptainPro\Membership`, Funktion `course.membership`). Kein Ordner `pro/`, kein `CourseCaptainPro` in `autoload-dev`, phpcs, PHPStan, `.gitattributes` oder der J-17-Negativliste dieses Repositorys; Free-Guard G-9 verbietet weiterhin jeden Bezug von `src/` auf `CourseCaptainPro\` | Inhaberin | R3-20, R3-02, R3-04, R0-39 |
| E-481 | Zuschnitt des Adapters und Schlüssel | **Nach `captain-pro` verschoben** (`docs/COURSE-PRO.md`, Abschnitt „Entscheidungen“): ein neutraler Connector je Mitgliedschafts-Plugin, `source_type` `membership`, `source_id` `{provider}:{membership_id}`, `source_line` = Plan | Claude | R3-20 (Pro-Teil) |
| E-482 | Kernvertrag für Grant-Quellen: was braucht eine Quelle, deren Ende und Wiederaufnahme sie selbst führt (Mitgliedschaften, Abos)? | **Additive Erweiterung des Soll-Grant-Vertrags (`SourceStatusMapper`/`GrantReconciler`), neutral für jede Quelle:** Ziel `expired` (beendet einen Grant mit Outbox `grant.expired`; als Erstzustand nichts); optionaler Schlüssel `reactivate` (`active` auf einem beendeten Grant legt über `GrantService::reactivate()` eine neue Quellrevision an, Grund `reactivated`, E-29; ohne den Schlüssel weiter `ignored`); optionaler Schlüssel `sync_valid_until` (neue öffentliche Methode `GrantService::source_validity()`: das Ende der Quelle – auch `null` – wird auf `active`/`suspended`-Grants übernommen, CAS, Event `extended`, Outbox `grant.extended`; nie bei einem durch manuelle Verlängerung gesperrten Ende, G-14). Ein beendeter Grant wird nie erneut beendet (`expired`/`revoked` darauf ändert und protokolliert nichts; bisher ein Ereignis `ignored`). Ohne die neuen Schlüssel verhalten sich bestehende Mapper unverändert. Kein Schemawechsel, kein Hook, keine REST-Route. Die Statusabbildung der Mitgliedschaften selbst (R0-40 §2.4) liegt im Pro-Add-on | Claude | R3-20, R3-02, R0-40 §2.4/§5, R0-09 G-15, E-29 |
| E-483 | Planwechsel und Planpflege | **Nach `captain-pro` verschoben** (`docs/COURSE-PRO.md`) | Claude | R3-20 (Pro-Teil) |
| E-484 | FIN-081 (Abo-Produkt im Woo-Mapping) vor dem Woo-Adapter | **Nach `captain-pro` verschoben** (`docs/COURSE-PRO.md`; `MembershipClaims` im Add-on, Einbindung mit dem Woo-Adapter R3-02 dort) | Claude | R3-20 (Pro-Teil), R3-02 |

## R3-02/R3-03 · WooCommerce-Adapter (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung von R3-02 und R3-03 (Nachweis `docs/r3/R3-02-nachweis.md`); die Inhaberin kann sie jederzeit ändern. **Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur in `hastla007/captain-pro` (`addons/course-captain-pro`), nie in diesem Repository. Hier bleibt nur die neutrale Kern-Erweiterung E-462 (quellgebundene Platzgruppen, selektive Reaktivierung) und der `.woo/`-Ausschluss aus E-460; E-461 und E-463…E-466 sind Festlegungen des Pro-Teils und stehen hier nur zur Nachvollziehbarkeit.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-460 | Paketierung, Testlaufzeit und Revision einer Bestellung | **Größtenteils Pro-Teil in captain-pro** (Inhaber-Entscheidung vom 30.11.2026): Paket, Woo-Suite `phpunit-integration-woo.xml.dist`/`tests/integration-woo/`, PHPStan-Stubs und CI-Job `integration-woo` liegen in captain-pro `addons/course-captain-pro`, nicht als `pro/course-captain-pro/` hier. **Hier bleibt** nur der Ausschluss einer lokalen WooCommerce-Kopie `.woo/` (`.gitignore`, `export-ignore`, J-17-Negativliste mit Negativfall in `DistributionTest`). Ursprüngliche Festlegung: **Pro-Paket `pro/course-captain-pro/src/WooCommerce/`** (Namensraum `CourseCaptainPro\WooCommerce`, nur öffentlicher Free-Vertrag plus die generische Erweiterung E-462; Start über `WooAddon::boot( __FILE__ )` aus der Add-on-Hauptdatei). **WooCommerce nie im Repository/ZIP:** gepinnter Download 11.3.1 (`https://downloads.wordpress.org/plugin/woocommerce.11.3.1.zip`, sha256 `1502600c738840f7f9ebfa2f11e1aaff087221a5fc5a2006c51be2d874ae2a09`) nach `.woo/` (`.gitignore`, `export-ignore`, J-17-Negativliste mit Negativtest); eigene Suite `phpunit-integration-woo.xml.dist` mit `CCAP_WOO_PATH` (ohne: alle Tests übersprungen) und `CCAP_WOO_HPOS=1|0`, eigenes Tabellenpräfix `wptwoo_`; PHPStan mit minimalen Deklarationen `tools/qa/stubs/woocommerce.php` (`scanFiles`). **Revision** = Zähler in der Bestell-Meta `_ccap_revision`, unter der Quellsperre erhöht, sobald sich der Zustand nach R0-40 §2.2 ändert (Status, `date_modified`, Refunds mit Positionen, Positionen, Kunde, Zahlungsdatum, Dispute-Stand); er ist `object_version` und `source_seq`. **Idempotenzschlüssel** = `woo-` + 48 Hex SHA-256 aus §2.2-Zustand **und** Revision (ein Zustand, der in derselben Sekunde zurückkehrt, A → B → A, ist eine neue Revision, kein Replay). Refunds werden frisch über `wc_get_orders( type=shop_order_refund )` gelesen (der Refund-Cache einer Bestellung kann nach Löschen veraltet sein); eigene Meta-Schreibvorgänge setzen bei HPOS nicht `date_modified` (Filter `woocommerce_orders_table_datastore_should_save_after_meta_change` nur um den eigenen Schreibvorgang) | Claude | R3-02, R3-03, R0-40 §2.2/§4.1 |
| E-461 | Mapping-Vertrag | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: Produkt-Meta `_ccap_course_map` (CRUD, JSON): `targets` (`course_id`, `module_id` 0 = ganzer Kurs, `scopes`; max. 20, Duplikate zusammengefasst), `duration_days` (1…36 500, ab `date_paid`, leer = unbegrenzt), `seats_per_item` (0 = Käufer lernt, Produkt wird „einzeln verkauft“ nach E-282; ≥ 1 = Gruppenprodukt), `refund_rule` (`revoke_on_full_refund` Standard, `revoke_on_any_refund`, `keep`, R0-40 §4.3). **Variation** mit eigener Zuordnung nutzt diese, sonst erbt sie die des Elternprodukts. **Eingefrorene Ziele** (COMMERCE-09) beim ersten Lesen mit Zahlungsdatum in der Bestell-Meta `_ccap_lines` je Positions-ID (statt Positions-Meta `_ccap_targets`, damit auch entfernte Positionen bekannt bleiben, RF-14) | Claude | R3-02, R0-40 §2.2 |
| E-462 | Kern-Erweiterung für Shop-Quellen | **Kern-Teil (hier)**; neutrale Tests `tests/integration/SourceSeatGroupsTest.php` SSG-001…SSG-006 mit der Testquelle `tests/support/LifecycleSource.php`. **Generisch und additiv im Free-Kern** (kein Pro-Bezug): optionale Soll-Grant-Schlüssel `reactivate_after` (Liste von Widerrufsgründen, nur diese erneuert `reactivate`; ein manueller Widerruf wird nie von der Quelle aufgehoben) und `reactivate_reason` (z. B. `refund_reversed`), Ergebnisschlüssel `groups` für platzbasierte Positionen, angewandt über die neue Methode `GroupService::sync_source_group()` (nur System-/Connector-Akteure; Gruppenschlüssel `source_type` + `{reference}:{line}`; Anlage beim ersten `active`, Reduktion nach R0-09 §4.4, Status an Seat-Grants, Besitzerwechsel auditiert, Wiedereinsetzung nur mit `reactivate` als neue Revision). `src/Connector` unverändert, kein Schemawechsel (bleibt 1.2.0) | Claude | R3-02, R3-03, R3-04, R0-19 §5.8, R0-09 §4 |
| E-463 | `source_line` und Kundenwechsel (E-117) | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: Grants: `source_line` = `{order_item_id}:{customer_id}`. Ein Kundenwechsel widerruft die Zeilen des alten Kontos (`source_subject_changed`) und legt Zeilen für das neue an; Rückwechsel = neue Revision der alten Zeile (E-29). Die bekannten Kunden stehen in `_ccap_customers`. Gruppen: `source_line` = Positions-ID, Besitzer folgt dem Kunden (Audit `group.owner_changed`) | Claude | R3-03, E-117, R0-09 §1.3 |
| E-464 | Gastkauf | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **E-30 bleibt maßgeblich** (Kontopflicht in R3.1, R0-09 §1.1 „nie per E-Mail“): Warenkörbe mit zugeordneten Produkten verlangen ein Konto (`woocommerce_checkout_registration_required`, wirkt im klassischen und im Block-Checkout über die Store API), Kontoanlage im Checkout wird angeboten. Trotzdem bezahlte Gastbestellungen (Admin, REST, Import) erzeugen **keinen** Grant, sondern eine Bestellnotiz; ordnet der Betreiber ein Kundenkonto zu (R0-09 §1.1 c), entsteht der Grant. Der Gast-Claim per Token an die Rechnungsadresse (`c`-Token, `pending_claim`) bleibt die spätere Erweiterung nach E-30; Käufer ≠ Lernender geht über Gruppenprodukte und den bestehenden Einladungs-/Claim-Ablauf | Claude | R3-02, E-30, CORE-SPEC-002 |
| E-465 | Mapping-Formular | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: Reiter „Courses“ in den WooCommerce-Produktdaten und Felder je Variation, nur mit `ccap_manage_grants` **und** `edit_product`; eigener Nonce für das Produktformular, Variationsfelder im WooCommerce-Variationsrequest (dessen Nonce `save-variations`) mit derselben Rechteprüfung; jeder Wert über `ProductMap::validate()` inklusive FIN-081-Sperre (`MembershipClaims::check_mapping()`), abgewiesene Zuordnungen werden nicht gespeichert und als Admin-Fehler gezeigt. Texte mit Textdomain `course-captain-pro` (E-480, FG-08: die Free-`.pot` bleibt unverändert) | Claude | R3-02, FIN-081, E-484 |
| E-466 | Statusdetails und Schnittstelle zu Voucher | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: Bezahlter Status → `active` auch ohne `date_paid` (Laufzeit dann ab Verarbeitung); `failed` nach Zahlung → `revoked` `chargeback_lost`, **nicht** umkehrbar; umkehrbar (neue Revision, E-29) sind `item_refunded`, `order_refunded`, `order_cancelled`, `item_removed`, `source_subject_changed`; Grund `refund_reversed`, wenn ein bekannter Refund verschwunden ist. Dispute-Stand aus der Bestell-Meta `_ccap_disputes` (offener Fall → `suspended` `payment_disputed`, R0-40 §4.4 Δ40-5); die Webhooks selbst sind offen (Nachweis §9). Für Voucher-Zieltyp B liefert `ProductMap::voucher_targets()` bzw. der Filter `course_captain_pro_woo_product_targets` die Ziele eines Produkts (nicht für Gruppenprodukte, E-36, und nicht für beanspruchte Produkte) | Claude | R3-02, R3-03, R3-04, R0-40 §2.3/§4.2 |

## R3-04/R3-05 · Voucher Captain (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung von R3-04/R3-05 (Nachweise `docs/r3/R3-04-nachweis.md`, `docs/r3/R3-05-nachweis.md`); die Inhaberin kann sie jederzeit ändern. **Entscheidung der Inhaberin vom 30.11.2026:** Pro-Code von Course Captain liegt nur in `hastla007/captain-pro` (`addons/course-captain-pro`). Hier bleiben der neutrale Einlöseweg E-500 und das Reconciler-Ziel `failed` (E-503); E-501, E-502, E-504…E-506 sind Festlegungen des Pro-Teils (Voucher-Connector, Saga) und stehen hier nur zur Nachvollziehbarkeit.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-500 | Wo liegt der Einlöseweg für Lernende, wenn der Voucher-Connector Pro ist (E-53) und Kursgutscheine nur über Course eingelöst werden (E-279)? | **Kern-Teil hier** (Fähigkeit `code_redeemer`, Route R-52, Fehlertexte; neutrale Tests `tests/integration/CodeRedeemTest.php` CRD-001…CRD-006 mit `tests/support/FakeCodeRedeemer.php`); der Connector `voucher-captain` liegt in captain-pro `addons/course-captain-pro` statt unter `pro/course-captain-pro/src/Voucher/`. **Neutraler Einstieg im Free-Kern, Partnerprotokoll in Pro (Muster E-430):** neue Connector-Fähigkeit `code_redeemer` (Interface `CourseCaptain\Connector\CodeRedeemer extends GrantSourceConnector`, `redeem_code( $user_id, $code, $context )`; nur zusammen mit `grant_source`), damit erweitert E-434 die Fähigkeiten in v1 additiv. Der Kern registriert R0-19 **R-52 `POST /me/codes/redeem`** nur, solange ein Redeemer registriert ist (deshalb nicht im Routen-Snapshot), und übernimmt Anmeldung, Nonce, `Idempotency-Key` (Pflicht, `ccap_request_idempotency`, nur `redeemed` wird gespeichert, `pending` und Fehler geben den Schlüssel frei), Rate-Limit `code_redeem` (10/Konto, 30/IP und Stunde, fail-closed E-46) und die übersetzten Texte der Codes aus R0-19 §3.4. Der Code wird im Kern nie gespeichert (nur als Hash im Idempotenzvergleich). Ohne kompatiblen und freigegebenen Redeemer `404 ccap_feature_unavailable`. Der Connector `voucher-captain` liegt vollständig unter `pro/course-captain-pro/src/Voucher/` (E-480) und nutzt nur den öffentlichen Vertrag | Claude | R3-04, R0-19 R-52/§3.4/§5.7, E-279, E-430, E-434 |
| E-501 | Speicherort des Saga-Zustands (R0-40 §3.2, Δ40-2 „Pro-Schema“) | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **Eigene Tabelle des Pro-Pakets `{prefix}ccap_source_saga`, nicht Teil des Free-Schemas** (Free bleibt 1.2.0, keine Nummernkollision mit R3-02); Anlage durch das Paket selbst (`CREATE TABLE IF NOT EXISTS`, Option `course_captain_pro_voucher_schema` = 1.0.0) bei der Registrierung. Spalten nach §3.2, ergänzt um `attempt_no` (= `n` des Schlüssels, Teil von `UNIQUE (user_id, code_hmac, attempt_no, target)`, damit auch ohne Sperre kein zweiter Versuch gleicher Nummer entsteht), `reason`, `voucher_ref` (Gutschein-ID des Partners für `voided`), `created_at`/`updated_at`; Zustand zusätzlich `voided` (Storno nach Einlösung, E-35). Keine Beträge, kein Klarcode (FIN-INV-07): nur Schlüssel, HMAC des Codes, `code_hint` (letzte 4 Zeichen nur bei Codes ≥ 8 Zeichen). Schreiben per CAS auf `row_version`; Sperren nach R0-09 §6.1 (L1 `learner:<user>` → LV `voucher-code:<code_hmac>` → L2 im Kern) als MySQL-Named-Locks mit dem Namensschema des Kerns, kein `FOR UPDATE`. Löschfrist/Export der Saga-Zeilen folgen mit den Pro-Datenschutzbeiträgen (R3-19) | Claude | R3-04, R0-40 §3.2, R0-37 |
| E-502 | Wie entstehen die Grants der Saga? | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **Zustandsbasiert über den Connector-Befehl `source.sync`** (R3-01 §7): Adapter `VoucherSource` liest die Saga (Referenz = `redemption_key`, Revision = `row_version`, Zeilen = beim Reservieren eingefrorene Ziele mit `source_line` = Index), Mapper: `reserved`/`committing` → `pending` (`voucher_reserved`), `committed` → `active` (`voucher_committed`), `lost` → `revoked` (`voucher_reservation_lost`), `released` → `revoked` (`released`/`voucher_cancelled`) bzw. nach Zeitablauf `failed` (`pending_timeout`, `partner_unavailable`), `failed` → `failed`, `voided` → `revoked` (`voucher_voided`); offene Zustände ändern nichts. Jeder Sagaschritt erhöht `row_version` und sendet `source.sync` mit `object_version` = Revision, Idempotenzschlüssel `vcs-` + Hash(Schlüssel, Revision, Zustand), gemeinsamer `correlation_id` der Saga und `causation_id` = Schritt-ID der Vorrevision. Doppelte, späte oder parallele Schritte sind damit `duplicate`/`stale`; ein Grant entsteht nur über `voucher:{key}:{line}:{course}:{module}` | Claude | R3-04, R3-05, E-432, R0-19 §5.8 |
| E-503 | Grant-Ende `failed` aus einer Quelle | **Kern-Teil (hier)**; Test `tests/integration/CodeRedeemTest.php` CRD-007. **Reconciler-Ziel `failed` (additiv):** beendet einen bestehenden nicht finalen Grant (G-06), legt nie einen `failed`-Grant an; `revoked` auf einem `failed`-Grant ändert nichts (kein `ignored`-Rauschen, G-13 bleibt möglich: `failed → active`, wenn der Partner nach seiner Rückkehr `committed` meldet) | Claude | R3-04, R0-09 G-06/G-13, R0-40 §3.4 |
| E-504 | Zieltypen ohne Course-Zugangsangebot im Kern | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **Zieltyp A vorerst als Kursziel `course-captain:course:{course_id}`** (Beitrags-ID eines veröffentlichten `ccap_course`, Beispiel R0-36 §3.3 Nr. 1), solange der Kern kein `AccessOffer` hat; `course-captain:offer:{uid}` wird bis dahin als `ccap_code_wrong_target` beantwortet. **Zieltyp B** `course-captain:product:{id}[:{variation}]` über einen Produkt-Resolver des Shop-Adapters (R3-02; hier mit Fake-Shop-Mapping), Zielliste beim Reservieren eingefroren (FIN-019); Gruppen- oder Nicht-Kursprodukt → `ccap_code_wrong_target` (E-36). Ohne `course_uid` in R-52 gilt das Ziel aus `check()` des Partners. Der Connector liest keine Course-Tabellen (Kursprüfung über WordPress-Beiträge) | Claude | R3-04, E-31, E-314, E-36 |
| E-505 | Schlüssel, Reihenfolge und Partnersignale | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **Schlüssel** `ccap:v1:{hmac32}:{n}` mit HMAC-SHA256(`wp_salt('auth')`-abgeleitetes Geheimnis, Nutzer ‖ normalisierter Code ‖ Ziel); Normalisierung = Leerraum entfernen, Großschreibung; neuer Versuch `n+1` nur nach Ende der Saga (`released`, `lost`, `voided`), `failed` (Partner fehlte) wird mit demselben Schlüssel fortgesetzt. Fehler der Vorprüfung S0 werden übergangen, wenn zu (Nutzer, Code, Ziel) bereits eine offene oder bestätigte Saga existiert (Wiederholung = `duplicate`; Storno während der Reservierung wird am Commit kompensiert). **`vcap_voucher_event( id, 'voided' )`**: bestätigte Saga → `voided`, nur deren Grants `revoked` (E-35); offene Saga → Merker `voucher_voided`, damit ein bereits beim Partner bestätigter Commit mit verlorener Antwort nicht doch Zugang gewährt (Out-of-order). `vcap_redemption_released( …, true )` → sofortiger Retry; `vcap_voucher_redeemed` nur Audit (nie ein Grant) | Claude | R3-04, R3-05, R0-40 §2.3/§3.3/§3.6 |
| E-506 | Retry, Fristen und Partnerversion | **Pro-Teil, liegt in captain-pro** (`addons/course-captain-pro`, Inhaber-Entscheidung vom 30.11.2026; Pfade `pro/course-captain-pro/…` gelten dort als `addons/course-captain-pro/…`). Ursprüngliche Festlegung: **Retry-Job `ccap_voucher_retry` alle 5 min** (eigener Pro-Cron-Plan, nur bei Freigabe, Backoff 5/15/60 min), Frist 24 h ab Sagabeginn (E-201), Reservierungs-TTL 26 h; Partner bei Fristablauf erreichbar → `release`, Grants `failed` (`pending_timeout`), endgültig für den Schlüssel (E-294); nicht erreichbar → Grants `failed` (`partner_unavailable`), stündlicher automatischer Retry (G-13; Spur über Grant-Events mit Akteur `connector:voucher-captain`; ein Betreiber-Knopf folgt mit R3-19). Voucher Captain < 1.1.0: Einlösung `ccap_feature_unavailable` (`reason: partner_incompatible`), Verbindungstest `incompatible_contract`; der Zustand `active_incompatible` aus der Partnerversion braucht eine Registry-Erweiterung und folgt mit R3-19 (FIN-044). Der Zustand `degraded` bei Partnerfehlern (FIN-016) wird bis R3-16/R3-19 als letzter Fehler (`partner_error`, `ccap_temporarily_unavailable`, Correlation-ID) im Statusdatensatz angezeigt | Claude | R3-04, R3-19, E-201, E-277, E-294 |

## R3-10 · Integrations-Monitoring und Support-Recovery (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung des Free-Kern-Teils von R3-10 (Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; hier nur Betreiberwerkzeug für jeden registrierten Connector; Nachweis `docs/r3/R3-10-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-540 | Nach welchen Schwellen ist ein freigegebener Connector `connected`, `degraded` oder `failed`? | **Drei Messgrößen, filterbar:** (1) **Fehlerserie**: ausgehende Fehler in Folge (Zustellungen, Verbindungstests, Connector-Aufrufe) in `last_failure.streak`; eingehende Befehlsfehler zählen nicht (sie sind Daten- oder Bedienfehler des Partners, kein Ausfall); eine erfolgreiche Zustellung oder ein erfolgreicher Test setzt sie auf 0. Ab `consecutive_failures` (Standard **10**) → `failed/consecutive_failures` (neuer, additiver Grund zu R0-34 §2.2). Fehlgeschlagene Tests in Folge (`test_streak`) ab `failed_tests` (**3**, AB-4/D34-4) → `failed/health_check_failed`; letzter ausgehender Fehler mit Klasse `auth_failed` → `failed/auth_failed` (AB-5). (2) **Dead-Letter**: `dead` **und** `failed` (permanent abgelehnt) zählen als Dead-Letter; ≥ `dead_letters_per_hour` (**3**, E-311) neue in 60 min → `failed/dead_letter_threshold`. „Neu“ misst `COALESCE(next_attempt_at, created_at)` (Zeitpunkt des letzten Versuchs, weil es ohne Schemaänderung keine Todeszeit gibt) ab dem späteren von „jetzt − 60 min“ und dem letzten erfolgreichen Test (`last_failure.cleared_at`). (3) **Alter des letzten Erfolgs**: nie versuchte Zustellungen älter als `stale_minutes` (**15**, AB-3) bei ebenso altem oder fehlendem letzten Erfolg, oder abgelaufene Leases → `degraded/queue_stale`. Vorrang nach AB-2: `auth_failed` > `dead_letter_threshold` > `consecutive_failures` > `health_check_failed` > `paused_by_admin` > `dead_letters_present` > `queue_stale` > `retries_pending`. Filter `course_captain_connector_health_thresholds` (experimentell, je 1…10 000). Keine Schemaänderung (Schema bleibt **1.2.0**) | Claude | R3-10, R0-34 §2.2/§2.3, E-311 |
| E-541 | Hält `failed` bzw. eine Pause die Zustellung an? (E-433 offen) | **Ja, ab R3-10 für beide:** Der Dispatcher lässt Abonnenten `connector:<id>` eines freigegebenen Connectors aus dem Claim, wenn er vom Betreiber pausiert (AB-7, `degraded/paused_by_admin`) oder im Zustand `failed` ist (AB-6, Schutzschalter). Zustellungen bleiben `pending` (keine Versuche verbraucht), Events und Zustellzeilen entstehen weiter, interne Abonnenten laufen unverändert. **Befehle bleiben möglich** (E-433: Widerrufe nach Refund dürfen nicht hängen). Rückkehr: ein erfolgreicher Verbindungstest beendet Fehlerserien und startet das Dead-Letter-Fenster neu (AB-6); vorhandene Dead-Letter halten danach `degraded/dead_letters_present`. Ohne Test endet `dead_letter_threshold` nach 60 min von selbst (Abkühlzeit), Serien bleiben bis zum Test. Die Pause liegt in der Option `course_captain_connector_pause` (je Website, Rolle statt Person, Begründung nur im Audit) statt in Spalten `paused_*` (R0-34 §2.6), um Schema 1.3.0 zu vermeiden; nach 30 Tagen greift E-258. Offen für R3-16: Anzeige/Suite-Statusseite, Freigabe-Nachbestätigung bei neuen Tags | Claude | R3-10, E-433, R0-34 AB-6/AB-7 |
| E-542 | Welche Recovery-Werkzeuge hat der Free-Kern, mit welchen Rechten? | **`CourseCaptain\Ops\ConnectorRecovery` für jeden registrierten Connector:** Fehler-Event-Ansicht mit #22 (E-255), **nur Metadaten** (Event-Typ, Event-ID, Schema, Objekttyp, Status, Fehlerklasse, Versuche automatisch/manuell, Erstellt/letzter Versuch, Correlation-ID, „Person betroffen“ ja/nein) – nie Payload, `last_error`-Text, `user_ref` oder Objekt-ID; Retry einzeln/alle mit #20 (IA-04: höchstens 1 000 Zeilen, höchstens 5 manuelle Wiederholungen je Zustellung, sonst `ccap_integration_state_invalid`/`manual_retry_limit`, gleiche Event-ID, `next_attempt_at = jetzt`); Verwerfen einzeln/alle mit #20 **und** #23 und Begründung ≥ 10 Zeichen (IA-06, `skipped/discarded`, auch für nicht mehr registrierte Connectoren); Pause mit Begründung/Fortsetzen mit #20 (IA-05). Jede Aktion filtert auf `subscriber_id`, fremde Zustellungs-IDs → `ccap_not_found` für die ganze Aktion (SR-4); Zeilenwechsel per CAS ohne `SELECT … FOR UPDATE`; Arbeit und Audit in einer Transaktion; `request_key` über `ccap_request_idempotency` (Scope `ia_<aktion>:<id>`); Nonce je Aktion **und** Connector `ccap_integration_<aktion>_<id>`. Audit-Aktionen `delivery_retried`, `dead_letter_discarded`, `integration_paused`, `integration_resumed`, `reconcile_applied` (Kontext: Zähler, SHA-256 der IDs, höchstens 20 IDs, Zustände). Neuer Fehlercode `ccap_integration_state_invalid` (409; R0-34 ID-7). WP-CLI `integrations health|failures|retry|discard|pause|resume|reconcile` (Systemakteur, schreibend nur mit `--yes`) | Claude | R3-10, R0-34 §2.5/§3.2/§4, R0-13 §3 |
| E-543 | Wie funktioniert „Reconcile“ über die Connector-Schnittstelle? | **Über den `GrantSourceAdapter` des Connectors:** Der Vertrag v1 kennt nur `snapshot( $reference )`, keine Auflistung. Reconcile fragt deshalb eine vom Betreiber genannte Quellreferenz oder die **bereits bekannten** Referenzen der Connector-Quelle (`ccap_grant.source_type`, je Lauf 200, Cursor = kleinste Grant-ID je Referenz, nie die Referenz selbst) ab und wendet den Snapshot mit dem `GrantReconciler` an (Sperre je Quellobjekt, `source_seq`/`stale`, E-29; keine doppelte Wirkung). Referenzen, die der Kern nie gesehen hat, findet Reconcile nicht – dafür bleibt der Befehl `source.sync` des Connectors (R3-03/R3-05). Rechte #20 + #23 (K-14); ein Lauf je Connector (Named Lock, belegt → `ccap_resource_busy`); externe Aufrufe außerhalb von Transaktionen (R-6); Quellfehler werden gezählt und als letzter Fehler (`partner_error`, Ref `reconcile`) ohne Text gespeichert, zählen aber nicht zur Fehlerserie. Folge-Events tragen die Lauf-`correlation_id`; Mails entstehen wie beim normalen Quellereignis (Reconcile holt ein verlorenes Ereignis nach, kein zweiter Effekt). Audit `reconcile_applied` mit Zählern und der Einzelreferenz nur als SHA-256. Keine Vorschau (K-14 `--apply`) im Free-Kern | Claude | R3-10, R0-13 K-14, R0-19 §5.8, E-430 |
| E-544 | Alarmierung | **Bestehende Kanäle:** (1) Admin-Hinweis im gebündelten Hinweis (`Notices`) für #22 bei `failed`, Pause > 7 Tage (SR-5) und Dead-Letter > 24 h; der Code enthält Zustand und Beginn, „Ausblenden“ gilt je Episode. (2) Site Health `course_captain_connectors` nennt zusätzlich die Dead-Letter-Zahl; bleibt `recommended` (R0-34: `failed` = warn). (3) **Mail** an `admin_email` beim Wechsel nach `failed` (E-257): höchstens **eine je 24 h** und Website, Wechsel dazwischen werden gesammelt und mit dem nächsten stündlichen Lauf nach Ablauf gesendet, erholte Connectoren entfallen; Inhalt nur Connector-ID, Zustand/Grund, Fehlerklasse/-code, Correlation-ID und Link; direkt per `wp_mail` (kein neuer Mailtyp in der Benachrichtigungs-Queue, keine Vorlage), Ausgangsmodus `off` und Haltemodus senden nichts, `catch` leitet um. (4) Action `course_captain_connector_status_changed` bleibt der Andockpunkt für eigene Alarmierung. Der Monitor `GET /health` bleibt unverändert (kein 503-Grund, feste Prüfliste) | Claude | R3-10, R0-34 §3.4, E-257, E-85/E-86 |
| E-545 | Was bleibt außerhalb des Free-Kern-Teils von R3-10? | **Nachgelagert:** Replay ab Zeitpunkt/Typ (IA-03, Lease `replay:<id>`), Event-Klassen ändern (IA-08), Rate-Limit des Verbindungstests (IA-02, INT-029), Flatter-Dämpfung des Status-Audits (AB-9, INT-045), Zustände `hold_mode`/`outbound_catch` (AB-8), REST `GET /integrations` und Aktionsrouten, Reconcile-Vorschau, Diagnosepaket „nur Integration X“ – Pro bzw. R3-16/R3-12; Connector-spezifische Monitoring-Regeln (Woo/Voucher) gehören in captain-pro | Claude | R3-10, R3-12, R3-16 |

## R3-13 · Kauf-/Einlöse-UX über Plugin-Grenzen (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung des Free-Kern-Teils von R3-13 (Inhaberentscheidungen: Pro-Connectoren WooCommerce/Voucher liegen in captain-pro unter `course.commerce`; E-30: keine Verknüpfung über die Mailadresse – der Shop verlangt ein Konto, Gastbestellungen erhalten keinen Grant, bis ein Konto zugeordnet ist; Nachweis `docs/r3/R3-13-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-600 | Wie lösen Lernende einen Code im Lernbereich ein? | **Bildschirm `/<lernbereich>/code-einloesen` (Alias `redeem`, optional `?ccap_course=<kurs-uid>`), `CourseCaptain\Learner\CodeRedeemView`.** Sichtbar (Bildschirm, Kopfzeilen-Link *Redeem code*, Hinweis im Kursraum ohne vollen Zugang) **nur**, solange ein kompatibler Redeemer registriert **und** vom Betreiber freigegeben ist; sonst 404 mit dem neutralen Text von `ccap_feature_unavailable`. Ohne JavaScript: Formular mit Nonce `ccap_redeem_code`, verstecktem Idempotenzschlüssel (UUID je Seitenaufruf) und PRG; das Ergebnis ist eine Einmal-Nachricht ohne den Code. Mit JavaScript (`assets/js/code-redeem.js`): dasselbe Formular ruft R-52 mit dem Schlüssel des Formulars auf, Ergebnis im Live-Bereich, Knopf `aria-disabled` statt `disabled` (Fokus bleibt), Rückfall auf den Formular-Post bei Netzwerk-, Nonce- oder Routenfehler. Beide Wege rufen `CodeRedeemRoutes::redeem()` (gleiche Anmeldung, Rate-Limit, Fehlercodes); Texte gemeinsam (`CodeRedeemView::texts()`). Doppelte Absendung: gleicher Schlüssel → gespeicherte Antwort `duplicate` (kein zweiter Redeemer-Aufruf); laufende Anfrage → eigener Text. Darunter die mit einem Code freigeschalteten Kurse (Quelltypen der freigegebenen Redeemer) mit dem Zugangsstatus von „Mein Lernen“. Keine neue REST-Route, keine Speicherung | Claude | R3-13, R0-19 R-52, E-279, E-500 |
| E-601 | Wie erfahren Lernende von Zugangsänderungen aus Quellen (Bestätigung ausstehend, Zahlungsprüfung, Erstattung/Rückbuchung, Wiederaufnahme)? | **Hinweise im Lernbereich, abgeleitet statt gespeichert (`CourseCaptain\Learner\GrantNotices`):** Grundlage sind `ccap_grant_event`-Zeilen mit `actor_type = connector` (`created`/`status_changed`). **Ein Hinweis je Kurs**: das neueste Connector-Ereignis des Kurses entscheidet (ein Ereignis ohne Hinweis, z. B. direkter Grant, beendet ältere). **Nie widersprüchlich**: angezeigt nur, wenn der Grant noch den angekündigten Status hat und der Zugangsstatus des Kurses („Mein Lernen“) passt – „wird bestätigt“ nur bei `pending`, „pausiert“ nur bei `suspended`, „beendet“ nur ohne Zugang (`not_granted`/`expired`), „bestätigt/wieder aktiv/wiederhergestellt“ nur mit Zugang; Zugang über einen anderen Grant blendet „beendet“ aus. **Fenster**: wartend/pausiert solange der Zustand dauert, beendet 30 Tage, positiv 7 Tage. Arten nach Zielstatus und Grundcode (`disput`/`chargeback` → Zahlungsprüfung, `refund`, `chargeback`, `cancel`/`void`, `group_*`). Kein Wegklicken (keine Nutzer-Meta, kein neuer Datenschutzumfang); keine Beträge, Bestellnummern oder Partnerdetails im Text. Mails bleiben bei E-136 (nur Zugang neu erhalten) | Claude | R3-13, E-136, E-29, E-503 |
| E-602 | Wie sieht die Gruppenverwaltung Plätze aus einer Quelle (Gruppenprodukt)? | **Nur lesend und erklärt:** „Meine Gruppen“ markiert quellgebundene Gruppen (`source_type ≠ manual`) mit „Places from a purchase“; die Gruppenseite erklärt, dass die Anzahl dem Kauf folgt und hier nicht änderbar ist, nennt die letzte Änderung der Platzzahl (Datum, vorher → nachher, aus den Outbox-Ereignissen `group.created`/`group.seats_changed`, 90 Tage) mit dem Hinweis, in welcher Reihenfolge bei Verkleinerung Plätze frei wurden, und erklärt einen pausierten bzw. beendeten Kauf. Mitglieder sehen die Pause/das Ende als Hinweis nach E-601 (`group_suspended`/`group_revoked`), Mails nur N-03 (Platz angenommen) | Claude | R3-13, R0-09 §4, R0-40 §2.2, E-462 |
| E-603 | Wie bleibt es bei höchstens einer Mail je Zugangsänderung aus Connectoren? | **Ursache über die Correlation-ID:** `NotificationService::access_cause()` sucht das Grant-Ereignis zuerst über die `correlation_id` des `access.changed`-Umschlags (in derselben Transaktion geschrieben; Connector-Befehle setzen sie für beide) und erst ohne Treffer das neueste Ereignis des Kurses. Behebt einen Fehler: Aktivierung, Zahlungsprüfung und Wiederaufnahme vor dem nächsten Outbox-Lauf ließen die Aktivierungsmail ausfallen (das neueste Ereignis war die Wiederaufnahme). Dedupe bleibt: Geschäftsschlüssel `Kurs:Event-ID` (V-1), Inbox-Dedupe der Befehle, `stale` bei gleicher Quellrevision, wiederholte Zustellungen erzeugen keine zweite Zeile. Eine Wiederherstellung nach Erstattungsstorno (neue Revision, E-29) ist ein neuer Zugang und sendet eine Mail | Claude | R3-13, R1-21 V-1, E-136, R3-01 |
| E-604 | Was deckt R3-13 im Free-Kern ab, was liegt in captain-pro? | **Free-Kern hier:** Lernenden-UX (E-600…E-602), Mail-Dedupe (E-603), Integrations-Flusstests `tests/integration/RedeemUxFlowTest.php` (RUX-001…RUX-009) mit `FakeCodeRedeemer`/`LifecycleSource` und der Playwright-Durchgang `tools/qa/e2e/redeem-a11y.sh` (Tastatur, axe-core, mit/ohne JavaScript, eine Mail je freigeschaltetem Kurs) mit einem neutralen E2E-Redeemer als Must-Use-Plugin der Testseite. **captain-pro (`course.commerce`):** E2E mit echtem WooCommerce (Gast → Konto → Grant nach E-30, Teilerstattung, Rückbuchung, Gruppenprodukt) und echtem Voucher Captain (Saga). Gastbestellungen: im Kern nichts zu tun – ohne Konto kein Grant, keine Verknüpfung per Mail (E-30) | Claude | R3-13, E-30, E-53, E-500 |

## Suite-Spezifikation 1.0.0 (Workflow Captain, 30.11.2026)

Anpassung an die Suite-Spezifikation 1.0.0. Die Inhaberin hat sie am 30.11.2026 abgenommen („Empfehlungen übernehmen“, hastla007/wp-workflowmaster PR #37 → 26559d9; Mitteilung der Workflow-Sitzung, ABN-2).

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-570 | Wo liegen schreibende Workflow-Aktionen für Course Captain (`course.enroll`, `course.revoke`)? (ändert E-39b) | **In Workflow Captain Pro, nicht im Connector von Course Captain Pro.** Der Course-Kern bietet später Einstiegspunkte nach dem Muster der Gutschein-Befehle: Pflichtfelder, Idempotenz, Tagesgrenzen, ab Werk aus. Sie kommen als MINOR-Version der Suite-Spezifikation (F-24), nicht in 1.0.0. Laut F-16 ist Course Captain ein Suite-Produkt mit `course-captain-pro` und dem Präfix `course.`. 1.0.0 reserviert nur den Präfix; der Katalog `course.*` kommt mit den öffentlichen Actions CC-1 bis CC-4. Rechte im Lizenzserver gibt es erst nach Einzelfreigabe (S5). Die Abkündigungsfrist in `docs/API.md` (zwei MINOR-Versionen und sechs Monate) erfüllt R-3.7 bereits. | Suite-Spezifikation 1.0.0 (Abnahme der Inhaberin 30.11.2026) | E-39b, R3-17, R3-12 |

## Umsetzung E-90 · Kompatibilitätsmodus bei neuerem Schema (Claude, 30.11.2026)

Technische Festlegung bei der Umsetzung von R2-06 O-1 (R0-37 §6.2 „Umsetzung“); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-520 | Wie wird `course_captain_schema_compat_min` gesetzt und gelesen, wenn das gespeicherte Schema neuer ist als der Code? | **Technische Marke:** niedrigste Code-(Schema-)Version, die das Schema lesen und schreiben kann; solange alle Schritte seit 1.0.0 nur Expand sind (neue Tabellen, nullbare oder vorbelegte Spalten, einfache Indizes; geprüft durch `SchemaExpandOnlyTest` gegen eingefrorene Definitionen), bleibt sie **1.0.0**, statt mit jedem Release auf „eine Minor zurück“ zu steigen (R0-37 §6.2 sah N+1 → N vor); erst ein Contract-Schritt hebt sie an. Die **offizielle Zusage** nach E-90 (Downgrade um eine Minor-Version ohne Restore) bleibt unverändert. Code ≥ Marke → `newer_compatible`: Betrieb normal, keine DDL, keine Schreibzugriffe auf Version, Marke, Fingerprint oder Schrittprotokoll; Site Health `recommended`, Betriebsübersicht `info`, Admin-Info wegklickbar, CLI Exit 0. Code < Marke, **fehlende oder ungültige Marke** → `newer` (Wartung: Schreibzugriffe 503 `schema_newer` ohne `Retry-After`, Site Health `critical`, Admin-Fehler, CLI Exit 1) | Claude (R2-06 O-1) | R0-37 §6.2/§3.5, E-90, MIG-019, R2-06 O-1, R1-40 O-1 |

## R3-11 · Vertrags- und Upgrade-Kompatibilität (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung des Free-Kern-Teils von R3-11 (Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; Nachweis `docs/r3/R3-11-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-620 | Was passiert mit offenen Zustellungen eines **freigegebenen** Connectors, der gerade nicht austauschen kann (Add-on deaktiviert/im Update, Partner deaktiviert oder entfernt, `active_incompatible` nach einem Update, Handshake-Fehler)? (Fehler F-1) | **Sie bleiben `pending` (pausiert), wie bei Pause und `failed` (E-541):** `ConnectorRegistry::halted_subscribers()` nimmt jeden Connector mit gespeicherter Freigabe (`ccap_integration.opt_in = 1`), der im Request nicht austauschfähig ist, in die Anhalteliste des Claims auf – auch wenn er gar nicht registriert ist. Nur die Abschaltung durch den Betreiber (IA-07) beendet offene Zustellungen als `skipped/disabled`. Die Wartezeit ist durch E-258 begrenzt (30 Tage → Dead-Letter `retention`). Während der Abwesenheit entstehen für neue Events **keine** Zustellzeilen (kein Abonnent registriert); nachgeholt wird über `source.sync`/Befehls-Replay des Partners oder Reconcile (E-543), später Replay (R3-12). Die Freigabe überdauert Abwesenheit und Inkompatibilität; nach der Rückkehr ist der Connector ohne neue Freigabe `connected`. Ersetzt für diese Zustände den Kommentar „deliveries end as skipped“ aus R3-01 | Claude (R0-19 §6/W15, R0-34 IA-07) | R3-11, R3-01, R3-10, R3-12, R3-16 |
| E-621 | Wie wird ein Vertragssprung des Kerns getestet, und welche Bereiche sollen Connectoren deklarieren? | **Keine Laufzeit-Übersteuerung:** `COURSE_CAPTAIN_CONTRACT_VERSION` bleibt eine Build-Konstante ohne Filter (ein Filter könnte einen Vertrag behaupten, den der Code nicht erfüllt). Weil der Handshake ausschließlich `ContractRange::satisfies( Bereich, laufender Vertrag )` ist, simuliert die Tabelle `tests/support/ContractMatrix.php` den Sprung (Unit CB-001…CB-003), und CC-001 belegt für den laufenden Vertrag, dass die Registry genau dieses Urteil fällt. Regeln: PATCH bricht keinen Bereich außer exakten Pins; in 0.x ist MINOR brechend für `^`/`~` (SemVer §4) – Connectoren, die 0.2 überstehen sollen, deklarieren `>=0.1 <2.0`; ab 1.0 ist `^1.0` die Empfehlung; MAJOR beendet jeden begrenzten Bereich. Entfernen erst nach zwei MINOR **und** sechs Monaten (E-570, R-3.7) | Claude | R3-11, R3-12, E-434 |
| E-622 | Wie werden ältere Releases im Upgrade-Test nachgebildet? | **Als Struktur, nicht als alter Code:** `tests/support/SchemaHistory.php` führt jede veröffentlichte Schemaversion mit ihrem additiven Delta (aus der Historie von `Schema.php`) und ihrer Kompatibilitätsmarke; ein Test dreht die aktuelle Installation auf einen Stand zurück, schreibt Daten in die alten Spalten und hebt mit dem aktuellen Code. UM-001 macht die Suite rot, wenn `Schema::VERSION` steigt, ohne dass die Tabelle wächst. Ein Upgrade mit echtem Alt-Release-ZIP bleibt Release-Spur (R3-09) | Claude | R3-11, R1-40 |
| E-623 | Was gilt nach dem Restore eines Backups, das älter als die Connector-Freigabe (oder älter als 1.2.0) ist? | **Fail-closed:** Integrationszeilen, die nicht im Backup sind, gibt es nicht; ein registrierter Connector ist danach `active_compatible/not_enabled` und tauscht erst nach erneuter Freigabe Daten aus. Befehle, deren Inbox-Zeilen mit dem Restore verloren gingen, wirken beim Replay mit demselben Idempotenzschlüssel genau einmal neu (Grant-Quellschlüssel, E-432); das ist der vorgesehene Heilweg neben Reconcile. Runbook-Hinweis gehört zu R0-16 Recovery-Schritt 9 | Claude (R0-16 R-C) | R3-11, R0-16, R3-12 |
| E-624 | Antwort der Notiz-Routen, solange `ccap_note` fehlt (neuer Code auf Schema 1.0.0 im Update-Fenster)? (Fehler F-2) | **`503 ccap_temporarily_unavailable` (`retryable`)** statt HTTP 500, wie die Lektionsseite („Notizen gerade nicht verfügbar“, NOTE-011); K-2/MIG-016 gilt damit auch für die REST-Lesewege der Notizen | Claude (R0-37 §3.4 K-2) | R3-11, R2-01 |
| E-625 | Was gehört nicht zum Free-Kern-Teil von R3-11? | **captain-pro bzw. später:** WooCommerce-Versionsmatrix (11.2.2+, HPOS, Checkout-Varianten; Woo-Suite dort gepinnt), echte Pro-Versionen gegen Free-Minor (E-274, LIC-006/-022/-023/-032/-069, R3-18), Partner-Mindestversion als Grund für `active_incompatible` (R3-19), Upgrade mit echtem Alt-Release-ZIP (R3-09), Replay (R3-12). WordPress 7.0/7.1 ist durch die CI-Zeilen M-U/M-Z abgedeckt (der Code verzweigt nicht nach WP-Version), die Untergrenze darunter durch J-17b. Die E-90-Tests (`DowngradeE90Test`, `@group E-90`) prüfen das dokumentierte Verhalten und werden mit dem E-90-Kompatibilitätsmodus grün | Claude | R3-11, R3-02, R3-09, R3-18, R3-19 |

## R3-12/R3-16 · Event-/Connector-Vertragskompatibilität und Suite-Providerstatus (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung der Free-Kern-Teile von R3-12 und R3-16 (Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; Nachweise `docs/r3/R3-12-nachweis.md`, `docs/r3/R3-16-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-580 | Gehören der öffentliche Hook `course_captain_event_v1` und die Pull-API (`get_events_v1`, R-53 `GET /events`) jetzt in Free? Abschnitt 5 nennt bei E-38 als **Empfehlung** „In Free; Pro nur für fertige Adapter und Webhooks“ | **Nein, sie bleiben Pro.** Die Zeile in Abschnitt 5 ist die ursprüngliche Empfehlung; verbindlich ist der Beschluss im Beschlussprotokoll („Öffentliche Course-Events, Read-API und Connector-Registry sind Pro“, Abweichung **ja**), bestätigt durch R0-19 §5 (Editionstabelle), E-119/E-120/E-182/E-291 und E-430 („Hooks `course_captain_event_v1`/Aliase und die Pull-API bleiben Pro (R3-12)“). Der Free-Kern liefert dafür nur die neutralen Vertragsflächen, auf denen Pro (oder Dritte über `course_captain_register_connectors_v1`, FG-05) aufbauen: Ereigniskatalog mit Schema-Snapshot (E-581), Evolutionsregeln (E-582), Zustellkontext und Signaturvertrag (E-583), Replay (E-584). `supports('events.v1')` bleibt `false`. **Offen für die Inhaberin:** Soll E-38 im Sinne der Empfehlung geändert werden, wären Hook und Pull-API ein additives Minor (kein Umbau: Outbox, Katalog und Zustellung sind vorhanden) | Claude | R3-12, E-38, E-430, R0-19 §5 |
| E-581 | Welche Ereignisse sind öffentlicher Vertrag, und wie wird das geprüft? | **Geschlossener Katalog `CourseCaptain\Event\EventCatalog` (Version 1.0):** 26 Typen, die der Kern heute wirklich erzeugt (`grant.*` 10, `access.changed`, `group.*` 5, `seat.*` 3, `exam.passed|failed|reevaluated`, `course.completed`, `certificate.issued|corrected|revoked`) mit Schema-Version, Objekttyp, `privacy_tags`, Pflicht- und optionalen Payload-Schlüsseln und Stabilität. Maßgeblich sind die gebauten Payloads, nicht der Entwurf R0-19 §5.3 (Abweichungen: z. B. `grant.*` mit `status, scopes, module_id, valid_until, source_type, source_revision`, Gruppen als Objekttyp `seat`); `enrollment.*`, `lesson.*`, `exam.submitted`, `course.usage_recorded`, `course.completion_reset` erzeugt der Kern noch nicht und stehen deshalb nicht im Katalog (späteres Minor). Nur Katalogtypen erreichen Connectoren (`ConnectorRegistry::subscribers_for`); `assignment.*` bleibt intern (E-290). Snapshots `docs/api/events.v1.json` und `docs/api/event-envelope.v1.schema.json` (JSON Schema 2020-12) werden wie die Routen-/Hook-Snapshots per Test erzwungen. In den Test-Suites (`COURSE_CAPTAIN_TESTING`) prüft `Outbox::record()` jedes gespeicherte öffentliche Ereignis gegen den Katalog (`_doing_it_wrong` bei Verstoß, CT-06); ein leerer `course_uid` wird als `null` geschrieben | Claude | R3-12, R0-19 §5.1/§5.3/§9 CT-06 |
| E-582 | Regeln der Schema-Evolution | **R0-19 §1.4/§5.1, maschinell geprüft (`EventCatalog::evolution()`):** Minor nur additiv (neuer Schlüssel nur mit Minor-Sprung, sonst Befund `undeclared`); **Bruch** (Major) sind: Typ entfernen, Schlüssel entfernen oder von Pflicht auf optional setzen, Objekttyp ändern, `privacy_tag` hinzufügen (größere Datenklasse, sonst würden Abonnenten ohne Freigabe still ausgeschlossen), Minor senken, Stabilität `stable` senken, Envelope-Feld entfernen. Ein Tag entfernen ist Minor. **Toleranz:** Abonnenten MÜSSEN unbekannte Felder ignorieren; der Kern selbst nimmt Befehle mit jedem Minor `1.x` und unbekannten Envelope-/Payload-Feldern an, ein anderer Major (`2.0`, `0.9`) ist `ccap_incompatible_contract` ohne Inbox-Zeile; ein Major-2-Envelope an einen Major-1-Abonnenten ist ein permanenter Fehler. **Paralleler Major** (CT-12): heute hat kein Typ Major 2; wird einer eingeführt, erzeugt der Kern bis Fristende beide Majors als je eigenes Ereignis (eigene `event_id`, gleicher `idempotency_key`), der Abonnent wählt den Major in `subscribed_events()`. Abkündigung wie R0-19 §1.5 (zwei Minor-Versionen und sechs Monate; erfüllt R-3.7 der Suite-Spezifikation, E-570); die Suite-Actions CC-1…CC-4 kommen additiv als Minor | Claude | R3-12, R0-19 §1.4/§1.5, E-570 |
| E-583 | Webhook-Signaturen ohne Pro-Code im Kern | **Nur Vertrag, Testvektoren und Andockpunkt:** `docs/api/webhook-signature.v1.json` legt R0-19 §5.7 fest (`X-CC-Signature: t=<unix>,v1=<hex>[,v1=…]`, HMAC-SHA256 über `<t>.<roher Body>`, Kleinbuchstaben-Hex, Toleranz ±300 s, Rotation mit einem `v1` je aktivem Secret, `X-CC-Event-Id`, `X-CC-Delivery-Id`, Empfänger dedupliziert auf `event_id` → 202) mit 12 Vektoren (gültig, Rotation in beide Richtungen, Body/Secret/Zeitstempel manipuliert, ±301 s, fehlender Zeitstempel, nur `v0`, Großbuchstaben, leerer Body). Die Referenzprüfung liegt nur in `tests/support/`. **Andockpunkt (additiv, Vertrag v1):** Interface `ContextAwareSubscriber extends EventSubscriber` mit `handle_delivery( array $envelope, DeliveryContext $context )`; `DeliveryContext` trägt die stabile Zustell-ID (`ccap_outbox_delivery.id`, gleich bei automatischem Retry, manuellem Retry und Replay), `event_id`, Abonnent, Versuch und manuelle Wiederholungen. Der Dispatcher übergibt den Kontext nur an Connector-Abonnenten; interne Handler bleiben unverändert | Claude | R3-12, R0-19 §5.7/§9 CT-11, E-430 |
| E-584 | Replay ab Zeitpunkt/Typ (IA-03, aus E-545) | **`ConnectorRecovery::replay()`**, Admin-Formular in der Connector-Detailansicht und `wp course-captain integrations replay <id> --since=<datum> [--types=a,b] [--include-delivered] --reason=… --yes [--after=<cursor>]`; Rechte #20 + #23, Begründung ≥ 10 Zeichen immer (IA-03 „B“), Bestätigung, Request-Key, Audit `deliveries_replayed` (Zeitraum, Typen, Zähler, Lauf-Correlation-ID, ohne IDs von Personen). Je Ereignis im Log ab `since` (auf die Aufbewahrung `privacy.retention.inbox_days` begrenzt, `clamped`) und passendem Typmuster wird neu entschieden (`ConnectorRegistry::delivery_decision()`): zustellbar → fehlende Zeile `INSERT IGNORE` (Backfill nach Freigabe, INT-033), `failed|dead|skipped` → `pending` (`delivered` nur mit Flag, E-311), **immer dieselbe `event_id`**; nicht freigegebene Datenklasse → `skipped/privacy_not_granted` (INT-037); `pending|dispatching` bleibt (`unchanged`). Höchstens 10 000 Ereignisse je Lauf in Schritten zu 500 (je Schritt eine Transaktion), Cursor `next`; ein Lauf je Connector (Named Lock → `ccap_resource_busy`); pausiert → `ccap_integration_state_invalid/paused` (INT-039). Free findet nur Ereignisse, die beim Entstehen einen Abonnenten hatten (Event-Log ohne Abonnent ist Pro, E-119). Kein neues `FOR UPDATE`, Schema bleibt 1.2.0 | Claude | R3-12, R0-34 IA-03/ID-4, R0-19 §5.4 Nr. 7, E-311 |
| E-585 | Flatter-Dämpfung des Status-Audits (AB-9, aus E-545) | **Höchstens ein Audit `integration_status_changed` je Connector und Zielzustand in 10 min**; weitere Wechsel in diesem Fenster werden gezählt und im nächsten Eintrag als `suppressed` mitgeschrieben. Die Action `course_captain_connector_status_changed` feuert weiterhin bei **jedem** Wechsel (Alarmierung E-544 bleibt unverändert). Zustand in der Option `course_captain_connector_status_audit` (nicht autoload, im Deinstallationsmanifest) | Claude | R3-16, R0-34 AB-9/INT-045 |
| E-586 | Rate-Limit des Verbindungstests (IA-02, aus E-545) | **10 Tests je Connector und Stunde** für Personen (Admin-Formular), `429 ccap_rate_limited` mit `bucket: integration_action` und `retry_after` (bestehender `RateLimiter`, `ccap_rate_limit`); die CLI (Systemakteur) ist als Support-Ausweg nicht begrenzt | Claude | R3-16, R0-34 IA-02/INT-029 |
| E-587 | Suite-Providerstatus (R3-16) | **`CourseCaptain\Ops\ProviderStatus`, Schema `ProviderStatus` 1.0**, ein Datensatz je Partner/Connector: Zustand/Grund/Text, `contract` (`course`, `connector_range`, `partner`, `partner_version`, `required`, `compatible`), `connector` (Version, Fähigkeiten), `opt_in`, `paused` (Rolle), **`last_accepted_event`** (letzte vom Connector angenommene Zustellung: Zeit, Typ, `event_id`, Schema, Correlation-ID), **`last_inbound`** (letzter angenommener Befehl: Zeit, Befehl, Schema, Ergebniscode, Correlation-ID), **`last_error`** (Zeit, Fehlerklasse, `ccap_*`-Code, Fehler-ID, Correlation-ID), `queue`, `privacy.class`, `partner_reported: null`; A-Feld `skipped` (30 Tage nach Grund) nur mit #20. **Nur Daten des Kerns** (`IntegrationStatus`-Erkennung über dokumentierte Konstanten, `ccap_integration`, eigene `ccap_outbox_*`- und `ccap_inbox_event`-Zeilen); nie Partner-Tabellen/-Optionen/-Logs, nie Payload, `user_ref`, Quellreferenz oder Fehlertext. Lesen mit #22 (E-255), Connector-Akteure nie. Gleicher Datensatz auf allen Wegen (INT-052): Systemstatus → Integrationen → „Suite-Providerstatus“, REST **`GET /integrations[?filter=all]`** und **`GET /integrations/{connector}`** (#22, `no-store, private`, R0-34 §2.6/Delta R0-19 §2.3) und `wp course-captain integrations providers [--all] [--format=json]`. Kein gemeinsames Suite-Menü über Plugin-Grenzen (E-202) und kein Lesen fremder Statusseiten | Claude | R3-16, R0-34 §2.1/§2.5/§2.6/§3.2, INT-052 |
| E-588 | Was bleibt nach R3-12/R3-16 offen? | **Nachgelagert:** paralleler Major-Betrieb (erst mit dem ersten Major-2-Typ), Event-Klassen nachträglich ändern (IA-08), Reconcile-Vorschau, Zustände `hold_mode`/`outbound_catch` (AB-8), `partner_reported` (erst mit einer dokumentierten Partner-Status-API), Diagnosepaket „nur Integration X“, Lease-Fencing-Test für zwei parallele Replays (im Ein-Verbindungs-Test wie E-545 nicht nachstellbar); Pro: Hook `course_captain_event_v1`, Pull-API, Webhook-Transport mit Secrets (E-87), Egress-Allowlist; Abnahme mit echten Partnern (R3-06/R3-19) | Claude | R3-12, R3-16, R3-17, R3-19 |

## R3-17 · Workflow-Captain-Fallback und Zuständigkeitsgrenzen (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung des Free-Kern-Teils von R3-17 (Inhaberentscheidung 30.11.2026: Pro-Code nur in captain-pro; schreibende Workflow-Aktionen in Workflow Captain Pro, E-570; Nachweis `docs/r3/R3-17-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-640 | Wie erklärt ein Partner (Workflow Captain), dass er einen nativen Ablauf übernehmen kann? | **Additive Fähigkeit `flow_owner` am Connector-Vertrag v1** (Merkmal `connectors.flow_owner.v1`): Interface `FlowOwnerConnector extends Connector, EventSubscriber` mit `owned_flows()` (Ablauf → Ablauf-Major, wie `subscribed_events()`); `flow_owner` ohne Interface oder ohne `event_subscriber` → Registrierung `invalid_capabilities` (ein Übernehmer muss das auslösende Ereignis erhalten). Erklärte Abläufe werden gegen die **geschlossene Kernliste** `FlowOwnership::FLOWS` geprüft; unbekannte, native oder fremde Majors werden **ignoriert und angezeigt**, nicht abgelehnt (`invalid_key`, `unknown_flow`, `native_only`, `incompatible_flow_version`), damit ein Connector für einen neueren Kern auf einem älteren weiter Ereignisse erhält. Erklären allein ändert nichts. Kein eigener Hook `captain_suite_automation_claim_v1` (W18-Vorschlag): Der Weg läuft über den bei der Registrierung ausgegebenen `ConnectorClient` (E-430), also nur für registrierte, an ihre ID gebundene Connectoren | Claude | R3-17, R0-32 W18, E-430, E-434 |
| E-641 | Zuständigkeitsgrenze: was darf übernommen werden? | **Nur Kommunikation, nie Zustand.** Übernehmbar (Liste v1): die Mails `access_granted`, `access_expired`, `seat_claimed`, `course_completed`, `grading_completed` – informativ, verdrahtet, mit öffentlichem Auslöser (EventCatalog). **Immer nativ** (`NATIVE_ONLY` mit Grund): Gruppeneinladung (enthält das Einlöse-Token, `secret_in_mail`), Pflichtmitteilungen Zertifikat korrigiert/widerrufen und Versuch ungültig/annulliert (`required_notice`), Aufgaben-Mails (interne Ereignisse, E-581), Testmail und Betriebsalarme (`operator_tool`), noch nicht verdrahtete Mails (`not_wired_yet`), Grant-Zustände, Fortschritt/Abschluss, Zertifikatsausstellung (`course_owns_state`, Konzept Kap. 8 „Course besitzt Status/Ergebnis; Workflow orchestriert nur“) und Aufbewahrung/Löschung (`legal_duty`). Drei Betriebsarten nach W18: **nativ** (Standard), **ergänzend** (Partner abonniert nur und tut Zusätzliches – kein Eingriff in den Kern, keine Freigabe nötig außer Kap. 33), **übernommen** (E-642…E-644). Eine Workflow-Aktion `course.notify` (Kap. 8) ist nicht vorgesehen: Workflow sendet eigene Nachrichten | Claude | R3-17, R0-32 W12/W17/W18, Konzept Kap. 8/19 |
| E-642 | Wann unterdrückt der Kern eine Mail – und wann nicht? | **Erst nach dauerhafter Annahme je Vorgang (W18), sonst nativ.** Der Sendeschritt prüft vor allem anderen `FlowOwnership::native_check()`: Wartet nur, solange der angenommene Übernehmer wirksam ist (registriert, Partner aktiv, Vertrag passt, freigegeben, nicht pausiert, nicht `failed`, Ablauf mit Major 1 erklärt, Ereignis abonniert und Datenklassen freigegeben) **und** seine Zustellung des Ereignisses `pending`/`dispatching`/`delivered` ist **und** die Zeile jünger als `GRACE` = 3 600 s ist. Warten = `retry_wait`, `reason_code = handover_pending`, nächste Prüfung nach `RECHECK` = 300 s, kein Versuch gezählt, Sendelauf eingeplant. In jedem anderen Fall sendet der Kern **sofort** selbst und vermerkt `reason_code = fallback:<grund>` (`not_registered`, `incompatible`, `partner_inactive`, `halted`, `not_enabled`, `incompatible_flow_version`, `not_subscribed`, `no_delivery`, `delivery_failed`, `declined`, `grace_expired` …). **Keine Schemaänderung:** Status, Grund und Beanspruchender liegen in vorhandenen Spalten von `ccap_notification` (`status`, `reason_code`, `lock_owner` einer Endzeile); Dedupe weiter über `dedupe_key` (Typ, Empfänger, Geschäftsschlüssel mit Ereignis-ID, V-1) | Claude | R3-17, R0-32 W15/W18, R0-27 §3.3 |
| E-643 | Wie wird „keine Doppelaktion, keine verlorene Aktion“ garantiert? | **Ein CAS auf einer Zeile.** `ConnectorClient::claim_flow( $flow, $event_id, 'take'|'decline' )` legt die Zeilen des Ereignisses bei Bedarf an (gleiches `record_event()`, Dedupe) und setzt sie mit `UPDATE … WHERE status IN ('queued','retry_wait')` auf `suppressed/handed_over` (`lock_owner = connector:<id>`); der native Versand holt dieselbe Zeile mit demselben Muster nach `sending`. Wer zuerst kommt, handelt; der andere sieht `native` bzw. verliert den CAS. `sending` und `unknown` (Lease abgelaufen, vielleicht gesendet, V-4) sind nie beanspruchbar. Wiederholte Zustellung (at-least-once, Replay) und wiederholte Beanspruchung liefern `already_claimed` – der Partner dedupliziert seinen Lauf über die `event_id` (W5). `decline` gibt den Vorgang sofort zurück (`handover_declined`, fällig jetzt). Ein Connector, der gerade nicht Übernehmer ist (auch ein anderer Connector), erhält `409 ccap_integration_state_invalid` mit `reason`; der Ablauf hat höchstens einen Übernehmer | Claude | R3-17, R0-32 W5/W9/W18, E-432 |
| E-644 | Betreiberfreigabe der Übernahme (E-259) | **Ausdrücklich je Connector und Ablauf, sichtbar, jederzeit abschaltbar.** Annahme nur, wenn der Connector den Ablauf jetzt wirksam übernehmen kann (sonst `409 ccap_integration_state_invalid` mit Blocker), mit Cap #20, Bestätigung im Admin, Nonce je Aktion und Connector, Audit `integration.flow_accepted` (Rolle statt Person); Rücknahme (`integration.flow_withdrawn`) macht wartende Vorgänge sofort fällig. Option `course_captain_flow_handover` (nicht autoload, Deinstallations-Manifest). **Abschalten des Connectors (Opt-out) beendet alle Annahmen** (Audit mit `cause: disabled`); eine neue Freigabe braucht eine neue Annahme. **Abwesenheit** (Lizenz abgelaufen, Add-on deaktiviert, Partner inaktiv, Vertrag inkompatibel, Pause, `failed`) lässt die Annahme stehen wie die Freigabe (E-620), wirkt aber nativ; nach der Rückkehr übernimmt der Connector neue Vorgänge ohne neue Annahme. Admin-Hinweise auf allen Course-Captain-Seiten: „übernimmt …“ (info) und „führt wieder selbst aus …“ (warning) | Claude | R3-17, E-259, R0-34 D34-8, E-620 |
| E-645 | Diagnose im Providerstatus | **Additives Feld `ownership_claims`** im Datensatz `ProviderStatus` 1.0 (Schema-Version bleibt 1.0, Felder sind additiv), gleich in PHP, REST `GET /integrations[/{connector}]`, CLI und Admin (INT-052): je Ablauf `{flow, state: proposed|accepted|rejected, since, by_role, effective, reason}`; `null` für Partner ohne Connector. Abweichung zu R0-34 §2.1 (`{scope, since, state: proposed|accepted|revoked}`): Schlüssel `flow` statt `scope`; `revoked` wird nicht als Zustand geführt (die Historie steht im Audit), dafür `rejected` für ungültige Erklärungen und `effective`/`reason` für den Fallback | Claude | R3-17, R3-16, R0-34 §2.1 |
| E-646 | F-24: Einstiegspunkte `course.enroll`/`course.revoke` im Kern jetzt? | **Nein – nur Entwurf, kein Code.** Gründe: die Suite-Spezifikation 1.0.0 reserviert nur den Präfix (E-570), die Actions kommen mit einem MINOR (F-24, CC-1…CC-4); der Befehlsprozessor wird parallel von R3-19 geändert; E-580 ist offen. **Entwurf für das MINOR:** zwei Befehle über `ConnectorClient::command()` (keine globale Funktion, E-291), Envelope wie die Grant-Befehle; Pflichtfelder `idempotency_key`, `causation_id` (Schleifenschutz W5), `user_id`, `course_uid`, `reason_code`, `source_reference` = Workflow-Lauf/-Schritt; feste Quelle `workflow`, Widerruf nur eigener `workflow`-Grants (`ccap_source_not_allowed`, R0-07 §4.10); Tagesgrenze je Connector (Bucket `workflow_action`, `429 ccap_rate_limited`); Betreiber-Schalter ab Werk **aus** (`404 ccap_feature_unavailable`, `reason: actions_disabled`), Merkmal erst bei eingeschaltetem Schalter; Audit je Befehl. Bis dahin kann ein Connector mit `grant_source` nach Betreiberfreigabe (Kap. 33) nur die vorhandenen Grant-Befehle seiner eigenen Quelle nutzen (R3-01) | Claude | R3-17, E-570, E-39b, F-24, R3-19 |
| E-647 | Was bleibt nach R3-17 offen? | **Partnerseite:** Workflow-Captain-Connector mit `flow_owner` (Workflow Captain Pro, E-570), Abnahme mit dem echten Partner (R3-06/R3-19). **Kern später:** weitere übernehmbare Abläufe, sobald es sie gibt (Erinnerungen, `certificate_issued`, `access_transferred` nach ihrer Verdrahtung) als Minor der Liste; einstellbare Wartezeit statt fester 3 600 s; Vorgangsliste „übernommen/Fallback“ im Mail-Protokoll; F-24-Befehle (E-646). **Für die Inhaberin offen:** E-580 (Hook/Pull-API Pro) unverändert | Claude | R3-17, R3-06, R3-19, E-580 |

## R3-19 · Suite-Vertragsfehler und doppelte Finanzereignisse (Claude, 30.11.2026)

Technische Festlegungen bei der Umsetzung des Free-Kern-Teils von R3-19 (Inhaberentscheidung 30.11.2026: Pro-Connectoren nur in captain-pro `addons/course-captain-pro`, Schlüssel `course.commerce`/`course.membership`; Nachweis `docs/r3/R3-19-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-660 | Wie meldet ein registrierter Connector, dass die **Partnerversion** zu alt oder zu neu ist (FIN-044, R0-34 INT-003; offen aus E-506/E-625)? | **Additiv im Vertrag 1.x:** `PartnerDetection::active( $version, $required = '' )` nimmt optional den Partner-Versionsbereich in `ContractRange`-Syntax. Liegt die erkannte Version außerhalb (oder fehlt sie, oder ist der Bereich ungültig – fail-closed), wird der Connector `active_incompatible` mit Grund `version_too_low` bzw. `version_too_high` (`ContractRange::below()`) und Fehlerklasse `incompatible_contract`; der Vertragsbereich wird vorher geprüft (`connector_contract_mismatch` hat Vorrang). Folgen wie bei jedem `active_incompatible`: kein Austausch, Befehle `409 ccap_incompatible_contract` (nicht wiederholbar, jetzt mit `data.reason`) ohne Inbox-Zeile, Einlöseweg R-52 `ccap_feature_unavailable`, offene Zustellungen bleiben `pending` (E-620), Grants unverändert (FR-20), Freigabe bleibt; nach dem Partner-Update ohne neue Freigabe wieder `connected`. `partner.required` im Statusdatensatz zeigt bei diesen Gründen den Partnerbereich (sonst wie bisher den Vertragsbereich), der vorhandene Text „Gefunden … Benötigt …“ gilt für beide Gründe (keine neuen Texte). Ohne `$required` unverändert | Claude (R0-19 §6, R0-34 §2.1/INT-003, R0-40 §3.1) | R3-19, R3-04, R3-11, R3-16 |
| E-661 | Welcher Akteur steht an Grant-Ereignissen aus `source.sync` und Reconcile? (Fehler F-1) | **`connector:<connector-id>`** wie bei `grant.create`/`revoke`/`suspend`/`resume` (dokumentiert in `docs/API.md`). Bisher setzte der `GrantReconciler` `connector:<source_type>`; ein Quelltyp mit `_` (`woo_order`, R0-40 §2.2) ergab ein `actor_ref` außerhalb des Envelope-Formats `[a-z0-9-]` (Katalogverstoß, E-581) – jedes Grant-Ereignis eines Woo-Connectors wäre gegen `event-envelope.v1.schema.json` ungültig gewesen. `GrantReconciler::reconcile()` nimmt den Akteur optional (Befehlsprozessor und `ConnectorRecovery::reconcile()` übergeben den Connector); ohne Akteur wird der Quelltyp mit `-` statt `_` verwendet | Claude (R0-19 §5.1, E-581) | R3-19, R3-01, R3-02, R3-10, R3-12 |
| E-662 | Wie wird R3-19 im Free-Kern abgenommen, und was bleibt in captain-pro? | **Fixture-getriebene Vertragssuite gegen den echten Kern:** 13 partnerneutrale JSON-Fixtures `tests/fixtures/financial/fx01…fx13-*.json` (Format `fixture.schema.json`, Schritte und Erwartungen ohne Partnercode und ohne Geldbeträge in Kernspeichern), abgespielt von `tests/integration/FinancialEventsContractTest.php` mit den Test-Doubles `FinancialPartner`/`FinancialSource` (Profile `voucher`, `order`, `affiliate` als neutrale Nachbildung von E-502/E-466); dazu deterministische Verschränkungen FES-001/FES-002, Mehrprozesstest FES-003 (`RaceRunner`, lokal ohne pcntl übersprungen), Handshake FES-004 und statische Invarianten FIN-050/FIN-053 (Unit). **captain-pro** spielt dieselben Fixtures über einen eigenen Treiber gegen die echten Connectoren `woocommerce`/`voucher-captain`/Membership (`tests/Course*`) und deckt die E-Zeilen (FIN-051/052/054/055 mit echtem Shop, Affiliate- und Voucher-Plugin), FIN-043 (Lizenz, E-93) und die Saga-Schritte (Retry-Job, Fristen) ab. R3-19 wird hier mit dem Vermerk „Pro-Seite E2E in captain-pro“ abgehakt | Claude (Inhaberentscheidung 30.11.2026, R0-40 §6) | R3-19, R3-06 |
| E-663 | FR-20 sagt „neue Ereignisse `pending`“, E-620 „während der Abwesenheit keine Zustellzeilen“ – was gilt für einen fehlenden oder deaktivierten Partner? | **E-620 bleibt:** schon offene Zustellungen bleiben `pending`; für Ereignisse während der Abwesenheit entstehen keine Zeilen, nach der Rückkehr holt das Replay (E-584) sie mit derselben `event_id` nach (FX-10). FR-20 ist damit im Ergebnis erfüllt (kein Ereignis geht verloren, keines wird doppelt angewandt); eine automatische Nachlieferung ohne Betreiberaktion wäre eine neue Funktion (Event-Log ohne Abonnent ist Pro, E-119) | Claude (R0-40 §5 FR-20, E-620, E-584) | R3-19, R3-11, R3-12 |

## R3-06 · Gemeinsames Integrations-Gate – Kern-Teil (Claude, 30.11.2026)

Technische Festlegungen beim Kern-Teil von R3-06 (Inhaberentscheidung 30.11.2026: echte Connectoren nur in captain-pro `addons/course-captain-pro`, Schlüssel `course.commerce`; Nachweis `docs/r3/R3-06-nachweis.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-680 | Wie wird das gemeinsame Gate im Free-Kern abgenommen, und gilt „Voucher allein“ (Kap. 32.3 Nr. 4) noch, obwohl §7 es als Faktenkorrektur gestrichen hat? | **Kern-Abnahme mit neutralen Doubles:** `FinancialPartner` unter den Katalog-IDs `woocommerce` (Profil `order`) und `voucher-captain` (Profil `voucher`), nur über den Connector-Vertrag v1, Testklasse `tests/integration/IntegrationGateTest.php` (IGT-001…IGT-008) plus Zuordnung aller übrigen Gate-Kriterien zu vorhandenen Tests (Nachweis §2). **„Voucher allein“ wird im Kern geprüft:** die Streichung in §7 beruhte darauf, dass Voucher WooCommerce voraussetzte; seit E-31/E-305/E-504 gibt es den direkten Kurskanal (R-52, Grant-Quelle des Voucher-Connectors) ohne Shop. Die Streichung gilt nur noch für den Woo-Produktzielweg; ob der echte Voucher Captain ohne WooCommerce installiert werden kann, prüft captain-pro | Claude (Kap. 32.1 „unabhängig aktivierbar“, Kap. 32.3) | R3-06, R3-04, R3-19 |
| E-681 | Kombinierte Bestellung (Woo-Kauf teils mit Gutschein/Geschenkkarte bezahlt): wer ist die Quelle, und was garantiert der Kern gegen Doppel-Grants? | **Die Bestellposition ist die einzige autoritative Quelle** (FIN-INV-06, R0-40 §1.1 „Woo-Kauf mit Gutschein als Zahlung“): die Gutschein-Einlösung als Zahlungsmittel trägt kein Kursziel und erzeugt keinen Grant. Der Kern garantiert genau einen Grant je Quelle, Position, Revision und Ziel (`UNIQUE grant_source`), Idempotenz je Schlüssel, `stale` für wiederholte Zustände und einen Zugang mit einem `access.changed` bei mehreren unabhängigen Quellen (FIN-055). Meldet ein Partner fälschlich dieselbe Position mit Kursziel unter eigener Quelle, kann der Kern das nicht erkennen – das verhindert das Partner-Mapping (captain-pro) | Claude (Kap. 32.2, R0-40) | R3-06, R3-05 |
| E-682 | Was bedeutet „beide deaktiviert“ für Bestands-Grants und Anzeige? | **Keine Änderung an Grants, keine Grant-Ereignisse, keine übersprungenen Zustellungen** (ACCESS-09, Z-6, E-620), Zugang bleibt; der Integrationsbereich zeigt beide Partner aus dem Katalog als `inactive/plugin_inactive`. Das **Opt-out** des Betreibers beendet offene Zustellungen (`skipped`, IA-07), widerruft aber nie. Ein Partner ohne die Daten (Neuinstallation) widerruft über den Reconcile nichts; mit `enrollment.source_disabled_policy = keep_and_flag` werden die Grants zur Prüfung markiert und bei Rückkehr der Daten entmarkiert | Claude (Kap. 34.3, 35.2) | R3-06, R1-43, R3-10 |
| E-683 | Fehler F-1: die Löschung ließ `user:<id>` in Outbox-Ereignissen stehen | **Neutralisieren in der Löschtransaktion:** `PrivacyService::erase_user()` setzt `user_ref = NULL` in Spalte und gespeichertem Envelope aller Outbox-Ereignisse der Person (R0-17 §5.2, R0-31 RT-27). Ereignisse und offene Zustellungen bleiben (die Partner erfahren das Ende der Kauf-Grants mit `account_deleted`), die Zuordnung läuft über `object_id`. `user_ref` ist im Envelope v1 optional; Eintrag im API-Changelog. Die Inbox speichert keinen Personenbezug (nur Befehl, Objektreferenz, Hash) und bleibt unverändert | Claude (R0-17 §5.2) | R3-06, R1-17, R3-12 |
| E-684 | Fehler F-2: wo sehen Betreiber beendete und fehlgeschlagene Zugänge eines Lernenden? | **In der Lernenden-Verwaltung:** Kursseite mit Abschnitt „Beendete oder fehlgeschlagene Zugänge“ (neueste 20 der Status `revoked`/`failed`, je Zeile Person mit maskierter Adresse und Link, Umfang, Status, Grundcode, Quelle, letzte Änderung), Detailseite einer Person mit „Zugangsverlauf“ (alle Grants im Kurs, höchstens 20). Grund = `revocation_reason`, sonst Grundcode des letzten Grant-Ereignisses; nur Codes, nie Freitext, Recht VIEW_LEARNER je Zeile. Keine neue Route, kein neues Recht | Claude (R3-FIRST-107, R0-34) | R3-06, R3-13 |
| E-685 | Betreiberpfad nach einem Backup-Restore mit Connector-Daten | **Restore → Reconcile je Connector** (Batch über die bekannten Referenzen, E-543) bzw. je Referenz; erneut gesendete alte Befehle sind `duplicate`, spätere `stale`/`unchanged`. **Grenze:** Quellobjekte, die erst nach dem Backup entstanden sind, kennt der Kern nach dem Restore nicht – Reconcile mit der Referenz aus dem Partner oder Backfill des Connectors (captain-pro, R3-02); Replay (E-584) für die Gegenrichtung | Claude (R0-16, R3-10) | R3-06, R3-10, R3-02 |
| E-686 | Wann ist das Gate R3-06 abgehakt, und was gilt für Upgrade und Lizenzserver offline? | **Nicht mit dem Kern-Teil:** R3-06 bleibt offen bis zum Pro-Teil in captain-pro (echter WooCommerce, kombinierte Bestellung mit echtem Voucher Captain, Lizenzserver offline FIN-043) und der Freigabe durch die Inhaberin; im TODO und in R0-12 steht der Kern-Teil als **Teilstand**. Upgrade wird mit den vorhandenen Tests (UPG-001…UPG-006, REC-023, CONN-013, E90-001…003; Connector-Grants, Zustellungen und Inbox sind dort Bestand) belegt, ohne neuen Test. Lizenzserver offline hat im Kern keinen Code (kein Lizenzclient, R0-39, E-93); Kern-Beleg ist CORE-10/LIC-007/LIC-008 und „kein ausgehender Request“ (IGT-001) | Claude | R3-06, R3-09 |
| E-687 | Wie liest ein Connector die quellgebundene Platzgruppe einer Bestellposition, ohne `ccap_group` direkt zu lesen (captain-pro PR #55, `FrozenMapper::stored_group()`)? | **Über die vorhandene Connector-Abfrage `grants`**, additiv um `groups[]` erweitert (Merkmal `connectors.source_groups.v1`): nur eigene Quelle und Referenz (Quellisolation wie bei den Grants, Opt-in nötig), je Gruppe `group_uid`, `source_line`, `status`, `seats`, `occupied`, `owner_ref`, `valid_from`, `valid_until`, `source_revision`, `targets`. Immer frisch aus der Datenbank (kein K1/K2-Cache: der Connector vergleicht mit Partnerzustand). Im Kern `GroupService::find_by_source()`/`find_by_reference()` (intern, kein `@api`, keine globale Funktion, E-291). Kein Schreibweg – Änderungen weiter nur über `source.sync` (`sync_source_group()`) | Claude (Hinweis aus captain-pro PR #55, R0-19 §4.1 Klasse L) | R3-06, R3-02, R3-01 |
| E-688 | Soll der Datenschutz-Export `cc-grants` die Quellreferenz enthalten (R0-17 §5.2 sagte „ohne Quellinterna“)? | **Ja, `source_id` wird exportiert** (Art. 15: die Bestell-ID bzw. der Einlöseschlüssel ist personenbezogen, DK-07, und die Person braucht ihn, um Zugang und Kauf beim Partner zuzuordnen). Der Einlöseschlüssel (`ccap:v1:{hmac32}:{n}`, R0-40 §2.3) enthält keinen Klarcode; Referenzen fremder Quellen könnten eine Adresse enthalten – E-Mail-Adressen werden deshalb wie in Gruppenlisten maskiert (`a***@example.org`, `PrivacyService::mask_reference()`). Weitere Quellinterna (Zeile, Revision, Metadaten, Grundtexte) bleiben draußen; R0-17 §5.2 ist angepasst. Ändert die frühere Lesart „ohne Quellinterna“ | Claude (Hinweis aus captain-pro PR #55, R0-17 DK-07) | R3-06, R1-17 |

## SET-CC-P1…P6 · Prüfphase, Schlussrunde (Claude, 30.11.2026)

Festlegungen bei der Schlussrunde der Prüfphase über alle neuen Einstellungsfunktionen (Nachweis `docs/r1/SET-CC-pruefphase.md`); die Inhaberin kann sie jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-700 | Was prüft die Schlussrunde, wenn P1/P2/P4/P5/P6 schon am 23.11. abgenommen wurden? | **Alles, was danach dazukam** (SET-CC-02 Aufbewahrung mit Registerversion 4, E-245, RR-4; SET-CC-06 Rechtstexte; SET-CC-07 Länderprofile; SET-CC-08 Zertifikat-Vorgaben), die offenen Punkte der ersten Runde und **P3 erstmals**. Die automatischen Prüfungen der ersten Runde laufen unverändert weiter. Je Rolle wird der Prüfumfang festgehalten, damit „kein Befund“ nachvollziehbar ist; jeder behobene Befund hat einen Test, der ohne die Korrektur fehlschlägt | Claude (Auftrag Inhaber 23.11.2026, TODO „Prüfphase“) | SET-CC-P1…P6 |
| E-701 | Braucht „Tab zurücksetzen“ dieselben Risiko-Bestätigungen wie das Speichern? (P1-01) | **Ja.** Die Bestätigungsseite zeigt jedes Risiko, das ein Speichern der Vorgabewerte auslösen würde (`RiskRules::detect()` auf `Settings::reset_values()`), mit dem Text des Risikodialogs; ihr Absenden gilt als Bestätigung und steht als `confirmed_risks` im Audit `settings_reset`. Bei RC-23 nennt die Seite, dass gelöschte Daten nicht wiederherstellbar sind (statt „Versuche und Zertifikate nicht betroffen“). WP-CLI `reset <tab> --yes` verlangt bei Risiken `--confirm` (Exit 1 sonst). Der Dienst `Settings::reset()` prüft selbst nicht (wie `save()`: Bestätigungen gehören den Einstiegspunkten) | Claude (R0-30 D-8, RC-23 aus SET-CC-02) | SET-CC-11, SET-CC-12, SET-CC-02 |
| E-702 | Was bedeutet ein Teil-JSON-Objekt bei `settings set <tab.feld>`? (P1-02, P5-01) | **Nur die genannten Unterschlüssel ändern sich**, die übrigen behalten ihren aktuellen Wert (wie `tab.feld.unter`); `reset <tab.feld>` setzt weiterhin alle Unterschlüssel auf die Vorgabe. Unbekannte Unterschlüssel sind ein Fehler (`ccap_invalid_param` mit der Liste der bekannten), Fehlermeldungen nennen das tatsächlich fehlerhafte Feld bzw. den Unterschlüssel mit seiner Regel. Import und Formular sind nicht betroffen (Export und Formular liefern immer vollständige Objekte; die Import-Vorschau zeigt jede Änderung) | Claude (SET-CC-12) | SET-CC-12 |
| E-703 | Gehören die Rechtstext-Verweise auch unter die eigenständigen Zertifikatsseiten? (P3-01) | **Ja, technisch:** öffentliche Prüfseite, „Meine Zertifikate“ und die Zertifikatsansicht zeigen denselben Fuß wie der Lernbereich (nur gesetzte Verweise und die Erklärung zur Barrierefreiheit), beim Drucken ausgeblendet. **Ob** ein Verweis Pflicht ist, entscheidet der Betreiber nach Rechtsprüfung (NR1-02); das Plugin setzt keinen Verweis von sich aus | Claude (SET-CC-06, R0-29 §2.5) | SET-CC-06, SET-CC-P3 |
| E-704 | Wie wird verhindert, dass eine Auswahl in den Editor-Kästen beim Neuzeichnen nach dem Speichern verloren geht? (P2-01, offen aus Runde 1) | **Kästen sperren:** vom Speichern der Metaboxen bis zum Neuzeichnen sind die Kurs-Captain-Kästen `aria-busy="true"` und `inert`; danach wieder bedienbar, Fokus zurück auf das Steuerelement; ein Netzfehler hebt die Sperre ebenfalls auf. Prüfung im Browserlauf `flow-author.js` | Claude (UI-F6, SET-CC-P2) | UI-F6, SET-CC-P2 |
| E-705 | Datumsform auf Zertifikaten und Texte für Österreich/Schweiz (P3-02, P3-03) | **Wartet auf Inhaber.** Empfehlung: neue Zertifikate speichern das Datum beim Ausstellen zusätzlich als langes Datum in der Zertifikatssprache im Snapshot (gedruckte Werte bleiben unveränderlich), die Prüfseite zeigt daneben ISO; `de_CH` als abgeleitete Übersetzung (`ß` → `ss`) bei der nächsten Übersetzungsrunde. Bis dahin bleiben ISO-Datum und `de_DE` für `de_AT`/`de_CH` | Claude (R0-29 §2.4/§2.5, R0-25 §3.0) | SET-CC-08, SET-CC-07, SET-CC-P3 |
| E-706 | Wann gelten SET-CC-P1…P6 als erledigt? | **P1, P2, P4, P5, P6:** alle Befunde der Schlussrunde behoben; der Haken bleibt mit dem Vermerk „CI ausstehend“, bis die CI des PR grün ist. **P3** bleibt offen, solange E1, E4, E7 und die Rechtsprüfung (NR1-01/NR1-02) ausstehen; technisch ist P3 abgeschlossen (P3-01 behoben, alles Übrige gekennzeichnet) | Claude (TODO „Prüfphase“: erledigt = behoben oder begründet gekennzeichnet und CI grün) | SET-CC-P1…P6 |

## SUITE-109/SEAM-105 · Admin-Integrationsübersicht, Kern-Teil (Claude, 07.12.2026)

Technische Festlegungen beim Kern-Teil von SUITE-109 („Admin-Diagnose“) und SEAM-105 („Admin-Integrationsübersicht“); Nachweis `docs/r3/SUITE-109-SEAM-105-nachweis.md`. Produktfragen (gemeinsames Suite-Dashboard FLOW-006, Partnerstatus aus Partner-APIs, Weitergabe an Dritte) sind ausdrücklich **nicht** entschieden; die Inhaberin kann alles hier jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-740 | Wie werden Fehlerklassen „übersetzt“ angezeigt (R0-34 §3.3 „Allgemein“), und mit welchem nächsten Schritt? | **Ein Katalog `IntegrationHelp` je Fehlerklasse des Connector-Vertrags** (13 Klassen, Unbekanntes = `internal`): Bezeichnung, Klartext „was ist passiert“, nächster Schritt und Retry-Hinweis `auto` (vorübergehend: `timeout`, `network`, `rate_limited`, `partner_error`, `hold_mode`), `after_fix` (erst Ursache beheben: `auth_failed`, `not_configured`, `incompatible_contract`, `validation`, `internal`, `conflict`, `not_allowed`), `never` (`retention`); dazu ein nächster Schritt je gestörtem Zustand (Handlungshinweis-Spalte R0-34 §3.3). Der Code steht immer klein daneben; Texte de_DE „du“, de_DE_formal „Sie“. REST bleibt unverändert (maschinenlesbare Codes), damit kein öffentlicher Vertrag wächst | Claude (R0-34 §3.3, R0-19 §6) | SEAM-105, SUITE-109 |
| E-741 | Ändert der Retry-Hinweis das Verhalten von IA-04 (Retry)? | **Nein.** Retry bleibt wie R0-34 IA-04 (jede `failed`/`dead`-Zustellung, höchstens 5 manuelle Wiederholungen, 1 000 je Lauf, Idempotenzschlüssel, CAS-UPDATE, Audit `delivery_retried`, nicht im Zustand ohne Austausch). Eine Sperre von Klassen wie `validation` für Retry wäre eine Änderung des beschlossenen Katalogs und bleibt der Inhaberin vorbehalten; die Oberfläche sagt stattdessen, wann ein Retry hilft | Claude (R0-34 §4.1/§4.2) | SUITE-109 |
| E-742 | Wie sieht der „Supportexport“ aus? | **Diagnose-Export je Integration nach R0-34 §5**: Admin-Knopf auf der Connector-Detailseite (admin-post `ccap_ops_integration_export`, Nonce je Integration, Cap `ccap_view_system_status` wie das Gesamtpaket) und `wp course-captain diagnostics --integration=<id>`. Inhalt: Manifest mit `scope: integration`, Versionen, Umgebung, Prüfungen H-25/H-26/H-28/H-34/`connectors`, genau ein `integrations[]`-Eintrag (Providerstatus, letzte Annahme/letzter Fehler, Hilfecodes, höchstens 50 Fehlerereignisse als Metadaten, je 20 Einträge Zustands- und Aktionsverlauf aus dem Audit mit Allowlist: Aktion, Zeit, Akteurtyp, Zähler/Klassen/Rollen). **Abweichungen von §5 (strenger):** kein `object_id`-HMAC und kein `partner_code` (der Kern speichert keinen), `config`/`endpoint` entfallen (Free-Connectoren haben keine gespeicherten Einstellungen, kein Webhook); Referenzen der letzten Annahme/des letzten Fehlers laufen durch den Scrubber (`<email>`, `user:<id>`) und danach durch die E-688-Maske. Höchstens 1 MB, Fehlerereignisse werden zuerst gekürzt. Audit `diagnostics_exported` am Objekt `integration`. Nur Download für den Betreiber, **keine** automatische Übermittlung an Dritte | Claude (R0-34 §5, R0-13 §2.2, E-688) | SUITE-109, SEAM-105 |
| E-743 | Wird der Verbindungstest (IA-02) auditiert? | **Ja, jetzt wie R0-34 §4.3 gefordert:** `integration_tested` mit `ok` und `error_class`, geschrieben nach dem externen Aufruf (ID-6, kein Mutex um `health_check()`); ein durch das Rate-Limit abgewiesener Versuch schreibt nichts. Keine Sperre gegen parallele Tests (ID-6 verbietet externe Aufrufe unter Mutex); Schutz bleibt das Limit 10 je Connector und Stunde (E-586) | Claude (R0-34 IA-02, §4.2 ID-6, §4.3) | SUITE-109 |
| E-744 | Wann werden SUITE-109/SEAM-105 abgehakt? | **Nicht mit dem Kern-Teil.** Offen bleiben: gemeinsame Suite-Übersicht über Plugin-Grenzen (FLOW-006, E-202), `partner_reported` aus einer dokumentierten Partner-Status-API (R0-34 §2.6), Kompatibilitätsmatrix in CI (SEAM-108) und der Pro-Teil (echte Connectoren in captain-pro, R3-06/E-686). Die TODO-Zeilen erhalten den Vermerk „Teilstand“ mit Nachweis | Claude (TODO „erledigt = ohne Inhaberentscheidung vollständig“) | SUITE-109, SEAM-105 |
| E-730 | Wie geht der Live-E2E-Flow 2 mit der Fixture-Frage Q-A3-010 (Rechtestatus `unknown`) um, die der Core seit 996af98 beim Ziehen zurückhält? | **Erst prüfen, dann freigeben:** Der Test liest die Fragenzahl aus der gezogenen Sitzung statt einer Konstante und vergleicht sie mit dem Pool-Stand aus `live-setup.php exam-pool` (Soll minus zurückgehaltene Fragen). Der erste Lauf prüft die Sperre (29 von 30, Q-A3-010 weder in der Sitzung noch im Prüfungsraum), bricht diesen Versuch ab und gibt die Rechte wie die Auslieferungs-Golden-Master frei (`release-rights` → `NeutralFixture::release_rights()`); danach läuft die volle, nachweisfähige Prüfung bis zum Zertifikat. Nur die Zahl anzupassen reicht nicht: eine verkürzte Prüfung (`reduced`) ist nie zertifikatsfähig (R0-08 §4.1), Flow 2 soll aber den Nachweis zeigen. Produktverhalten unverändert; Integrationstest `RightsDeliveryTest` deckt die Sperre zusätzlich ab | Claude (R0-10 §2.2, R0-08 §4.1, R1-18 B-4) | R1-18 |

## J-12 · Sharding der Integrationssuite (Claude, 07.12.2026)

Anlass: M-M (MySQL 8.4) lief am 30.11.2026 ins 45-min-Limit (819/923 grün, kein Test rot); Umsetzung in `.github/workflows/ci.yml`, `tools/ci/shard-tests.php`, Beschreibung R0-18 §1.6. Die Inhaberin kann die Festlegungen jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-720 | Wie wird J-12 schneller, ohne das Limit weiter anzuheben oder Tests wegzulassen? | **Sharding:** jede DB-Zeile läuft in `CCAP_J12_SHARDS` = **3** Shards (Matrix `row × shard`, je Kombination eigener Runner und eigene DB). Geteilt wird nach **ganzen Testdateien**, nie nach Methoden; jeder Test läuft in genau einem Shard, keiner wird übersprungen, ausgeschlossen oder abgeschwächt. Ziel < 25 min je Shard auf M-M | Claude (Auftrag Inhaber 07.12.2026; R0-18 §4.3 „Suiten nach Laufzeit splitten, nie Pflichtkataloge verschieben“) | J-12, R0-18 §1.6 |
| E-721 | Wie wird deterministisch verteilt? | `tools/ci/shard-tests.php`: Dateien wie PHPUnit finden, nach bekannter Laufzeit (`tools/ci/integration-weights.json`; neue Dateien: Testmethoden × mittlere Sekunden je Test) „längste zuerst auf den leichtesten Shard“, Gleichstand nach Pfad/Shard-Nummer. Je Shard eine erzeugte Kopie der Konfiguration mit allen Einstellungen und Gruppenfiltern. Die Gewichte beeinflussen nur die Balance, nie den Umfang; Auffrischen mit `shard-tests.php weights` aus JUnit-Logs (Start: lokaler Volllauf MariaDB 12.3 vom 07.12.2026, ohne pcntl) | Claude | J-12 |
| E-722 | Wie wird sichergestellt, dass die Shards die ganze Suite sind? | Eigener Job **„J-12 integration shard check“**: `phpunit --list-tests` der vollen Konfiguration gegen die Vereinigung der Shard-Listen (Single- und Multisite); rot bei fehlendem, doppeltem, unbekanntem Test, leerem Shard oder Datei in keinem/mehreren Shards. Keine Handliste; neue Testdateien sind automatisch dabei. Unit-Test `tests/unit/ShardTestsTest.php` (J-11) prüft Aufteilung und Vergleich | Claude | J-12, J-11 |
| E-723 | Limits und DB-Optionen | `timeout-minutes: 45` je Shard **unverändert** (nicht angehoben); DB-Images und Serveroptionen unverändert, `retries = 0` bleibt (§4.2). Überschreitet ein Shard 25 min, warnt „J-12 integration“ (Annotation); dann Gewichte aus einem M-M-Lauf auffrischen oder `CCAP_J12_SHARDS` erhöhen | Claude | J-12 |
| E-724 | Welcher Check ist stabil/Pflicht? | Sammeljob **„J-12 integration“** (id `integration`), grün nur, wenn Shard-Check und alle Shards aller Zeilen grün sind (M-MS nur, wo er läuft); er prüft über die Jobs-API des Laufs, dass Shard 1…N jeder Zeile gelaufen ist (`permissions: actions: read`; ein künftiger `release.yml`-Aufrufer per `workflow_call` muss `actions: read` gewähren). Branch-Schutz auf `main` gab es am 07.12.2026 nicht (`404 Branch not protected`, Rulesets leer); bei Einrichtung „J-12 integration“ verlangen. JUnit je Shard als `junit-integration-<Zeile>-shard<k>`, je Zeile zusammengeführt wieder als `junit-integration-<Zeile>` | Claude | J-12, R1-01 (Branch-Schutz) |
| E-725 | Wird M-MS auch geteilt? | **Ja**, gleich (3 Shards, nur nightly/manuell/Release). MS-002 braucht die Multisite-Installation des PHPUnit-Laufs und läuft einmal, in Shard 1 nach dessen PHPUnit-Lauf | Claude | J-12 M-MS, KOMP-001/002 |
| E-726 | Reihenfolgeabhängige Tests | Keine `@depends` über Klassengrenzen, kein `setUpBeforeClass` in `tests/integration`; `executionOrder="random"` gilt weiter je Shard. KOMP-130 (`CompatibilityNamesTest`) ist seit `2bdfdff` reihenfolgeunabhängig; `ConcurrencyGaps2Test` (CON-009, pcntl) bleibt als ganze Datei in einem Shard mit unveränderter PHP-Einrichtung. Ein Test, der nur in der Gesamtreihenfolge grün ist, gilt als Testfehler (§4.2 Nr. 1), nicht als Grund, Dateien fest zu koppeln | Claude | J-12 |

## P2 · Neutrale Kern-Nähte für Pro und Zertifikatsnummern (Claude, 07.12.2026)

Technische Festlegungen beim Paket P2 (SET-CC-08 Nummernschema nach E-384, Zertifikatsvorlagen-Naht für K-05/K-06, Ergebnis-Lese-API für das Pro-Notenbuch, R3-07-Folge aus captain-pro, Admin-Menü-Action); Nachweis `docs/r3/P2-pro-seams-nachweis.md`, Vertrag `docs/API.md` §7. Der Kern enthält keine Pro-Funktion. Die Inhaberin kann alles hier jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-820 | Welche Muster sind für `certificates.number_scheme` gültig? | **`{SEQ}` genau einmal, `{YEAR}` höchstens einmal, sonst nur `A–Z a–z 0–9 . _ / # -`, höchstens 40 Zeichen; leer = bisherige Nummer `CC-XXXX-XXXX` aus der UID.** Keine Leerzeichen und keine weiteren Platzhalter (Monat, Kurs), damit Nummern in URLs, Dateinamen und Prüfeingaben ohne Kodierung funktionieren. Prüfung im Einstellungsregister (Formular, CLI, Import gleich) | E-384 („frei einstellbar mit `{YEAR}` `{SEQ}`“) | SET-CC-08 |
| E-821 | Wie wird `{SEQ}` formatiert? | `{SEQ}` ohne führende Nullen, `{SEQ:n}` (n = 1…9) mit Nullen auf **mindestens** n Stellen; eine längere Nummer wird nie gekürzt (Eindeutigkeit vor Optik) | Claude | SET-CC-08 |
| E-822 | Zähler, Eindeutigkeit, Nebenläufigkeit | **Ein Zähler je Muster-Art**: mit `{YEAR}` je Jahr (`certificate_no:<Jahr>`, Jahr in der Website-Zeitzone; beginnt bei 1), sonst einer (`certificate_no`). Die Zählerzeile wird als erste Sperre in der Ausstelltransaktion gesperrt (`FOR UPDATE`) und erst beim Anlegen erhöht: parallele Ausstellungen warten, ein Rollback gibt die Nummer zurück, eine Wiederholung derselben Evidenz vergibt keine neue (idempotent). Eindeutige Schlüssel auf Nummer, Zertifikat und Zähler+Folgenummer in `ccap_certificate_number`. Belegte Nummern (z. B. nach Musterwechsel) und Nummern im alten Format `CC-XXXX-XXXX` werden übersprungen (höchstens 1 000 je Ausstellung, sonst Speicherfehler statt Doppelvergabe) | Claude | SET-CC-08 |
| E-823 | Was passiert mit vergebenen Nummern? | **Bleiben für immer:** Die Nummer steht im versiegelten Snapshot (`display_id`); Korrekturen übernehmen sie, Widerruf und Datenschutz-Löschung geben sie nicht frei, ein Musterwechsel ändert nur neue Zertifikate. Alte Zertifikate behalten `CC-XXXX-XXXX`; Prüfung über Token/UID unverändert | Claude (R0-19 Zertifikatsvertrag) | SET-CC-08 |
| E-824 | Wo werden Nummer und Zähler gespeichert? | **Zwei neue Tabellen** `ccap_counter` (Name → Wert) und `ccap_certificate_number` (Schema 1.3.0, Klasse „system“) statt eines neuen UNIQUE-Schlüssels auf `ccap_certificate`: Expand-only (keine neuen eindeutigen Schlüssel auf bestehenden Tabellen), Revisionszeilen eines Zertifikats teilen sich eine Nummer | Claude (Schema-Regel Expand-only) | Schema |
| E-825 | Vertrag der Vorlagen-Naht | Filter **`course_captain_certificate_template_v1( ?array, array $context )`**, nur bei der Erstausstellung vor der Transaktion; Antwort `template_uid` (UUID), `version` (≥ 1), `kind` (nicht `base`), `definition`; der Kern berechnet `definition_hash` selbst (ein abweichender Wert = Ablehnung) und friert `template_uid`, `version`, `kind`, Hash im Snapshot ein. `null`, Ausnahme oder ungültige Antwort → Basisvorlage; die Ausstellung scheitert nie am Filter. Korrektur, Prüfung, Widerruf und alte Zertifikate fragen nie (behalten `template_version`). Darstellung über den bestehenden Renderer-Slot je `kind`, Kern-Standardlayout bleibt Rückfall | Claude (CR-4, K-05/K-06) | Zertifikate, Pro |
| E-826 | Welche dynamischen Felder darf eine Vorlage drucken? | **Nur die Whitelist** `holder_name`, `course_title`, `issuer_name`, `issued_on`, `valid_until`, `certificate_number`, `evaluated_on`, `score`, `score_percent`, `course_language` (höchstens 20, Beschriftung ≤ 80 Zeichen); ein unbekannter Schlüssel lehnt die ganze Vorlage ab. Werte löst der Kern aus dem Snapshot auf, bei jeder Korrektur neu, damit ein gedruckter Wert nie von den bescheinigten Daten abweicht | Claude | Zertifikate |
| E-827 | Logo und Unterschrift | **Beim Ausstellen eingefroren:** Medien-ID, SHA-256 der Datei und Alt-Text im Snapshot (`issuer.logo`, `assets[] {role: signature}`); ein Renderer zeigt ein Bild nur, solange die Datei zum Hash passt. Die Datei selbst wird nicht kopiert (keine Medien-Duplikate) | Claude | Zertifikate |
| E-828 | Rechte und Inhalt der Ergebnis-API | **Wie der Kursbericht (M-11/B-3) je Aufruf und Kurs:** `ccap_view_reports`, nicht gesperrt; websiteweiter Lernendenbereich = alle, Trainer nur ihre Gruppen (Kurszuweisung = alle), sonst 403; unbekannter Kurs 404. Nur lesend aus den Kerntabellen (keine Kopie), Personenbezug nur `user_ref`, keine Antworten, Texte, Dateien, Rückmeldungen oder Bewertenden; Keyset-Seiten ≤ 100 | Claude (R0-08 „nicht doppelt speichern“) | K-05 Notenbuch |
| E-829 | Braucht manuelles Bewerten eine neue Naht? | **Nein.** `AssignmentService::queue()/detail()/grade()` (Richtlinie M-10a, Idempotenzschlüssel, Audit) und `ExamSessions::regrade()` (E-74) sind öffentlich und richtliniengeprüft; ein Pro-Notenbuch ruft sie auf. Eine zweite Bewertungsnaht würde Rechte und Audit doppeln | Claude (Prüfung GradingArea) | K-05 |
| E-830 | `grant.*` mit `course_uid` und `reason` | **Ereigniskatalog 1.1, `grant.*` Schema 1.1, additiv:** Payload `course_uid` (UUID oder null, auch im Envelope) und `reason` = Grundcode des zuletzt geschriebenen Grant-Ereignisses; nur Maschinencodes (`[a-z][a-z0-9_.-]{0,63}`), alles andere wird `other`, Freitext verlässt den Kern nie. Alte Abonnenten (`grant.*` = `1`) bekommen die Felder zusätzlich (Evolutionsregel: neue optionale Felder = MINOR) | R3-07-Folge aus captain-pro | Ereignisse |
| E-831 | Umfang der Abfrage `grant` | **Eigene Quelle oder zugestellte Grant-Ereignisse:** Connectoren mit Fähigkeit `grant_source` und gleichem `source_type` erhalten den Grant mit `source_reference`/`source_line`; Connectoren, denen `grant.*` zugestellt würde (Freigabe, Datenklassen), denselben Grant ohne Quellreferenz (nichts, was sie nicht ohnehin per Ereignis erhielten). Alle anderen: dieselbe 404 wie bei unbekannter UID (kein Orakel, IDOR) | Claude | Connector-Vertrag |
| E-832 | Admin-Menü-Action | **`course_captain_admin_menu_built_v1( $parent_slug )` auf `admin_menu` Priorität 100** (eigene Untermenüs ≤ 21), einmal je Aufbau und nur, wenn das Menü für die Person einen zugänglichen Eintrag hat (WordPress filtert erst nach `admin_menu`). Idee aus dem Entwurf in PR #16, sauber auf main umgesetzt | Claude (R0-19 §4.2) | Admin, Pro |
| E-833 | Vertragsversion | **Bleibt `0.1.0` (Vorabversion):** jede Naht hat ein Merkmal in `Api::supports()` (`certificates.number_scheme.v1`, `certificates.template.v1`, `results.v1`, `events.catalog.1_1`, `connectors.grant_query.v1`, `admin.menu_built.v1`); `features()` selbst unverändert. Ein Minor des Kernvertrags erst mit dem ersten stabilen Release | Claude | Vertrag |
| E-834 | TODO-Haken | **SET-CC-08 abgehakt** (Nummernschema vollständig). Gradebook (K-05) und Zertifikatsdesigner (K-06) **nicht** abgehakt: sie sind Pro; dort steht nur der Vermerk auf die Kern-Nähte | Claude | TODO |

## P7 · Kleine Kern-Korrekturen: J-15 Datenschutztext, Installationsdoku (Claude, 07.12.2026)

Anlass: Folgepunkt der Inhaberin vom 07.12.2026 (J-15: `PrivacyService::policy_html()` setzte für Prüfungsversuche und beendete Zugänge die Zertifikatsfrist `%2$d` ein und ließ externe Videos, Einladungen und Gruppen weg). Umsetzung `src/Privacy/PrivacyService.php`, Tests `tests/integration/PrivacyPolicyTextTest.php`, Doku `docs/user/datenschutz.md` §3. Die Inhaberin kann die Festlegungen jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-880 | Woher kommt jede Frist im Datenschutz-Textvorschlag? | **Jede genannte Frist aus ihrem eigenen Unterschlüssel** von `RetentionPolicy::effective()` (Einstellung, dann Filter `course_captain_retention_days`): Lernantworten/Abgaben `raw_answers_years_after_course_end`, Prüfungsversuche `exam_attempts_years`, Zertifikate `certificates_years`, beendete Zugänge `ended_grants_years`, Audit `audit_log_years`, Benachrichtigungen `notification_log_days`, Einladungsadressen `invite_email_days_after_expiry`, freigegebene Plätze `removed_seats_days`, beendete Gruppen `closed_groups_years`. Zahlen mit `_n()` („1 Jahr“/„2 Jahre“), Platzhalter `%s`. Ergänzt: Prüfungsversuche mit Zertifikat bleiben so lange wie das Zertifikat (RT-06). Text weiterhin ohne Links (GM-176). | Inhaberin 07.12.2026 (Folgepunkt J-15), Claude | J-15, GM-176, SET-CC-02 |
| E-881 | Welche Abschnitte kommen hinzu, und wann erscheinen sie? | **Externe Videos immer**, Inhalt nach `privacy.external_media_mode` (`always_load`: Laden beim Öffnen, IP ohne vorherige Einwilligung; `click_to_load`: erst nach Klick/Consent-Tool, Merken im Browser ohne Personenbezug; `link_only`: nur Link). **Einladungsadressen und Gruppen** (verantwortliche Person, Platzzuweisung, maskierte Adressen, nie Lernergebnisse – GR-7/E-81) **nur, wenn Gruppen relevant sind**: `enrollment.groups_enabled` auf Site-Ebene an **oder** mindestens eine Gruppe existiert (Kurs-Override, Kauf). Abgaben bleiben als bestehender Abschnitt unverändert. | Claude | J-15, MC-1…MC-5, GM-103, RT-15/17/18 |
| E-882 | Status von J-15 | **Technisch behoben, rechtlich offen.** Alle Abschnitte sind ein neutraler, sachlicher **Textvorschlag, ungeprüft – Rechtsprüfung ausstehend (NR1-01 J-15)**; so in `docs/user/datenschutz.md` vermerkt. Die AG-07-Mappe (`docs/r1/gate/AG-07-rechtspruefung.md`) wird in diesem Paket nicht geändert (parallel überarbeitet); J-15 dort beim Zusammenführen auf „Code korrigiert (E-880/E-881), Rechtsprüfung ausstehend“ setzen. | Koordination 07.12.2026, Claude | NR1-01 J-15, AG-07 |
| E-884 | Veraltete „geplant (R1-xx)“-Hinweise in `docs/user/installation.md` | **Auf den Code-Stand gebracht:** Einrichtungsassistent (8 Schritte, Hinweis statt Weiterleitung), `wp course-captain migrate` (mit den noch fehlenden Optionen), Haltemodus nach Umzug/Kopie/Restore mit `wp course-captain identity`, Datenlöschung bei Deinstallation (eigene Beiträge, Abgabe- und Exportdateien; übrige Ablage-Ordner bleiben), Einstellung mit Bestätigungswort, `wp course-captain backup-check`, 56 Tabellen. | Claude | R1-23, R1-28, R1-32, R1-36, R1-40 |

## P3 · Betrieb, Kennzahlen, Kundenreisen (Claude, 07.12.2026)

Anlass: TODO Z. 706/743 (REC-009, REC-017), Z. 723 (Messkonzept), Z. 818 (SEAM-109), Z. 875 (FLOW-203), Z. 815/816/877 (SEAM-106/107, FLOW-205); Inhaberentscheidung 11 (R0-14-Schwellen verbindlich). Beschreibung: `docs/r3/MESSKONZEPT.md`, `docs/r3/FLOW-205-journeys.md`. Die Inhaberin kann die Festlegungen jederzeit ändern.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-840 | Wie misst der Kern Betriebskennzahlen? | `CourseCaptain\Ops\Metrics`: **nur lesend**, auf dieser Website, nichts wird gesendet; höchstens `QUERY_BUDGET` = 8 eigene Abfragen, unabhängig von der Datenmenge (Stichproben: 500 Grants, 1 000 Zustellungen, 2 000 Quellen, Fenster 7 Tage; kein Full Scan auf Grant-, Ereignis-, Audit- und Zustelltabellen, Test `PerformanceTest::test_SEAM_109_metrics_query_budget_and_scan_rule`). Ausgabe: WP-CLI `wp course-captain metrics [--format=json]` (Exit 2 bei Warnung) und Site-Health-Test `course_captain_metrics`; Recht wie Systemstatus (`ccap_view_system_status`) | Claude | SEAM-109, NFR-002/003 |
| E-841 | Schwelle „Zeit bis Zugang“ (M-01) | 95 % der Grants der letzten 7 Tage innerhalb **60 min** von Anlage bis `active` (Ableitung aus NFR-009 „Rückstau ≤ 60 min“ / R0-14 L4); darüber `warn` mit den IDs der langsamsten Grants | Claude | SEAM-109, R0-14 |
| E-842 | Was ist ein „verwaister Pending-Grant“ (M-02)? | `pending_confirmation` (der Zustand, den die Wartung nach 24 h auf `failed` setzt, `GrantService::fail_stale_pending()`; `pending_claim` fällt nicht unter diesen Timeout), älter als Pending-Timeout (24 h, E-201) **plus** Warnzeit der Wartung (`Monitor::cron_stale()`, 3 h): solche Grants hätte die Wartung längst auf `failed` setzen müssen; jeder Fund ist `warn` | Claude | SEAM-109, E-201, RB-01 |
| E-843 | Fehlerquote für Retry (M-03) und End-to-End-Erfolg (M-06) | Verbindlich **0,1 %** aus R0-14 §2.2 L1: endgültig gescheiterte Zustellungen bzw. gescheiterte Grants (`failed`) über 0,1 % → `warn` | Claude | SEAM-109, R0-14 |
| E-844 | Was ist ein „doppelter Seiteneffekt“ (M-04)? | Zwei oder mehr **lebende** Grants (pending, suspended oder active mit gültigem Ende) derselben Person für dasselbe Ziel aus derselben Quellzeile (`source_type`, `source_id`, `source_line`); manuelle Grants mit eigenem Formularschlüssel zählen nicht. Jeder Fund ist `warn` (R0-14 NFR-010) | Claude | SEAM-109 |
| E-845 | Wie wird „Supportlast“ gemessen? | Ersatzgröße M-05: Zahl der manuellen Reparaturaktionen im Audit-Log (7 Tage; Liste `Metrics::SUPPORT_ACTIONS`), **ohne Schwelle** (Baseline, `info`). Tickets kennt der Kern nicht | Claude | SEAM-109, R0-26 §7 |
| E-846 | Wie werden REC-009, REC-017 und FLOW-203 nachgewiesen? | REC-009: Test `RollbackRestoreTest::test_REC_009_rollback_with_contract_step_needs_restore` – älterer Code über neuerem Schema ohne Restore bleibt im Wartungsmodus (kein DDL, keine Datenänderung), nach Restore aus der Sicherung Fingerprint und Backup-Check gleich der Ausgangslage. REC-017: `test_REC_017_partial_restore_of_a_course_via_package` – Teil-Restore eines **paketbasierten** Kurses über den eigenen Export (Fremdinhalt nur mit Opt-in, E-66) stellt Fragenrevisionen wieder her, ohne Lerndaten und Prüfungs-Snapshots zu ändern. **Lücke:** ein lokal erstellter Kurs lässt sich so nicht teilweise wiederherstellen (Reimport legt Kopien an, R0-16 §2.4 „UUID gleich“ nicht erfüllt); keine Sammelaktion „Quelle übernehmen“ für Konflikte. FLOW-203: Matrix OPS-01…10 × 8 Spalten in MESSKONZEPT §4, jede Zelle ein bestehender Test oder „n/a (Grund)“; `OpsMatrixTest` prüft Vollständigkeit, Existenz jedes genannten Tests und die Schwellen gegen die Code-Konstanten | Claude | Z. 706/743/875 |
| E-847 | Abweichungen von R0-14 (verbindlich, Entscheidung 11) | Zwei Wartezeiten auf Sperren sind **10 s** statt höchstens 5 s (interaktiv): `ExamSessions::START_LOCK_WAIT` und `SelfEnrollment::LOCK_WAIT` (R1-42 A-5). Nicht geändert (Prüfungs- und Einschreibecode außerhalb dieses Pakets); in MESSKONZEPT §3.1 als A-01/A-02 geführt, `OpsMatrixTest` wird rot, sobald sich eine ändert. **Frage an die Inhaberin**; Empfehlung: auf 5 s senken oder als begründete Ausnahme in R0-14 aufnehmen | Claude | R0-14, R1-42 |
| E-848 | Umfang der Kundenreisen im Kern | Lernende (SEAM-106) und Trainer/Kursverwaltung (SEAM-107) als E2E-Skripte `journey-learner.*`/`journey-trainer.*` mit axe-core auf jeder Seite; Betrieb in beiden Nachläufen (`status`, `metrics`). Käufer-Reise (Kauf, Zahlung) gehört in die Connector-Pakete; der Kern deckt nur Einlösung, Pending und Widerruf durch die Quelle ab. Die in den Läufen gefundenen axe-Befunde (Learners: Links in Zeilenköpfen, Zielgröße; Prüfungsraum: fester Offline-Hinweis verdeckt Bedienelemente) sind behoben | Claude | Z. 815/816/877 |
| E-849 | Abhaken und offene Fragen | Z. 706/743 bleiben offen (Rest ist die Messung mit realistischen Datenmengen auf R-M, W-13 – nicht NR1-06); nur der „Stand“ wird ergänzt. Offene Frage: ein zweites „Give access“ mit neuem Formular legt für dieselbe Person einen weiteren manuellen Grant an (keine zweite Mail, kein Hinweis) – Empfehlung: bei bestehendem dauerhaftem Zugang `ccap_access_exists` melden wie bei Quellen-Grants | Claude | Z. 706/743/816 |

## SUITE-360 · Lese-API „Kurse einer Person“ für Customer 360 (Claude, 09.12.2026)

Anlass: Support Captain Pro (`captain-pro`, `docs/SUPPORT-PRO.md`, Abschnitt „Braucht von anderen Plugins“) zeigt im Ticket die Kurse der Kundin. Bisher gab es nur `GET /me/courses` für die angemeldete Person und `Results::page()` je Kurs.

| ID | Frage | Entscheidung | Herkunft | betrifft |
|---|---|---|---|---|
| E-885 | Form der Lese-API | **`Api::learners()` → `Learners::courses( Actor $viewer, int $user_id, int $limit = 20 )`**, Merkmal `learners.v1`; Antwort `{schema_version "1.0", user_ref, total, truncated, items[]}` mit Kurs-ID, UID, Titel, Fortschrittsstatus, Fortschritt in Prozent, Zugangszustand (GM-091), Zugang bis, Einschreibung (erster Grant), abgeschlossen am, letzte Aktivität. Wie `Api::results()` (E-828) statt einer globalen Funktion: gleiche Art, gleiche Fehler (`CourseException`). `$limit` wird auf 1…100 begrenzt, neueste Einschreibung zuerst; feste Zahl von Abfragen über die Indizes `user_access` und `user_course`; nichts wird geschrieben (auch keine UID vergeben) | Support Captain Pro (Customer 360) | Vertrag, Pro |
| E-886 | Wer darf lesen? | **Prüfung in der API je Aufruf, wie E-828**, nicht beim Aufrufer allein: die Person selbst; Personal mit websiteweitem Lernendenbereich alle; Trainer mit `ccap_view_reports` nur zugewiesene Kurse und nur Lernende ihrer Gruppen (Kurszuweisung = alle); gesperrtes Personal und alle anderen 403. Aufrufer prüfen zusätzlich ihre eigene Capability (Support Captain Pro: `ccap_view_learner_details`). So bleibt R0-07 (IDOR) auch für Erweiterungen erfüllt | Claude (R0-07, E-828) | Rechte |
| E-887 | Welche Daten verlassen den Kern? | **Nur Kursdaten und `user_ref`.** Keine Namen, E-Mail-Adressen, Grant-Quellen, Bestellbezüge, Gründe, Antworten oder Ergebnisse; Kurse im Papierkorb fehlen | Claude (R0-17 Datensparsamkeit) | Datenschutz |
| E-888 | Vertragsversion | **Bleibt `0.1.0` (Vorabversion, E-833):** neues Merkmal in `Api::supports()`, keine neuen REST-Routen oder Hooks; Snapshots unverändert. Aufrufer prüfen `course_captain_supports( 'learners.v1' )`; ältere Kerne ohne Merkmal → Quelle aus | Claude | Vertrag |

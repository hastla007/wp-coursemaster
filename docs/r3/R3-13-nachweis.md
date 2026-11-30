# R3-13 · Kauf-/Einlöse-UX über Plugin-Grenzen testen – Nachweis (Free-Kern)

**Stand:** 30.11.2026 · **Branch:** `local/r313` (auf dem Kopf von PR #10 mit R3-04-Kern: R-52 `POST /me/codes/redeem`, Fähigkeit `code_redeemer`)
**DoD (TODO R3-13):** Guest/Claim/Seat/Refund/Voucher-Abläufe ohne Medienbruch, doppelte Mails oder widersprüchliche Zustände E2E abgenommen.
**Voraussetzung:** R3-03, R3-05 (Kern-Teile erledigt).
**Inhaberentscheidungen:** Pro-Connectoren (WooCommerce, Voucher) liegen in captain-pro unter `course.commerce`, nicht in diesem Repository; **E-30**: keine Verknüpfung über die Mailadresse – der Shop verlangt ein Konto, Gastbestellungen erhalten keinen Grant, bis ein Konto zugeordnet ist.

| Teil | Ort | Inhalt |
|---|---|---|
| **Free-Kern** (dieser Nachweis) | `wp-coursemaster` | Lernenden-UX im Lernbereich: Bildschirm „Code einlösen“ (E-600), Zugangshinweise aus Quellen (E-601), Gruppenplätze aus einer Quelle für Gruppenverantwortliche (E-602), Mail-Dedupe je Zugangsänderung (E-603); Integrations-Flusstests mit `FakeCodeRedeemer`/`LifecycleSource`; Playwright-Durchgang mit Tastatur und axe-core |
| **Pro-Teil in captain-pro** (`course.commerce`) | `captain-pro` | E2E mit echtem WooCommerce (Gast → Konto → Grant nach E-30, Teilerstattung, Rückbuchung, Gruppenprodukt) und echtem Voucher Captain (Saga, Kompensation) gegen diesen Kern |

**Quellen:** R0-19 R-52/§3.4; R0-09 §2 (Grant-Zustände), §4 (Gruppen); R0-40 §2.2/§2.4; R1-21 (Benachrichtigungen, V-1); R0-15 (Barrierefreiheit); Beschlüsse E-29, E-30, E-46, E-136, E-279, E-462, E-500, E-503; neu **E-600…E-604** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-13“). Clean Room (E-01): neu entworfen.

## 1. Ergebnis in einem Satz

Lernende lösen Codes im Lernbereich ohne Medienbruch ein (mit und ohne JavaScript, über denselben Dienst wie R-52, doppelte Absendung wirkt einmal), sehen Zugangsänderungen aus Shop, Gutschein oder Gruppenkauf als genau einen zum Kursstatus passenden Hinweis je Kurs, Gruppenverantwortliche sehen Plätze aus einem Kauf nur lesend mit der letzten Änderung, und jede Zugangsänderung aus einem Connector erzeugt höchstens eine Mail – auch wenn mehrere Änderungen vor dem nächsten Outbox-Lauf liegen (behobener Fehler, E-603).

## 2. Bildschirme und Abläufe

| Bildschirm / Ablauf | Verhalten |
|---|---|
| **Code einlösen** `/<lernbereich>/code-einloesen[?ccap_course=<kurs-uid>]` | nur bei registriertem **und** freigegebenem Redeemer (sonst 404 mit neutralem Text); Kopfzeilen-Link *Redeem code*; Formular mit Label, Hinweis (`aria-describedby`), Nonce, Idempotenzschlüssel je Seitenaufruf; Live-Bereich `#ccap-redeem-result` (`aria-live=polite`, Fehler `role=alert`); Ergebnisse: eingelöst (mit Kurslink), bereits eingelöst, wird bestätigt, läuft noch, Fehlertext aus R0-19 §3.4; darunter „Courses unlocked with a code“ mit dem Status von „Mein Lernen“ |
| ohne JavaScript | Formular-Post → PRG auf `…?ccap_status=done#ccap-redeem-result` (Fokus auf dem Ergebnis), Einmal-Nachricht ohne den Code |
| mit JavaScript | gleiches Formular ruft R-52 (`X-WP-Nonce`, `Idempotency-Key` des Formulars, `_locale=user`), Ergebnis ohne Seitenwechsel, Knopf `aria-disabled` während der Anfrage (weitere Absendungen werden verworfen), Schlüssel wird nur nach `redeemed` erneuert, Rückfall auf den Formular-Post bei Netzwerk-/Nonce-/Routenfehler |
| Kursraum ohne vollen Zugang | Link „Do you have an access code for this course? Redeem it here.“ auf den Bildschirm für diesen Kurs |
| **Zugangshinweise** („Updates on your access“) auf „Mein Lernen“ und im Kursraum | je Kurs höchstens einer: wird bestätigt · bestätigt · wieder aktiv · wiederhergestellt · pausiert wegen Zahlungsprüfung · pausiert (Gruppe) · pausiert · beendet wegen Rückbuchung/Erstattung/Storno · beendet (Gruppe) · beendet · nicht bestätigt (`failed`); passt immer zum Kursstatus (E-601) |
| **Meine Gruppen** – Plätze aus einem Kauf | Markierung in der Liste; Gruppenseite: Herkunft, Anzahl nicht änderbar, letzte Änderung „von X auf Y“ mit Datum, Reihenfolge der Freigabe bei Verkleinerung, Pause/Ende des Kaufs |
| Gast (E-30) | im Kern nichts zu tun: ohne Konto kein Grant, keine Verknüpfung per Mail; die Einlösung verlangt eine Anmeldung (Weiterleitung zur Anmeldung und zurück) |

## 3. Kern-Dateien

| Datei | Inhalt |
|---|---|
| `src/Learner/CodeRedeemView.php` | neu: Bildschirm, Formular-Post, gemeinsame Texte, Liste der freigeschalteten Kurse |
| `assets/js/code-redeem.js` | neu: progressive Verbesserung (R-52, Live-Bereich, Doppelklick-Schutz, Rückfall) |
| `src/Learner/GrantNotices.php` | neu: abgeleitete Zugangshinweise (Art, Ton, Konsistenzregel, Fenster, Texte) |
| `src/Learner/LearningArea.php` | Route, Kopfzeilen-Link, Hinweise auf „Mein Lernen“/im Kursraum, Code-Link im Kursraum, CSS `.ccap-warning`/Hinweise/Formular |
| `src/Learner/GroupsView.php` | Herkunft und letzte Platzänderung quellgebundener Gruppen (nur lesend) |
| `src/Notification/NotificationService.php` | `access_cause()` über die Correlation-ID (E-603) |
| `tests/support/FakeCodeRedeemer.php` | Code-Art `sync` (ausstehender Grant über `source.sync`), `advance()`/`sync()` wie ein Shop (bezahlt, Prüfung, Erstattung, Storno) |
| `tests/integration/RedeemUxFlowTest.php` | neu: RUX-001…RUX-009 |
| `tools/qa/e2e/redeem-a11y.sh`, `redeem-a11y.js`, `mu-e2e-code-redeemer.php`, `live-setup.php` (`redeemer`) | Playwright-Durchgang mit neutralem E2E-Redeemer (nur Testseite) |
| `languages/*` | `.pot` neu (+36 Texte), `de_DE` (du) und `de_DE_formal` (Sie) übersetzt, `.mo` neu |
| `docs/user/lernende.md` | Abschnitte „Code einlösen“, „Neuigkeiten zu Ihrem Zugang“, „Plätze aus einem Kauf“ |

Keine REST-Änderung (Routen-Snapshot `docs/api/routes.v1.json` unverändert, `ApiContractTest` grün), kein Schemawechsel, keine neue Option/Nutzer-Meta, kein neuer Hook, kein `FOR UPDATE`. Keine Änderungen in `src/Connector`, `src/Event`, `src/Ops`, `src/Access`.

## 4. Tests

### 4.1 Integrations-Flusstests (`@group R3-13`, `@group E-600`)

`tests/integration/RedeemUxFlowTest.php` – echter Lernbereich, Registry, Befehlsprozessor, Reconciler, Outbox und Mail-Queue; Mails in eine Senke (`pre_wp_mail`).

| Test | Anker | Inhalt |
|---|---|---|
| RUX-001 `screen_only_with_an_enabled_redeemer` | E-600 | ohne bzw. mit nicht freigegebenem Redeemer: 404 mit neutralem Text, kein Kopfzeilen-Link, kein Kursraum-Hinweis; freigegeben: Link, Hinweis, Dokument ohne A11y-Befunde (`A11yDom`), Formular (Label, Hinweis, Nonce, UUID-Schlüssel, Kurs), Live-Bereich, alle Skripttexte, Skript nur auf diesem Bildschirm; mit aktivem Zugang kein Kursraum-Hinweis |
| RUX-002 `no_js_redeem_and_one_mail` | E-600, E-279 | PRG mit Einmal-Nachricht und Kurslink; Code nie in Seite, Optionen oder Transienten; Liste und „Mein Lernen“ zeigen „Access active“; direkter Grant ohne Hinweis; genau **1** Mail; ungültiger Code und ungültige Nonce: Fehlertext, kein Redeemer-Aufruf bei Nonce-Fehler, keine Mail |
| RUX-003 `double_submit` | E-600, E-500 | gleicher Formularschlüssel zweimal → ein Redeemer-Aufruf, „bereits eingelöst“; REST mit gleichem Schlüssel teilt die Antwort; neuer Schlüssel → `duplicate` vom Redeemer; laufende Anfrage → eigener Text; 1 Grant, **1** Mail |
| RUX-004 `redeem_pending_then_active` | E-601, E-603 | ausstehend: Warnung, „Access pending“ in Liste und „Mein Lernen“, **ein** Hinweis, keine Mail; erneutes Einlösen ohne zweiten Grant; Bestätigung: Hinweis „bestätigt“, „Access active“, **1** Mail; gleicher Befehl erneut, gleiche Revision (`stale`), erneute Zustellung → keine zweite Mail |
| RUX-005 `dispute_suspend_and_resume` | E-601, E-603, E-136 | Aktivierung, Zahlungsprüfung, Wiederaufnahme vor dem Outbox-Lauf → genau **1** Mail (ohne E-603: **0**, Fehler nachgewiesen); Hinweise „pausiert wegen Zahlungsprüfung“ (Mein Lernen und Kursraum, je einer) und „wieder aktiv“; weitere Pause/Wiederaufnahme ohne Mail |
| RUX-006 `refund_revoke_and_reactivation` | E-601, E-29 | Erstattung: Hinweis „beendet, weil erstattet“, „No access“, Code-Link im Kursraum, keine Mail; Zugang über einen anderen Grant blendet den Hinweis aus, dessen Widerruf zeigt ihn wieder; Erstattungsstorno (neue Revision, `refund_reversed`) → „wiederhergestellt“ und genau eine Mail; Grundcode-Zuordnung (Rückbuchung, Erstattung, Storno/Void, Prüfung, `failed`, keine Hinweise für direkten Grant/Ablauf) |
| RUX-007 `seat_group_from_a_source` | E-602, R0-40 §2.2 | quellgebundene Gruppe: Markierung in der Liste, Erklärung auf der Gruppenseite (A11y ohne Befunde), keine Platzzahl-Eingabe; Mitglied tritt bei → nur N-03; Quelle verkleinert 5 → 3: „von 5 auf 3“ mit Reihenfolge-Hinweis, „2 of 3 places free“; Pause/Wiederaufnahme/Ende: Texte für die Verantwortliche, Hinweise für das Mitglied (pausiert/wieder aktiv/beendet über die Gruppe); insgesamt **1** Mail; Gruppe der Verwaltung ohne Herkunftstext |
| RUX-008 `windows_failed_and_isolation` | E-601, E-503 | wartender Hinweis bleibt nach 90 Tagen; `failed` → „nicht bestätigt“, nach 31 Tagen verschwunden; andere Lernende sehen nichts; manuelle Änderungen erzeugen keinen Hinweis |
| RUX-009 `mail_dedupe` | E-603, NTF-008 | zwei Kurse einer Einlösung → zwei Mails mit derselben Correlation-ID des bestätigenden Befehls; derselbe Umschlag erneut in `record_event()` → 0 neue Zeilen; Befehl und Zustellungen wiederholt → weiterhin 2 |

### 4.2 Playwright-Durchgang (Tastatur, axe-core)

`tools/qa/e2e/redeem-a11y.sh` (frische WordPress-Seite aus `vendor`, Plugin dieses Arbeitsbaums, `cc-fixture-neutral-v1`, Must-Use-Plugins `mu-mail-capture.php` und `mu-e2e-code-redeemer.php`, `php -S` im php8.5-Container, Chromium; Tabellenpräfix `ccaprdm_` in `ccap_e2e_r313_test`, danach entfernt):

1. Tastatur: „Mein Lernen“ → Sprunglink → Kopfzeilen-Link *Redeem code* → Enter.
2. Bildschirm: DOM- und Feldprüfungen, Fokus-Durchlauf (sichtbarer Fokus, DOM-Reihenfolge), kein horizontales Scrollen bei 320/390 px, **axe-core 4.10.2** (wcag2a/aa, wcag21a/aa, wcag22aa).
3. Mit JavaScript: ungültiger Code → `role=alert` im Live-Bereich, Fokus zurück im Feld, keine Navigation; ausstehender Code → Warnung; gültiger Code → Erfolg mit Kurslink, Feld geleert, drei Anfragen mit demselben Schlüssel bis zum Erfolg; axe nach dem Erfolg; Kurslink per Tastatur → Kursraum „Access active“.
4. Doppelte Absendung (Enter, Klick, Enter in Folge) → genau **eine** Anfrage an R-52.
5. Ohne JavaScript: PRG, Ergebnis fokussiert (`#ccap-redeem-result`), gleiche Prüfungen auf der Ergebnisseite (axe und Fokus-Durchlauf auf einer statischen Kopie, weil axe Skriptausführung braucht), bereits eingelöster Code mit Leerzeichen/Kleinschreibung → „bereits eingelöst“ mit Kurslink, Liste „Access active“.
6. Kursraum ohne Zugang → Link auf den Bildschirm für genau diesen Kurs, der den Kurs nennt.
7. Danach Outbox und Mail-Queue: genau **2** Mails an die Lernende (C-A und C-B), keine für ausstehende, ungültige, wiederholte oder doppelt abgesendete Codes; keine PHP-Meldungen im Serverprotokoll.

## 5. Ergebnisse

Lauf 30.11.2026 im Worktree `local/r313`, Datenbank `ccap_test_r313`:

Integration **834 Tests / 21 204 Assertions**, grün (62 übersprungen wie zuvor: Multisite-/Gruppenausschlüsse; neu `RedeemUxFlowTest` 9 Tests / 181 Assertions; `CodeRedeemTest`, `NotificationTest`, `LearnerUiTest`, `A11yI18nTest`, `PerformanceTest` und `ApiContractTest`-Snapshots unverändert grün) · Unit **195 / 3 599** (2 übersprungen, vorbestehend `DistributionTest`) · phpcs 0 · PHPStan 0 (`--memory-limit=1G`) · Free-Guard 0 Befunde · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie, je 3 437 Übersetzungen) · `.pot` neu (+36 Texte).

Gegenprobe E-603: mit der alten Ursachenermittlung (neuestes Grant-Ereignis) schlägt RUX-005 fehl („actual size 0 matches expected size 1“ – die Aktivierungsmail fiel aus); mit der Correlation-ID grün.

Playwright `tools/qa/e2e/redeem-a11y.sh ccap_e2e_r313_test` mit `AXE_PATH=…/axe-core 4.10.2/axe.min.js`, Chromium (Playwright 1.63), Desktop 1280 × 900 plus Umbruchprüfung 320/390 px: **6/6 Prüfungen ok, 0 axe-Verstöße** (Bildschirm mit JavaScript, nach Erfolg, ohne JavaScript mit Fehler und mit „bereits eingelöst“), Fokus-Durchlauf ohne Befund (Stopps im Hauptbereich: Code-Feld, Knopf, Kurslinks), **2 Mails** an die Lernende, keine PHP-Meldungen; drei Läufe in Folge grün. Seite, Container und Tabellen (`ccaprdm_*`) danach entfernt.

## 6. DoD-Abdeckung

| DoD | Free-Kern hier | Pro-Teil in captain-pro |
|---|---|---|
| Guest | E-30 eingehalten: Einlösen nur angemeldet (Anmeldung und zurück), kein Grant ohne Konto, keine Verknüpfung per Mail | Gastbestellung → Konto → Grant im echten Shop |
| Claim | Einlöse-Bildschirm mit/ohne JavaScript, R-52-Dienst, Ergebniszustände (RUX-001…004, Playwright) | Partner-Claim (Voucher-Saga) |
| Seat | quellgebundene Gruppen nur lesend mit Änderungsanzeige, Hinweise für Mitglieder, nur N-03 (RUX-007) | Gruppenprodukt im Shop |
| Refund | Erstattung/Rückbuchung/Storno als Hinweis ohne Mail, Erstattungsstorno als neue Revision mit einer Mail (RUX-006) | echte Woo-Erstattung, Teilerstattung |
| Voucher | `pending` → `active`/`failed` sichtbar und konsistent (RUX-004, RUX-008) | echter Voucher Captain |
| keine doppelten Mails | E-603 (Fehler behoben), RUX-002…RUX-009, Playwright Schritt 7 | – |
| keine widersprüchlichen Zustände | Konsistenzregel E-601, Liste mit dem Status von „Mein Lernen“ | – |
| ohne Medienbruch | Einlösen, Ergebnis, Kurslink und Status im Lernbereich; ohne JavaScript gleichwertig | Shop-Kasse → Lernbereich |

## 7. Querschnitt

- **Barrierefreiheit:** Label + Hinweis, Live-Bereich, `role=alert` nur für Fehler, Fokus bleibt auf dem Knopf (`aria-disabled`), Ergebnis nach PRG fokussiert, Ziele ≥ 44 px, logische CSS-Eigenschaften, axe-core ohne Befunde.
- **Datenschutz:** der Code wird nicht gespeichert und nicht angezeigt (auch nicht in der Einmal-Nachricht); Hinweise werden abgeleitet, keine neuen personenbezogenen Daten; keine Beträge oder Bestellnummern.
- **Sicherheit:** Nonce je Formular, REST-Nonce, Idempotenzschlüssel, Rate-Limit und Fehlerabbildung von R-52 unverändert; Kurs-UID nur als veröffentlichter Kurs.
- **i18n:** 36 neue Texte, du/Sie (`check-address` 0 Befunde).

## 8. Bewusst nicht umgesetzt / offen

| Thema | Grund / Folgeaufgabe |
|---|---|
| E2E mit echtem WooCommerce und Voucher Captain | Pro-Teil in captain-pro (`course.commerce`) |
| Hinweise wegklicken | bewusst nicht (E-601): keine Nutzer-Meta; Zeitfenster stattdessen |
| Liste der eingelösten Codes | der Kern speichert keine Codes (E-500); die Liste zeigt die freigeschalteten Kurse |
| Firefox/WebKit-Lauf des Durchgangs | Skript unterstützt `CCAP_E2E_BROWSER`; hier nur Chromium installiert |

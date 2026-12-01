# SET-CC – Slice „entscheidungen-a“ (Nachweis)

Stand 01.12.2026, Branch `r10-b` (WIP `r8-b` auf `main` c3012be zusammengeführt). Umsetzung der Inhaberentscheidungen E-369, E-371 und E-372 vom 25.11.2026. Haken setzt der Koordinator.

## E-369 · Nutzerwerte je Website (MS-R-05, MS-008)

- **Gebaut:**
  - `Admin\Notices` speichert den Hinweiszustand als User-Option `course_captain_notice_state` (`get_user_option`/`update_user_option`, Site-Präfix), nicht mehr als Netzwerk-Meta `ccap_notice_state`.
  - `CertificateService` (`set_name_public()`, `name_public()`, `erase()`) nutzt die User-Option `course_captain_certificate_name_public` (`NAME_META`) statt `ccap_certificate_name_public`.
  - Namensschema nach R0-27 SR-1 (`user.<name>` → User-Option `course_captain_<name>`). Mit dem alten Schlüsselnamen hätte `get_user_option()` auf die netzweite Meta ohne Präfix zurückgegriffen; der neue Name schließt das aus.
  - `UninstallManifest::USER_OPTIONS` enthält beide neuen Optionen (Löschung je Site). `USER_META` listet nur noch die **Altschlüssel**: Sie werden nie mehr über die User-Meta-API gelesen oder geschrieben und erst gelöscht, wenn alle Sites zugestimmt haben (MS-R-13, unverändert).
  - **Migration (R0-37 §4.4, P5):** Backfill `core:0006_user_option_site_scope` (`Storage\UserOptionSiteScopeBackfill`, in `Migrator::core_backfills()`). Die Backfill-Engine kann jetzt über die optionale Schnittstelle `Storage\ForeignTableBackfill` auch eine WordPress-Kerntabelle mit eigener Schlüsselspalte bearbeiten (hier `usermeta.umeta_id`). Cursor, eine TX je Batch, Verify und Wiederaufnahme bleiben die der Engine.
    - Single Site: Die Altzeile wird **verschoben** (Kopie in die Site-Option, dann gelöscht).
    - Multisite: Kopie in die Option der laufenden Site, nur für Konten mit Rolle auf dieser Site. Die Altzeile bleibt für die übrigen Sites, deren eigener Lauf kopiert.
    - Natürliche Idempotenz: `pending_where()` nennt nur Altzeilen ohne Site-Wert (Multisite) bzw. alle Altzeilen (Single Site). Ein vom neuen Code schon geschriebener Wert gewinnt (Dual-Write). Bei doppelten Altzeilen wird die neueste kopiert. Die Prüfsumme hängt nicht vom Site-Präfix ab.
- **Tests:**
  - `tests/unit/UserMetaSiteScopeTest.php` (MS-008): Die Ausnahmeliste enthält nur noch `locale`. Neu ist `test_E_369_former_network_meta_is_site_scoped`. Der Scanner-Selbsttest läuft jetzt auf einem Beispieltext, weil das Plugin keine User-Meta-Aufrufe mehr hat.
  - `tests/integration/UserOptionSiteScopeTest.php`:
    - Single Site (`ms-excluded`): Die Aktivierung verschiebt die Werte, Dual-Write gewinnt, ein später Altwert wird verschoben, ohne den Site-Wert zu überschreiben.
    - Multisite (`ms-required`): Ein auf Site 1 verborgener Hinweis und ein dort öffentlicher Name sind auf Site 2 nicht sichtbar und umgekehrt.
    - Multisite (`ms-required`): Die Migration von Site 2 kopiert nur für das Mitglied. Die Altzeile bleibt, die Aktivierung auf Site 1 kopiert für beide Konten.
  - Angepasst: `SchemaTest` (neuer Schritt), `CertificateTest`, `AuthoringTest` (lesen die Option).
- **Offen:** keine.

## E-371 · Zugangsende inklusiv (GRANT-014)

Regel: Zugang gilt bis einschließlich `valid_until` (`now <= valid_until`), abgelaufen erst ab `now > valid_until`.

| Stelle | vorher | jetzt |
|---|---|---|
| `Policy\Relations::effective_access()` (Gate, alle Zugriffsentscheidungen) | `valid_until <= now` → `expired` | `valid_until < now` |
| `Policy\Relations::free_rule()` (Freigabe-Regel, SQL) | `valid_until > now` | `valid_until >= now` |
| `Access\ContentGate` (Teilzugang `free_limited`, SQL) | `> now` | `>= now` |
| `Learner\LearnerQueries::access_from_rows()` (Mein Lernen, REST `my-courses`/Kurs-`access`) | `<= now` → `expired` | `< now` |
| `Certificate\CertificateService::grant_at_submission()` | `<= submitted_at` | `< submitted_at` |
| `Access\GrantService::chain_end()` (Verlängerungskette, SQL) | `> now` | `>= now` |
| `Access\SelfEnrollment` (bestehender Grant, SQL) | `> now` | `>= now` |
| `Policy\PolicyService::claim_seat()` und `Access\GroupService` (Gruppengültigkeit, Wiedereinsetzung) | `<= now` / `> now` | `< now` / `>= now` |
| `Ops\RestoreCheck` (Stichprobe aktiver Grants, SQL) | `> now` | `>= now` |
| Ablauf-Cron `GrantService::expire_due()` | `valid_until < now` | unverändert (war schon inklusiv) |
| `Privacy\CourseEnd`, `EffectiveSettings` (Nachteilsausgleich) | `>= now` | unverändert |

Bewusst **nicht** geändert:
- `GrantService::extend()` beendet bei einem Enddatum `<= now` sofort (manuelles Ende G-10).
- Lernsperre `LearnerLock` (`valid_until > now`) ist kein Zugangsende.
- Lizenz-/Zertifikatsdaten sind datumsbasiert und waren schon inklusiv.

- **Tests:** `tests/integration/AccessEndInclusiveTest.php` mit fester Uhr (`new Database( $wpdb, clock )`), Ende `2031-03-31 23:59:59`:
  - Gate: `ok` bei `valid_until − 1 s` und `= valid_until`, `expired` bei `+ 1 s`.
  - Lernansicht `access_state()`: `active` mit `valid_until` bei `= valid_until`, `expired` bei `+ 1 s`.
  - Ablauf-Cron: ändert bei `= valid_until` nichts, beendet bei `+ 1 s`.
  - Freigabe-Fenster: offen bei `= valid_until`, zu bei `+ 1 s`.
- **Offen:** Die Gruppengültigkeit in `PolicyService::claim_seat()` liest `Database::current()` und hat deshalb keinen Grenzsekundentest mit fester Uhr (Code geändert, s. Tabelle).

## E-372 · Begründung bei Korrekturaktionen (SUP-007)

- **Gebaut:** ein Validator `Support\Reason::require( ?string $reason, string $field = 'reason' ): string`.
  - Er schneidet Leerzeichen ab und prüft mindestens 10 Zeichen (`mb_strlen`).
  - Sonst kommt `422 ccap_reason_required` mit Feldfehler `errors[<feld>] = reason_too_short` und `params.min = 10`; die Aktion hat keine Wirkung.
  - Er gibt den bereinigten Text zurück, der in die Audit-Spalte `reason` geht.
- **Texte:**
  - `Reason::message()` ist die einzige Fehlermeldung: „Please enter a reason of at least %d characters …“. Übersetzt in du und Sie.
  - Sie gilt in `LearnersScreen`, `GroupsScreen`, `CertificatesScreen`, `GradingArea`, `ImportScreen`, `OpsScreen` und im REST-Fehlerkatalog (`RestContract`, neuer Titel „Reason required“).
- **Abgedeckte Korrekturaktionen** (Prüfung im Dienst, also für Oberfläche, REST und CLI gleich, außer wo „Formular“ steht):

| Aktion | Einstieg | Audit-Aktion (Begründung in `reason`) |
|---|---|---|
| K-01 Grant manuell gewähren | `GrantService::grant_manual()` | `grant.manual_created` |
| K-02 Grant verlängern / Enddatum ändern | `GrantService::extend()` | `grant.extended` |
| K-02 manuelles Ende (Enddatum in der Vergangenheit, G-10) | `GrantService::extend()` | `grant.extended` mit `context.ended = true` (neu; vorher ohne Audit) |
| K-03 Grant entziehen | `LearnersScreen::process()` op `revoke` (Formular) | `grant.revoked_manually` |
| K-04 Grant aussetzen / freigeben | `LearnersScreen::change_grant()` (Formular) | `grant.suspended_manually` / `grant.resumed_manually` |
| K-07/K-10-nah: Nachbewertung einer Prüfungsfrage (E-74) | `ExamSessions::regrade()` | `attempt_graded` (wie bisher) |
| Neubewertung einer Aufgabenabgabe | `AssignmentService::do_grade()` (nur wenn schon bewertet) | `assignment_regraded` |
| K-11 Fortschritt zurücksetzen (Personal; Selbstreset ohne Begründung) | `ProgressReset::reset_course()`, `LearnersScreen::reset()` | `progress_reset` |
| K-12 Lernsperre setzen (Reason-Code **und** Freitext, auch bei Codes ≠ `other`) | `LearnerLock::lock()` | `learner_locked` |
| K-12 Lernsperre aufheben | `LearnerLock::lift()` | `learner_unlocked` |
| K-13 Import zurückrollen | `ImportService::rollback()` | `import_rollback_started` |
| K-13a Import verwerfen | `ImportService::discard()` (neuer Pflichtparameter `$reason`, Formularfeld) | `import_discarded` (vorher ohne Begründung) |
| K-15 Zertifikat korrigieren | `CertificateService::correct()` | `certificate_corrected` |
| K-15 Zertifikat widerrufen (Kategorie **und** Freitext) | `CertificateService::revoke()` | `certificate_revoked` |
| Zertifikat manuell ausstellen | `CertificateService::issue()` | `certificate_issued` |
| K-16 Dead-Letter verwerfen, zurückgehaltene Mails freigeben/verwerfen | `RepairService::reason()` (`discard_deliveries()`, `release_held()`, `discard_held()`) | `job_discarded`, `notifications_released`/`notifications_discarded` |
| Connector-Recovery (R3-10, aus `main`): Dead-Letter verwerfen, Austausch pausieren, Ereignisse erneut senden | `ConnectorRecovery::discard()`, `pause()`, `replay()` über `RepairService::reason()` (jetzt `Reason::require()` mit Feldfehler; vorher eigene Prüfung ohne Feldfehler) | `dead_letter_discarded`, `integration_paused`, `deliveries_replayed` |
| Outbox: zugestellte Ereignisse erneut senden | `OutboxDispatcher::replay( …, true, reason )` | `outbox.replayed` |
| Gruppe wiedereinsetzen (D11) | `GroupService::reinstate()` | `group.reinstated` |
| Gruppenbesitz übertragen | `GroupService::change_owner()` | `group.owner_changed` |
| Aufbewahrungsfrist über Standard (E-245): Speichern, Rückgängig, Import, CLI `--reason` | `Settings::retention_reason()` (`Reason::valid()`) | `settings_saved` / `settings_imported` (`context.reason`) |
| Einstellungen rückgängig mit längeren Fristen | `Settings::undo()` → jetzt `ccap_reason_required` (vorher `ccap_validation_failed`) | `settings_saved` (`context.reason`) |

- **Abgleich mit `main` (R2/R3):**
  - `RepairService::reason()` bleibt öffentlich (von `ConnectorRecovery` genutzt) und ruft jetzt `Reason::require()`. `OpsScreen` zeigt `Reason::message()` statt eines eigenen Texts.
  - `CourseTemplates` (R2-03) verwirft seinen temporären Import-Batch selbst (Probelauf, fehlgeschlagene Prüfung). Das ist keine Korrektur durch Personal; der Aufruf übergibt die feste Begründung `CourseTemplates::DISCARD_REASON`.
  - `GroupService::reinstate()` liegt in `main` jetzt in `reinstate_locked()`; die inklusive Grenze (E-371) ist dort übernommen.
- **Geänderte Fehlercodes:**
  - Aufgaben-Neubewertung ohne Begründung: `ccap_reason_required` statt `ccap_grade_invalid` (`reason: reason_required`).
  - Nachbewertung, Zertifikat ausstellen/korrigieren/widerrufen und Import-Rollback ohne Begründung: `ccap_reason_required` statt `ccap_validation_failed`.
  - Fortschritts-Reset ohne Begründung: `ccap_reason_required` statt `ccap_invalid_param`.
  - Alles steht in `docs/API-CHANGELOG.md`.
- **Oberfläche:**
  - Das Sperrformular verlangt das Begründungsfeld jetzt immer („Reason (required, recorded)“).
  - Das Widerrufsformular für Zertifikate heißt „Reason (required)“ und ist Pflicht.
  - Das Import-Verwerfen hat ein Pflichtfeld „Reason (required, recorded)“.
  - Alle Labels sind vorhandene msgids.
- **Tests:**
  - `tests/unit/CorrectionReasonTest.php`:
    - Validatorregeln: leer, null, 9 Zeichen auch mit Leerzeichen, Zeilenumbruch, Mehrbyte, Feldname.
    - Statische Prüfung, dass jeder Einstieg der Tabelle `Reason::require()` aufruft und die Bildschirme `Reason::message()` nutzen.
  - `tests/integration/CorrectionReasonTest.php`:
    - K-01, K-02 und manuelles Ende, K-03, K-04: abgelehnt ohne Wirkung; mit Begründung steht der getrimmte Text im Audit.
    - K-11, K-12 Sperre und Aufheben.
    - Gruppe, Outbox, zurückgehaltene Mails, E-245.
    - REST-Fehlerkörper mit `errors.reason` und `params.min`.
  - `tests/integration/ConnectorRecoveryTest.php` (MON-005): Feldfehler `errors.reason` und 9 Zeichen nach Trim abgelehnt.
  - Bestehende Tests nutzen jetzt Begründungen mit mindestens 10 Zeichen.
- **Nicht als Korrektur behandelt** (unverändert, zur Klärung):
  - Begründung beim Lesen fremder Versuchsdaten (E-82, `PolicyService::view_attempt`) ist Leserecht, keine Korrektur.
  - Die CSV-Begründung im Zertifikatsexport.
  - Sperrgründe für Einstellungen (`EffectiveSettings::lock`).
  - Rechte-Freigaben (`Import\Rights`).
  - Entfernen durch Gruppenbesitzer.
  - Normales Einstellungen-Rückgängig ohne längere Fristen.
  - Bestätigung der Site-Identität (K-17, `SiteIdentity::confirm()` hat noch kein Begründungsfeld).
  - Connector abschalten (`ConnectorRegistry::disable()`, Opt-out mit optionaler Notiz) ist eine Betreiberentscheidung, keine Korrektur.
  - Connector-Recovery „erneut versuchen“, „fortsetzen“ und „abgleichen“ (`retry()`, `resume()`, `reconcile()`) sind nicht zerstörend und haben nach R0-13 keine Begründungspflicht.
  - K-05/K-06/K-08/K-09/K-14 sind noch nicht gebaut.

- **Angepasste Tests aus `main`:** Neue R2/R3-Tests riefen `grant_manual()`, `extend()`, `CertificateService::revoke()` und die E-245-Begründung mit weniger als 10 Zeichen auf (`ConnectorCompatibilityTest`, `ConnectorContractTest`, `ConnectorRecoveryTest`, `CompatFixture`, `FlowHandoverTest`, `FinancialEventsContractTest`, `CourseTemplatesTest`, `GrantSourceParallelTest`, `ConcurrencyGaps2Test`, `RedeemUxFlowTest`, `ProviderStatusTest`, `SourceDesiredGrantsTest`, `SettingsPruefphaseTest`). Sie nutzen jetzt Begründungen mit mindestens 10 Zeichen.

## Gates (PHP 8.5, 01.12.2026)

- phpcs: OK
- phpstan: OK
- Unit: OK (291)
- Integration (`ccap_test_b`): OK (930, 3 übersprungen)
- Multisite (`ccap_test_b`): OK (946, 3 übersprungen)
- free-guard, textdomain-lint, `settings-doc.php --check`, `check-address.php`: OK
- ApiContractTest: OK. Routen und Hooks sind unverändert, deshalb keine neuen Snapshots.

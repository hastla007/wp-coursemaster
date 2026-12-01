# Mehrtrainer-Basis (Kursteam) und Lernziele – Einordnung und Nachweis (Free-Kern)

**Stand:** 01.12.2026 · **Branch:** `r11-f` (auf `origin/main` c3012be) · **Slice:** `mehrtrainer-lernziele`
**TODO-Zeilen:** `TODO-WETTBEWERBSANALYSE.md` „Mehrere Trainer je Kurs“ (Z. 666) und „Kompetenzmatrix/Lernziele“ (Z. 668).
**Quellen:** R0-07 §2 (Rolle Trainer/Autor), §3.1 Recht #24 `ccap_assign_staff`, §3.5 Regel 3, §4 B-2/B-3, D07-1; ENTSCHEIDUNGEN E-78, E-80, E-81, E-99, E-288, E-73, E-95; R0-11 BS-09, BS-36, C-04, C-11, Lizenzablauf-Tabelle; R0-04 BS-36; R0-13 §4.1; R0-24 Z. 666/668/710/713; R0-31 RT-20.

## 1. Einordnung (vor dem Bau geprüft)

| Teil | Edition/Phase laut Spezifikation | Folge für diesen Slice |
|---|---|---|
| Staff-Zuweisung je Kurs (`ccap_course_staff`, Rollen `author`/`trainer`, Trainer optional auf Gruppen beschränkt), Recht #24 `ccap_assign_staff` | **F1 / R1** (R0-07 B-2/B-3, D07-1, E-78; E-99 legt `ccap_trainer` in R1 fest und löst den Widerspruch zu R0-11) | **gebaut:** Der Kern hatte nur die Leseseite (Policy-Relationen) und das Recht #24, aber keinen Schreibweg, keine Oberfläche und kein Audit. Ohne diesen Weg konnte niemand einen Trainer zuordnen. |
| „Mehrere Trainer pro Kurs (Trainer-Kurs-Zuordnung)“ mit Rollen im Team (Leitung, Co-Trainer, Bewerter), Zuständigkeiten, Freigaben | **P3 / R3-08**, Entitlement *course.multi_instructor* (R0-11 BS-36, C-04, C-11; R0-04 BS-36; R0-24 Z. 666 „Pro-Ausbau R3-08“) | **nicht gebaut** (Pro-Code nur in captain-pro, Entscheidung der Inhaberin vom 30.11.2026, siehe R3-20). Freigaben von Teamänderungen definiert keine Spezifikation. |
| Kompetenzmatrix/Lernziele als eigenes Objekt mit Editor, Versionierung, Mapping auf Fragen/Prüfungen | **R4-01** (R0-24 Z. 668 „Matrix-Editor ohne Task → R4-01“); „Erweiterte Kompetenzmatrix“ zusätzlich **PK** `course.analytics` (R0-11 BS-09); E-73: keine eigene Kompetenztabelle, solange es keine manuellen/externen Nachweise gibt | **nicht gebaut.** R4-01 setzt R3-GATE, belegte Nachfrage und Freigabe der Inhaberin voraus. Die getrennte Auswertung Bearbeitung/Beherrschung/Nachweis besteht bereits (R1-10, `ProgressDimensions`, Z. 710). |

## 2. Ergebnis in einem Satz

Course Captain hat jetzt ein Kursteam: Im Kurseditor zeigt die Seitenbox „Kursteam“ Eigentümer/in, Autor/innen und Trainer/innen, die Seite „Kursteam“ erlaubt Inhabern von `ccap_assign_staff` das Hinzufügen und Entfernen (Trainer wahlweise nur für eine verknüpfte Gruppe), jede Änderung wirkt sofort auf die Policy, wird als `staff_assigned`/`staff_removed` pseudonymisiert auditiert, und `GET /courses/{id}/staff` liefert das Team lesend ohne E-Mail-Adressen.

## 3. Dateien

| Datei | Inhalt |
|---|---|
| `src/Course/CourseStaff.php` | **neu:** Dienst `team()`, `members()`, `course_groups()`, `candidates()`, `assign()`, `remove()`, `can_view()`, `can_manage()`; Validierung (Rolle, Konto auf der Site, Recht der Zielrolle, Duplikat, Eigentümer, Autor nur ganzer Kurs, Gruppe mit dem Kurs verknüpft); Transaktion mit Audit; `course_captain_policy_changed` |
| `src/Admin/CourseTeamScreen.php` | **neu:** Seitenbox im Kurseditor, versteckte Seite `course-captain-team`, admin-post `ccap_course_team_admin` (`staff_add`, `staff_remove` mit Bestätigung) |
| `src/Admin/AuthoringRoutes.php` | REST `GET /courses/{id}/staff` (`no-store`) |
| `src/Ops/AuditView.php` | Registry-Einträge `staff_assigned`, `staff_removed` (Bereich „Zugang“) |
| `src/Kernel/Plugin.php` | Registrierung `CourseTeamScreen` |
| `tests/integration/CourseStaffTest.php` | **neu:** STF-001…STF-010 |
| `docs/api/routes.v1.json`, `docs/API.md`, `docs/API-CHANGELOG.md` | neue Route (Snapshot mit `CCAP_UPDATE_SNAPSHOTS=1`, Tabellenzeile, Changelog-Eintrag) |
| `docs/user/admin.md` | Abschnitt „Kursteam“ |
| `tests/integration/ConcurrencyGaps2Test.php` | CON-009: die zwei sperrenden Lesezugriffe von `CourseStaff` geprüft und eingetragen (voller UNIQUE-Schlüssel bzw. PK + Kurs) |
| `languages/*` | POT neu erzeugt, 36 neue Zeichenketten in du und Sie |

Keine Schemaänderung (Tabelle `ccap_course_staff` besteht seit 1.0.0), keine neuen Hooks, keine neuen Einstellungen.

## 4. Verhalten und Regeln

| Regel | Umsetzung | Quelle |
|---|---|---|
| Wer ändert das Team | nur `ccap_assign_staff` (Administrator, Kursmanager); sonst 403 `ccap_forbidden`; unbekannter Kurs bzw. Nicht-Kurs 404 | R0-07 #24 |
| Kein Rechtezuwachs über das Team | Autor-Eintrag nur für Konten mit `ccap_edit_courses`, Trainer-Eintrag nur mit `ccap_view_reports` (422 `role_missing`) | R0-07 §3.5 (keine Rechte über die Rolle hinaus) |
| Gruppenumfang | Trainer: 0 = ganzer Kurs oder eine mit dem Kurs verknüpfte Gruppe (`ccap_group_course`, sonst 422 `not_linked`); Autor immer ganzer Kurs (422 `author_whole_course`) | R0-07 B-2/B-3 |
| Eigentümer | `post_author` wird angezeigt, nie gespeichert (422 `owner`) | R0-07 B-1 |
| Sofortige Wirkung | Policy-Memo geleert, `course_captain_policy_changed` | R0-07 P-11, RBAC-007 |
| Audit | `staff_assigned`/`staff_removed`, Objekt Kurs, betroffene Person als Pseudonym, Kontext `role`, `group_id`; keine Pflichtbegründung | R0-13 §4.1 („staff/roles“, B = nein), D12 |
| Lesen | `ccap_assign_staff`, Bearbeitungsrecht am Kurs (M-03) oder eigene Teamzuweisung; sonst 403; Anzeigename statt E-Mail | E-81 |
| Datenschutz | Einträge werden mit dem Konto gelöscht (bestehender PrivacyService, RT-20); REST-Antwort `private, no-store` | R0-31 RT-20 |

## 5. Tests

| ID | Prüft | Bezug |
|---|---|---|
| STF-001 | Autor, Trainer, Support, Lernende, Editor → 403; unbekannter Kurs/Modul → 404; Manager und Admin dürfen | #24 |
| STF-002 | `role_missing`, `exists`, `unknown` (Rolle, Konto), `author_whole_course`, `owner`, `not_linked` | §3.5, B-2/B-3 |
| STF-003 | Autor-Eintrag gibt M-03 und `edit_post` sofort; Trainer-Eintrag gibt kein Bearbeitungsrecht; Entfernen nimmt es sofort | B-2, RBAC-005, P-11 |
| STF-004 | Trainer auf Gruppe sieht nur Lernende dieser Gruppe; fremde Zuweisung 404; Entfernen sperrt sofort | B-3, RBAC-007 |
| STF-005 | Audit mit Pseudonymen, `subject_user_id` leer, Registry kennt beide Aktionen | R0-13 §4.1 |
| STF-006 | Leserechte (Manager, Admin, Eigentümer, Teammitglieder ja; andere 403; unbekannt 404) | E-81 |
| STF-007 | REST 401/403/404/200, `no-store`, keine E-Mail, Feldliste | R0-19 §3.1 |
| STF-008 | admin-post: Nonce, Duplikat-Meldung, Bestätigungspflicht, 403 ohne Recht | R0-07 P-04 |
| STF-009 | Seite: Formulare nur mit Recht, Liste für Teammitglieder, Ablehnung für Lernende; Seitenbox mit Link | – |
| STF-010 | Kontolöschung entfernt Teameinträge | RT-20 |

## 6. Gates

PHP 8.5, Datenbank `ccap_test_f`, nacheinander:

| Gate | Ergebnis |
|---|---|
| phpcs (gesamt) | 0 Befunde |
| phpstan | No errors |
| Unit | OK (288 Tests) |
| Integration | 933 Tests: 1 Fehlschlag CON-009 (neue sperrende Lesezugriffe von `CourseStaff` nicht in der Prüfliste) → eingetragen; `ConcurrencyGaps2Test` + `CourseStaffTest` danach OK (23 Tests) |
| Multisite | OK (948 Tests, 3 übersprungen) |
| free-guard / Selbsttest | 0 Befunde / OK |
| textdomain-lint | 0 Probleme |
| `tools/docs/settings-doc.php --check` | aktuell |
| `tools/i18n/check-address.php` | OK (du/Sie je 0 Befunde) |
| ApiContractTest | Snapshot `routes.v1.json` mit `CCAP_UPDATE_SNAPSHOTS=1` aktualisiert (neue Route), danach OK |
| POT | neu erzeugt; alle msgids in de_DE und de_DE_formal übersetzt |

## 7. Offen / Fragen an die Inhaberin

1. **Free/Pro-Grenze beim Kursteam:** R0-11 (Lizenzablauf-Tabelle: „Zuordnung weiterer Trainer“ gesperrt, „Zusatztrainer verlieren Objektrechte“) und R0-07/E-78/E-99 (Trainer-Zuweisung je Kurs in R1) sind nicht deckungsgleich. Umgesetzt ist R0-07: im Free-Kern beliebig viele Autor-/Trainer-Einträge je Kurs. Soll Free auf einen Trainer je Kurs begrenzt werden, braucht es eine Entscheidung und einen Andockpunkt für das Pro-Add-on (z. B. Filter für die zulässige Zahl bzw. zusätzliche Teamrollen).
2. **Pro-Ausbau R3-08** (Leitung/Co-Trainer/Bewerter, Zuständigkeiten, Freigaben): Inhalt erst mit dem Produktauftrag E-42 (Entitlement *course.multi_instructor* noch unbestätigt, R0-11 Hinweis 4); Code in captain-pro.
3. **Lernziele/Kompetenzmatrix:** bleibt R4-01 (Nachfrage und Freigabe der Inhaberin); bis dahin gilt die `competency:`-Tag-Konvention mit abgeleiteter Kompetenz (E-73).

# Review 1: Korrektheit und Sicherheit (Course Captain, origin/main)

- **RV1-01**
  - Schweregrad: mittel
  - Ort: `src/Event/AuditLog.php:72`
  - Beschreibung: `AuditLog::write()` liest den letzten `row_hash` der Epoche mit einem einfachen `SELECT … ORDER BY id DESC LIMIT 1`. Es gibt keine Sperre (kein `FOR UPDATE`, kein NamedLock), und die Methode läuft oft innerhalb einer REPEATABLE-READ-Transaktion. Zwei parallele Schreibvorgänge (oder eine Transaktion mit älterem Snapshot) verketten deshalb beide auf denselben Vorgänger. `AuditChain::verify()` prüft die Zeilen in ID-Reihenfolge und meldet dann einen Kettenbruch, obwohl nichts manipuliert wurde. Damit verliert der Manipulationsnachweis seinen Wert.
  - Fix: Das Lesen des Vorgängers und das Insert unter einen Lock legen, z. B. `GET_LOCK('ccap_audit_chain')` oder eine Ankerzeile mit `SELECT … FOR UPDATE`. Den Vorgänger erst unmittelbar vor dem Insert lesen.
  - Verifikation: `write()` Z. 57–80 und `AuditChain::verify()` Z. 35–60 (sequenzieller `seal($prev,$row)`-Vergleich) gelesen. `Database::prepare_session()` setzt keine andere Isolationsstufe. Aufrufe innerhalb von Transaktionen gibt es z. B. in `ProgressReset::reset_course()` und `PrivacyService::erase_user()`. Kein Test prüft `AuditChain::verify` nach parallelen Writes (grep in `tests/`).

- **RV1-02**
  - Schweregrad: mittel
  - Ort: `src/Access/GroupService.php:1071`
  - Beschreibung: `apply_status()` ignoriert das Ergebnis von `compare_and_swap()` für den Gruppenstatus. Danach überführt es trotzdem alle Seat-Grants nach `suspended`, `revoked` oder `active` und schreibt `group.status_changed`. Schlägt der CAS fehl, bleibt die Gruppe z. B. `active`, während alle Mitglieder ihren Zugang verlieren. Der CAS schlägt fehl, wenn `row_version` nicht mehr stimmt, etwa nach einem parallelen `rename()` (REST `PUT /me/groups/{uid}`) oder `set_claim_policy()`. Beide laufen nicht unter dem Gruppen-Lock.
  - Fix: Bei fehlgeschlagenem CAS die Gruppenzeile neu lesen und wiederholen, sonst `ccap_conflict` werfen, bevor Grants angefasst werden.
  - Verifikation: `set_status()` → `locked()` → `apply_status()` gelesen. `rename()` (Z. 682–694) und `set_claim_policy()` erhöhen `row_version` ohne `locked()`. `Database::compare_and_swap()` liefert bei 0 betroffenen Zeilen `false` (Z. 364–383).

- **RV1-03**
  - Schweregrad: mittel
  - Ort: `src/Access/GroupService.php:1052` (zusätzlich Z. 567)
  - Beschreibung: `shrink()` beendet die überzähligen Plätze per `end_seat()` (Seat `removed`, Grants `revoked`), ignoriert aber das CAS-Ergebnis für `seats`. Schlägt der CAS fehl, sind die Mitglieder entfernt, die Platzzahl bleibt aber unverändert. Das ist Datenverlust ohne den beabsichtigten Effekt, und `group.seats_changed` wird trotzdem gemeldet. Dasselbe gilt in `sync_source_group()` für die Erhöhung (Z. 567): Dort werden Event und Audit-Eintrag ohne erfolgreiche Änderung geschrieben.
  - Fix: Den CAS prüfen und bei Misserfolg abbrechen (`ccap_conflict`), bevor Plätze beendet oder Events geschrieben werden.
  - Verifikation: `shrink()` Z. 1039–1058 und `sync_source_group()` Z. 562–571 gelesen. Parallele Writer ohne Gruppen-Lock wie bei RV1-02.

- **RV1-04**
  - Schweregrad: mittel
  - Ort: `src/Access/GroupService.php:188`
  - Beschreibung: `rotate_link()` ignoriert das Ergebnis von `compare_and_swap()`. Trotzdem gibt es den neuen Token zurück und schreibt das Audit `group.token_rotated`. Schlägt der CAS fehl (paralleles `rename`/`set_claim_policy`, kein Gruppen-Lock), bekommt der Besitzer einen Link, der nie gespeichert wurde und darum nicht funktioniert. Der alte, eventuell geleakte Link bleibt gültig, obwohl der Docblock „the old one is invalid at once“ zusagt.
  - Fix: Wie in `rename()`/`set_claim_policy()` bei `false` `ccap_conflict` werfen, und zwar vor Audit und Rückgabe des Tokens.
  - Verifikation: `rotate_link()` Z. 181–192 mit `rename()` Z. 689 verglichen (dort wird das Ergebnis geprüft). Aufrufer sind `GroupOwnerRoutes::token()` und `GroupsView::handle()` (`link`). Tests rufen `rotate_link` nur ohne Konkurrenz auf.

- **RV1-05**
  - Schweregrad: niedrig
  - Ort: `src/Admin/LearnersScreen.php:194`–`206`
  - Beschreibung: Im Zweig `revoke` von `process()` wird nicht geprüft, ob der Grant (`object`) zum `course` des Formulars gehört. `change_grant()` macht diese Prüfung (Z. 278). So lässt sich über einen manipulierten Request ein Grant eines anderen Kurses beenden. Der Audit-Eintrag `grant.revoked_manually` trägt dann die falsche `course_id`. Außerdem fehlt der Betroffene (`$subject`), anders als bei `grant.suspended_manually`/`resumed_manually`.
  - Fix: Die Grant-Zeile laden, wie in `change_grant()` `course_id === $course` prüfen und `(int) $row['user_id']` als Subject an `AuditLog::write()` übergeben.
  - Verifikation: `process()` Z. 192–207 mit `change_grant()` Z. 275–301 verglichen. `PolicyService::manage_grant()` prüft keinen Kursbezug, nur `ccap_manage_grants`.

- **RV1-06**
  - Schweregrad: niedrig
  - Ort: `src/Exam/ExamSessions.php:185`
  - Beschreibung: `view()` ruft `expire_if_due($session)` vor der Eigentums- und Policy-Prüfung in `owned()` auf. Jeder eingeloggte Nutzer kann so über `GET /exam-sessions/{id}` mit fremden, aufzählbaren IDs die Auswertung fremder überfälliger Versuche auslösen, inklusive Status `evaluated`, Outbox-Event `exam.passed`/`exam.failed` und `course_captain_policy_changed`. Die Antwort ist zwar 404, die Seiteneffekte passieren aber vor der Autorisierung. Das widerspricht dem Vertrag „own session or 404“.
  - Fix: Zuerst `owned()` prüfen und `expire_if_due()` erst danach aufrufen, oder die Zeile einmal lesen und die Prüfungen wie in `mutate()` durchführen.
  - Verifikation: `view()` Z. 184–186, `expire_if_due()` Z. 1241–1246 → `finish()` Z. 736–777 gelesen. Route `/exam-sessions/(?P<session>\d+)` in `LearnerRoutes` hat nur `logged_in` als `permission_callback`.

Anzahl: 6 Befunde (0 hoch, 4 mittel, 2 niedrig).

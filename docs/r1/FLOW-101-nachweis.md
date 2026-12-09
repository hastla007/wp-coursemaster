# FLOW-101 · Nachweis: neutrale Lern-, Prüfungs-, Fortschritts-, Zertifikats-, Zugangs- und Autorenabläufe

**Stand:** 09.12.2026 · **Bezug:** TODO FLOW-101 (`TODO-WETTBEWERBSANALYSE.md`, Abschnitt FLOW, R1/R2) · **Branch:** `r14-d` (Basis `8a1d8a1`)
**Quellen:** Prozesskatalog `konzept.md` Kap. 34 in der Matrix `docs/r0/R0-41-prozesskatalog-matrix.md` (§1 Owner/Komponente/führender Test, §2 Testdimensionen, §4.2 Lücken); Fall → Testfall-IDs aus `docs/r0/R0-12-tests-gates-backlog.md` §1.1; R1-Paritätsmatrix = Golden-Master-Katalog `docs/r0/R0-05-golden-master.md` §1 (GM-001…GM-210) mit der Rückverfolgung `tools/qa/gm-coverage.php` und der Ausnahmeliste `tools/qa/gm-coverage-exceptions.php`.

## 0. Methode

1. **Abläufe:** die 25 Fälle `ID-01…06`, `LEARN-01…10`, `ACCESS-01…09`. LEARN-09 ist R2 (FLOW-102, erledigt) und hier nur der Vollständigkeit halber aufgeführt; ID-06 ist Identität R4, geprüft wird der R1-Isolationsteil.
2. **Verknüpfung mit der Paritätsmatrix:** je Fall die GM-IDs aus der Spalte „Testfall-IDs“ von R0-12 §1.1 (Bereiche aufgelöst, z. B. `GM-055…GM-074`). Fälle ohne GM-ID haben keinen LearnBoating-Bestand (Zertifikate LEARN-08 sind neu, R0-05 §1.22/R0-29; ID-02, ACCESS-06, ACCESS-09 sind Quellen-/Claim-Abläufe, die R0-05 nicht als GM führt) und werden über ihre Katalogfälle und R0-41 belegt.
3. **Code:** die Owner-Komponenten aus R0-41 §1, je als Datei unter `src/` geprüft (alle vorhanden).
4. **Tests:** je GM-ID alle Tests mit `@group GM-xxx` oder der ID im Methodennamen (gleiche Regel wie `gm-coverage.php`), dazu die führenden Tests aus R0-41 §1 und alle Testverweise der neun Dimensionen aus R0-41 §2. Jeder Verweis wurde gegen `tests/` aufgelöst (keiner fehlt) und mit dem Ergebnis der Testläufe aus §6 (JUnit-Log) versehen: ✓ bestanden, ✗ fehlgeschlagen, `s` übersprungen, `?` nicht in einem PHPUnit-Lauf (nur Playwright).
5. **Lücken:** die Lücken-Zellen der Dimensionsmatrix (R0-41 §4.2) wurden einzeln gegen den aktuellen Testbestand geprüft; noch offene mit neuen Tests in `tests/integration/Flow101Test.php` geschlossen (§3).

Die Auswertung ist reproduzierbar: Testindex (Methoden und `@group`-Tags) aus `tests/**/*.php`, Ergebnisse aus `--log-junit` der Läufe in §6.

## 1. Übersicht je Ablauf

| Ablauf | Bereich | Paritätszeilen (R0-05, über R0-12 §1.1) | Code (Owner-Komponenten R0-41 §1) | führende Tests (R0-41 §1) | Ergebnis |
|---|---|---|---|---|---|
| ID-01 | Zugang (Lernzugriff, IDOR) | 3: GM-001, GM-049, GM-151 | `src/Policy/PolicyService.php`, `src/Policy/Relations.php` | `PolicyTest::test_RBAC_001_002_008_009_020_learning_access` ✓, `GoldenMasterTest::test_GM_049_151_idor` ✓ | bestanden (13 Verweise ✓) |
| ID-02 | Zugang (Einladung, Claim) | keine GM-Zeile; Katalogfälle R0-12 §1.1 | `src/Access/GroupService.php`, `src/Access/GrantService.php` | `AccessTest::test_SEAT_002_005_invitations` ✓, `AccessTest::test_SEAT_007_015_expiry_and_address_binding` ✓, `CoreAcceptanceTest::test_CORE_01_foreign_address_without_claim_creates_nothing` ✓ | bestanden (12 Verweise ✓) |
| ID-03 | Zugang (Gruppen, Plätze) | 2: GM-094, GM-098 | `src/Access/GroupService.php` | `AccessTest::test_SEAT_001_021_create` ✓, `ConcurrencyTest::test_CON_001_002_last_seat` ✓, `GroupCertificateAdminTest::test_GRP_004_005_011_013_seats_and_invitations` ✓ | bestanden (13 Verweise ✓) |
| ID-04 | Rollen | 2: GM-153, GM-154 | `src/Policy/Roles.php`, `src/Policy/RoleCaps.php` | `PolicyTest::test_RBAC_097_roles_and_defaults` ✓, `PolicyTest::test_RBAC_091_092_escalation` ✓, `OpsDashboardTest::test_SUP_001_006_roles` ✓ | bestanden (10 Verweise ✓) |
| ID-05 | Identität, Datenschutz, Sperre | 2: GM-102, GM-177 | `src/Privacy/PrivacyService.php`, `src/Policy/Relations.php`, `src/Policy/LearnerLock.php` | `PolicyTest::test_RBAC_050_056_lock_and_unlock` ✓, `LearnerLockTest::test_SUP_004_GRANT_019_lock_and_lift_with_audit` ✓, `PrivacyOpsTest::test_GM_172_export_and_erase` ✓, `PrivacyOpsTest::test_GM_102_103_seats_and_invitations` ✓ | bestanden (17 Verweise ✓) |
| ID-06 | Site-Isolation | 1: GM-186 | `src/Kernel/SiteIdentity.php` | `MultisiteTest::test_MS_005_activation_on_site_2_is_isolated` ✓, `RecoveryMultisiteTest::test_REC_024_restore_of_one_site_leaves_the_other_untouched` ✓ | bestanden (7 Verweise ✓) |
| LEARN-01 | Autoren (Veröffentlichen) | 4: GM-001, GM-003, GM-137, GM-144 | `src/Course/CoursePublisher.php`, `src/Publish/CourseValidator.php` | `CourseModelTest::test_publish_creates_immutable_revisions` ✓, `PublishValidatorTest::test_publish_paths` ✓, `ConcurrencyTest::test_CON_011_parallel_publish` ✓ | bestanden (16 Verweise ✓) |
| LEARN-02 | Lernen (Lektion, Medien, Activity) | 10: GM-007, GM-008, GM-009, GM-010, GM-011, GM-012, GM-013, GM-014, GM-015, GM-016 | `src/Activity/ActivityService.php`, `src/Activity/ActivityProgress.php` | `ActivityTest::test_GM_007_lesson_quiz` ✓, `ActivityTest::test_GM_008_012_013_014_video_view` ✓, `ContentGateTest::test_protected_files` ✓ | bestanden (25 Verweise ✓) |
| LEARN-03 | Fortschritt (Speichern, Fortsetzen) | 6: GM-011, GM-027, GM-036, GM-075, GM-077, GM-209 | `src/Activity/ActivityProgress.php`, `src/Progress/CourseProgress.php` | `ActivityTest::test_GM_209_progress_monotonic_over_rest` ✓, `ConcurrencyTest::test_CON_019_double_completion` ✓, `ExamTest::test_R120_reload_resume` ✓ | bestanden (16 Verweise ✓) |
| LEARN-04 | Prüfung (Start, Abgabe, Ablauf) | 12: GM-027, GM-028, GM-029, GM-035, GM-036, GM-037, GM-038, GM-039, GM-045, GM-050, GM-053, GM-054 | `src/Exam/ExamSessions.php` | `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓, `ExamTest::test_GM_039_submit_and_evaluation` ✓, `ConcurrencyTest::test_CON_016_parallel_submit` ✓ | bestanden (27 Verweise ✓) |
| LEARN-05 | Prüfung (Wiederholung, Limit, Sperrfrist) | 5: GM-030, GM-040, GM-041, GM-046, GM-210 | `src/Exam/ExamSessions.php`, `src/Exam/ExamRules.php` | `ExamTest::test_GM_210_attempts_and_cooldown` ✓, `ExamTest::test_R120_replay_and_manipulation` ✓ | bestanden (16 Verweise ✓); Befund §4 behoben, Option „Versuchszähler zurücksetzen“ offen (FLOW-101a) |
| LEARN-06 | Lernen (Smarttrainer, Karten, Listen) | 20: GM-055, GM-056, GM-057, GM-058, GM-059, GM-060, GM-061, GM-062, GM-063, GM-064, GM-065, GM-066, GM-067, GM-068, GM-069, GM-070, GM-071, GM-072, GM-073, GM-074 | `src/Learning/SmartTrainer.php`, `src/Learning/Flashcards.php`, `src/Learning/Favorites.php`, `src/Learning/ErrorTraining.php` | `SmartTrainerTest::test_GM_066_067_stages_and_intervals` ✓, `LearningListsTest::test_GM_070_071_error_training` ✓, `GoldenMasterGapsTest::test_GM_061_learning_answer_idempotency` ✓ | bestanden (33 Verweise ✓) |
| LEARN-07 | Fortschritt (Completion, Mastery, Kompetenz) | 4: GM-009, GM-066, GM-075, GM-076 | `src/Progress/CourseProgress.php`, `src/Progress/Competency.php` | `ProgressTest::test_competency` ✓, `ProgressTest::test_mastery_ratio` ✓, `CertificateTest::test_competency_and_review` ✓ | bestanden (15 Verweise ✓) |
| LEARN-08 | Zertifikat | keine (ohne LB-Quelle, R0-05 §1.22; Katalog CRT R0-29) | `src/Certificate/CertificateService.php` | `CertificateTest::test_CRT_001_002_auto_issue_once` ✓, `CertificateTest::test_CRT_003_010_012_correction` ✓, `CertificateTest::test_CRT_013_014_028_revocation` ✓ | bestanden (12 Verweise ✓) |
| LEARN-09 | R2 (Notizen, Aufgaben, Vorlagen, Builder) | – (R2) | – | R2 | R2, nicht FLOW-101 (FLOW-102 erledigt) |
| LEARN-10 | Autoren (Import, Rollback, Löschen) | 19: GM-118, GM-119, GM-120, GM-121, GM-122, GM-123, GM-124, GM-125, GM-126, GM-127, GM-128, GM-129, GM-130, GM-131, GM-132, GM-133, GM-134, GM-135, GM-136 | `src/Import/ImportService.php`, `src/Import/ImportRunner.php`, `src/Course/DeletionGuard.php` | `GoldenMasterMediaTest::test_GM_118_package_path_and_counts` ✓, `ImportTest::test_import_lifecycle` ✓, `ImportBatchTest::test_GM_136_defects_abort_at_half_and_resume` ✓ | bestanden (48 Verweise ✓, 1 übersprungen/nicht in PHPUnit) |
| ACCESS-01 | Zugang (manuell, Selbsteinschreibung, Regel) | 4: GM-081, GM-087, GM-094, GM-098 | `src/Access/GrantService.php`, `src/Access/SelfEnrollment.php`, `src/Access/AccessRules.php` | `AccessTest::test_GRANT_002_003_manual` ✓, `GoldenMasterTest::test_GM_081` ✓, `LearnerUiTest::test_self_enrollment` ✓ | bestanden (14 Verweise ✓) |
| ACCESS-02 | Zugang (Quelle, Idempotenz) | 2: GM-088, GM-089 | `src/Access/GrantService.php`, `src/Access/GrantReconciler.php` | `AccessTest::test_GRANT_004_006_source_idempotency` ✓, `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓, `CoreAcceptanceTest::test_CORE_03_same_callback_ten_times_gives_one_grant` ✓ | bestanden (14 Verweise ✓) |
| ACCESS-03 | Zugang (mehrere Quellen) | 2: GM-085, GM-092 | `src/Policy/Relations.php` | `AccessTest::test_GRANT_010_no_access_change_with_second_source` ✓, `GoldenMasterG3Test::test_GM_092_manual_group_and_free_rule_combined` ✓ | bestanden (9 Verweise ✓) |
| ACCESS-04 | Zugang (Statusautomat, Pending-Timeout) | 1: GM-091 | `src/Access/GrantTransitions.php`, `src/Access/GrantService.php` | `AccessTest::test_GRANT_001_transition_table` ✓, `AccessTest::test_GRANT_015_016_020_precedence_and_retry` ✓, `LearnerTest::test_GM_091_access_states` ✓ | bestanden (13 Verweise ✓) |
| ACCESS-05 | Zugang (Ablauf, Verlängerung, Pause) | 3: GM-084, GM-086, GM-089 | `src/Access/GrantService.php` | `AccessTest::test_GRANT_012_chain_and_restack` ✓, `AccessTest::test_GRANT_007_009_final_states` ✓, `NotificationTest::test_NTF_002_access_expired` ✓ | bestanden (13 Verweise ✓) |
| ACCESS-06 | Zugang (Refund, Historie bleibt) | keine GM-Zeile; Katalogfälle R0-12 §1.1 | `src/Access/GrantService.php` | `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status` ✓, `ExamTest::test_GRANT_027_revoked_during_exam` ✓ | bestanden (9 Verweise ✓) |
| ACCESS-07 | Zugang (Plätze reduzieren, Bundle) | 2: GM-101, GM-198 | `src/Access/GroupService.php`, `src/Course/CourseRelations.php` | `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓, `PolicyTest::test_bundle_grants_access_to_contained_courses` ✓, `CoreAcceptanceTest::test_CORE_05_partial_refund_revokes_only_that_line` ✓ | bestanden (12 Verweise ✓) |
| ACCESS-08 | Zugang (Content-Gate, Dateien) | 11: GM-015, GM-107, GM-108, GM-109, GM-110, GM-111, GM-112, GM-113, GM-114, GM-115, GM-116 | `src/Access/ContentGate.php`, `src/Access/ProtectedFiles.php`, `src/Access/ContentProtection.php` | `ContentGateTest::test_protected_files` ✓, `ContentGateTest::test_protected_pages` ✓, `LessonViewTest::test_locked_lesson_403_and_unknown_404` ✓ | bestanden (23 Verweise ✓) |
| ACCESS-09 | Zugang (Quelle fällt aus) | keine GM-Zeile; Katalogfälle R0-12 §1.1 | `src/Access/GrantReconciler.php`, `src/Ops/IntegrationStatus.php` | `OutboxTest::test_reconciler_with_fake_source` ✓, `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` ✓, `OpsDashboardTest::test_CT_09_integration_status` ✓, `SourceDisabledPolicyTest::test_ACCESS_09_policy_keep_and_flag_marks_for_review` ✓ | bestanden (9 Verweise ✓) |

`s` = übersprungen: `ImportBatchTest::test_GM_136_pkg_large_full_volume` ist der Volllastlauf (nur mit `CCAP_GM136_FULL=1`); GM-136 belegt zusätzlich `ImportBatchTest::test_GM_136_defects_abort_at_half_and_resume` ✓.

## 2. Je Ablauf: Paritätszeilen, Dimensionen, Katalogfälle

### ID-01 · Zugang (Lernzugriff, IDOR)

*R0-12 §1.1:* Angemeldeter Nutzer erhält nur eigene Kurse; Rollenwechsel, Sperre, fremde Kurs-ID ohne IDOR · Tasks R1-03, R1-13, R1-16

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-001 | `CourseModelTest::test_GM_001_GM_003_catalog_and_status` ✓, `GoldenMasterTest::test_GM_001` ✓, `LearnerTest::test_GM_001_catalog` ✓ |
| GM-049 | `GoldenMasterTest::test_GM_049_151_idor` ✓ |
| GM-151 | `GoldenMasterTest::test_GM_049_151_idor` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `PolicyTest::test_RBAC_001_002_008_009_020_learning_access` ✓ · Ablehnung: `GoldenMasterTest::test_GM_049_151_idor` ✓, `ApiContractTest::test_CT_02_foreign_is_404_and_messages_are_catalog_texts` ✓ · Duplicate: n/a (lesend, kein Zustand) · Parallelität: `CacheTest::test_CON_028_user_scope` ✓ · Timeout: n/a (keine Wartezeit) · Partnerausfall: n/a (kein Partner, Z-6) · Retry: n/a (lesend) · Widerruf: `PolicyTest::test_RBAC_007_049_063_083_changes_apply_immediately` ✓, `PolicyTest::test_RBAC_050_056_lock_and_unlock` ✓ · Recovery: n/a (kein Zustand)

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 7 von 10 mit Test-Tag; ohne Tag: SEC-003, SEC-004, CON-022

### ID-02 · Zugang (Einladung, Claim)

*R0-12 §1.1:* Gastkauf: Zugang erst nach verifiziertem Claim, nie Übernahme per E-Mail · Tasks R1-13; R3-02, R3-13

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_SEAT_002_005_invitations` ✓ · Ablehnung: `AccessTest::test_SEAT_007_015_expiry_and_address_binding` ✓, `CoreAcceptanceTest::test_CORE_01_foreign_address_without_claim_creates_nothing` ✓ · Duplicate: `AccessTest::test_SEAT_002_005_invitations` ✓ · Parallelität: `GrantSourceParallelTest::test_CON_003_personal_invitation_two_accounts` ✓ · Timeout: `AccessTest::test_SEAT_007_015_expiry_and_address_binding` ✓ · Partnerausfall: R3 (Gastkauf aus Woo, E-30, ID-015) · Retry: `NotificationTest::test_NTF_029_invitation_resend` ✓ · Widerruf: `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓ · Recovery: ~~Lücke (ID-003/ID-004: Claim nach Kontowechsel)~~ → `Flow101Test::test_ID_02_claim_after_address_change_recovery` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 5 von 10 mit Test-Tag; ohne Tag: ID-005, ID-015, SEC-020, SEC-021, SEC-041

### ID-03 · Zugang (Gruppen, Plätze)

*R0-12 §1.1:* Käufer ≠ Lernender, mehrere Plätze; jede Zuweisung einmalig und bestätigt · Tasks R1-13, R1-35; R3-02

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-094 | `AccessTest::test_SEAT_001_021_create` ✓ |
| GM-098 | `AccessTest::test_SEAT_002_005_invitations` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_SEAT_001_021_create` ✓ · Ablehnung: `AccessTest::test_group_link_full_rotation_and_status` ✓ · Duplicate: `AccessTest::test_SEAT_001_021_create` ✓ · Parallelität: `ConcurrencyTest::test_CON_001_002_last_seat` ✓ · Timeout: `AccessTest::test_SEAT_007_015_expiry_and_address_binding` ✓ · Partnerausfall: R3 (Kauf von Plätzen) · Retry: `NotificationTest::test_NTF_029_invitation_resend` ✓ · Widerruf: `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓ · Recovery: `GroupAuditTest::test_D11_reinstate_ended_group` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 10 von 11 mit Test-Tag; ohne Tag: ID-007

### ID-04 · Rollen

*R0-12 §1.1:* Getrennte Objekt-/Site-Rechte für Trainer, Autor, Tutor, Shop-Manager, Admin · Tasks R1-03, R1-31, R1-34

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-153 | `LifecycleTest::test_GM_158_activation_deactivation_reactivation` ✓, `PolicyTest::test_RBAC_095_roles_on_deactivate_and_uninstall` ✓ |
| GM-154 | `PolicyTest::test_RBAC_032_to_036_staff_on_attempts` ✓ – teilweise: C-B answers 404 (CT-02 "foreign = invisible") instead of 403. |

*Dimensionen (R0-41 §2):* Happy Path: `PolicyTest::test_RBAC_097_roles_and_defaults` ✓ · Ablehnung: `PolicyTest::test_RBAC_091_092_escalation` ✓ · Duplicate: n/a (Rollenzuweisung ist Zustand, kein Ereignis) · Parallelität: n/a (Einstellung mit Revision, SET-Konflikt in `SettingsTest`) · Timeout: n/a · Partnerausfall: n/a (Woo-/Suite-Rollen erhalten keine Caps, kein Partneraufruf) · Retry: n/a · Widerruf: `PolicyTest::test_RBAC_095_roles_on_deactivate_and_uninstall` ✓ · Recovery: `PolicyTest::test_RBAC_095_roles_on_deactivate_and_uninstall` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 18 von 20 mit Test-Tag; ohne Tag: SEC-044, MS-023

### ID-05 · Identität, Datenschutz, Sperre

*R0-12 §1.1:* E-Mail-Wechsel, Kontolöschung, Sperre, Zusammenführung · Tasks R1-17, R1-13, R1-03, R1-38

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-102 | `PrivacyOpsTest::test_GM_102_103_seats_and_invitations` ✓ |
| GM-177 | `PrivacyOpsTest::test_GM_102_103_seats_and_invitations` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `PrivacyOpsTest::test_GM_172_export_and_erase` ✓ · Ablehnung: `PolicyTest::test_RBAC_050_056_lock_and_unlock` ✓, `LearnerLockTest::test_SUP_004_rights` ✓ · Duplicate: ~~Lücke (ID-010: doppelter Löschantrag)~~ → `Flow101Test::test_ID_05_duplicate_erasure_request_creates_one_request` ✓, `ProcessCatalogGapsTest::test_OPS_01_eraser_twice_is_idempotent` ✓ · Parallelität: ~~Lücke (ID-014)~~ → `ProcessCatalogGapsTest::test_ID_014_account_deletion_parallel_to_join` ✓, `ConcurrencyGaps2Test::test_CON_014_account_deletion_parallel_to_join_and_grant` ✓ · Timeout: `PrivacySettingsTest::test_SET_110_confirmed_requests` ✓ · Partnerausfall: n/a (kein Partner) · Retry: `GmOpsPrivacyFaqTest::test_GM_175_async_export` ✓ · Widerruf: `PrivacyOpsTest::test_GM_102_103_seats_and_invitations` ✓ · Recovery: `RecoveryTest::test_PRIV_010_erasure_then_restore_is_detected` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 5 von 15 mit Test-Tag; ohne Tag: ID-009, ID-011, ID-012, ID-013, SUP-012, SUP-013, SUP-014, MS-016, MS-017, PRIV-009

### ID-06 · Site-Isolation

*R0-12 §1.1:* Multisite/Cross-Site-Identität · Tasks R1-23, R1-30; R4-01

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-186 | `RecoveryMultisiteTest::test_REC_019_multisite_deletes_only_on_agreeing_sites` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `MultisiteTest::test_MS_005_activation_on_site_2_is_isolated` ✓ · Ablehnung: `MultisiteTest::test_MS_001_network_activation_is_blocked_before_any_write` ✓ · Duplicate: n/a (R4: keine Cross-Site-Identität) · Parallelität: n/a (R4) · Timeout: n/a · Partnerausfall: n/a · Retry: n/a · Widerruf: `MultisiteTest::test_MS_014_deactivation_is_per_site` ✓ · Recovery: `RecoveryMultisiteTest::test_REC_024_restore_of_one_site_leaves_the_other_untouched` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 15 von 25 mit Test-Tag; ohne Tag: MS-006, MS-007, MS-009, MS-010, MS-011, MS-013, MS-016, MS-017, MS-019, MS-022

### LEARN-01 · Autoren (Veröffentlichen)

*R0-12 §1.1:* Kurs: Entwurf → veröffentlicht → Revision → archiviert · Tasks R1-04, R1-05, R1-26, R1-27, R1-37

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-001 | `CourseModelTest::test_GM_001_GM_003_catalog_and_status` ✓, `GoldenMasterTest::test_GM_001` ✓, `LearnerTest::test_GM_001_catalog` ✓ |
| GM-003 | `CourseModelTest::test_GM_001_GM_003_catalog_and_status` ✓ |
| GM-137 | `GoldenMasterImportTest::test_GM_137_hand_built_course` ✓ |
| GM-144 | `GoldenMasterTest::test_GM_144` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `CourseModelTest::test_publish_creates_immutable_revisions` ✓ · Ablehnung: `PublishValidatorTest::test_structure_blockers` ✓, `GoldenMasterTest::test_GM_144` ✓ · Duplicate: `AuthoringTest::test_publish_box_does_not_republish_and_panels_refresh` ✓ · Parallelität: `ConcurrencyTest::test_CON_011_parallel_publish` ✓ · Timeout: n/a (synchron) · Partnerausfall: n/a (kein Partner) · Retry: n/a (Veröffentlichen ist bewusste Aktion) · Widerruf: `CourseModelTest::test_archive_and_republish` ✓ · Recovery: `ExamSnapshotImmutabilityTest::test_question_options_and_order_frozen_against_author_changes` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 21 von 63 mit Test-Tag; ohne Tag: REV-038, REV-039, REV-040, REV-043, REV-044, PUB-004, PUB-005, PUB-007, PUB-008, PUB-009, PUB-010, PUB-011, PUB-012, PUB-015, PUB-018, PUB-019, PUB-021, PUB-024, PUB-028, PUB-029, PUB-030, PUB-031, PUB-032, PUB-033, PUB-035, PUB-036, PUB-037, PUB-038, PUB-039, PUB-041, PUB-042, PUB-043, PUB-044, PUB-045, PUB-046, PUB-047, PUB-048, PUB-049, PUB-050, PUB-051, PUB-052, LOC-008

### LEARN-02 · Lernen (Lektion, Medien, Activity)

*R0-12 §1.1:* Lektion, Video, Datei, Activity bearbeiten, freigeben, absolvieren; keine fremden Uploads · Tasks R1-05, R1-07, R1-14

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-007 | `ActivityTest::test_GM_007_lesson_quiz` ✓ |
| GM-008 | `ActivityTest::test_GM_008_012_013_014_video_view` ✓ |
| GM-009 | `GoldenMasterTest::test_GM_009` ✓, `ProgressTest::test_GM_009_completion` ✓ |
| GM-010 | `GoldenMasterLearningTest::test_GM_010_lesson_quiz_completes_lesson` ✓ |
| GM-011 | `ActivityTest::test_GM_011_progress` ✓ |
| GM-012 | `ActivityTest::test_GM_008_012_013_014_video_view` ✓ |
| GM-013 | `ActivityTest::test_GM_008_012_013_014_video_view` ✓ |
| GM-014 | `ActivityTest::test_GM_008_012_013_014_video_view` ✓ |
| GM-015 | `ContentGateTest::test_protected_files` ✓, `GoldenMasterTest::test_E332_GM_082_015_062_kind_limits_at_once` ✓, `GoldenMasterTest::test_GM_015_downloads` ✓ |
| GM-016 | `ContentGateTest::test_protected_files` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ActivityTest::test_GM_007_lesson_quiz` ✓ · Ablehnung: `ContentGateTest::test_protected_files` ✓, `PolicyTest::test_RBAC_067_068_072_074_files` ✓ · Duplicate: `ActivityTest::test_GM_011_progress` ✓ · Parallelität: `ConcurrencyTest::test_CON_008_first_progress_row` ✓ · Timeout: n/a (keine Frist) · Partnerausfall: `ExternalMediaViewTest::test_click_to_load_placeholder_with_load_button` ✓ · Retry: `ActivityTest::test_GM_209_progress_monotonic_over_rest` ✓ · Widerruf: `ExamTest::test_GRANT_027_revoked_during_exam` ✓ · Recovery: `GoldenMasterG3Test::test_GM_117_read_only_restore_check` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 18 von 22 mit Test-Tag; ohne Tag: PUB-028, PRIV-016, SEC-033, SEC-042

### LEARN-03 · Fortschritt (Speichern, Fortsetzen)

*R0-12 §1.1:* Fortschritt speichern, unterbrechen, fortsetzen, Gerätewechsel; nie rückwärts · Tasks R1-10, R1-16, R1-20

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-011 | `ActivityTest::test_GM_011_progress` ✓ |
| GM-027 | `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓, `live-smoke.js::exam started, answered, reloaded and submitted` (Playwright) |
| GM-036 | `ExamTest::test_R120_offline_buffer_and_tabs` ✓ |
| GM-075 | `LearningStagesTest::test_GM_075_stage_counts` ✓ |
| GM-077 |  – Ausnahme `r2` (E-05): Second channel is the app API (no app API in R1). |
| GM-209 | `ActivityTest::test_GM_011_progress` ✓, `ActivityTest::test_GM_209_progress_monotonic_over_rest` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ActivityTest::test_GM_011_progress` ✓ · Ablehnung: `LessonViewTest::test_locked_lesson_403_and_unknown_404` ✓ · Duplicate: `ConcurrencyTest::test_CON_019_double_completion` ✓ · Parallelität: `ExamTest::test_R120_offline_buffer_and_tabs` ✓ · Timeout: n/a (Fortschritt ohne Frist) · Partnerausfall: n/a · Retry: `ActivityTest::test_GM_209_progress_monotonic_over_rest` ✓ · Widerruf: `GoldenMasterLearningTest::test_GM_078_progress_reset` ✓ · Recovery: `ProgressTest::test_rebuild` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 2 von 3 mit Test-Tag; ohne Tag: REV-036

### LEARN-04 · Prüfung (Start, Abgabe, Ablauf)

*R0-12 §1.1:* Prüfung starten, speichern, Zeitlimit, Abgabe, Bewertung · Tasks R1-06, R1-08, R1-09, R1-20, R1-33

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-027 | `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓, `live-smoke.js::exam started, answered, reloaded and submitted` (Playwright) |
| GM-028 | `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓, `GoldenMasterTest::test_GM_028_029_er_a` ✓, `live-smoke.js::exam started, answered, reloaded and submitted` (Playwright) |
| GM-029 | `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓, `GoldenMasterTest::test_E331_part_contract_and_validator` ✓, `GoldenMasterTest::test_GM_028_029_er_a` ✓, `GoldenMasterTest::test_GM_029_parts_over_module_groups` ✓ |
| GM-035 | `ExamTest::test_GM_035_expiry` ✓ |
| GM-036 | `ExamTest::test_R120_offline_buffer_and_tabs` ✓ |
| GM-037 | `ExamTest::test_R120_offline_buffer_and_tabs` ✓ |
| GM-038 | `ExamTest::test_GM_038_offline_answers_over_rest` ✓, `ExamTest::test_R120_rest` ✓ |
| GM-039 | `ExamTest::test_GM_039_submit_and_evaluation` ✓ |
| GM-045 | `ConcurrencyTest::test_CON_005_parallel_starts` ✓ – teilweise: Code `ccap_exam_start_busy` (409) instead of `ccap_busy_retry` (422). |
| GM-050 | `exam-room.js::GM-050 offline answer buffered, notice shown, re-sent` (Playwright) |
| GM-053 | `ConcurrencyTest::test_CON_016_parallel_submit` ✓ |
| GM-054 | `ExamTest::test_R120_offline_buffer_and_tabs` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ExamTest::test_GM_027_028_029_start_resume_and_composition` ✓ · Ablehnung: `ExamTest::test_R120_replay_and_manipulation` ✓ · Duplicate: `ConcurrencyTest::test_CON_016_parallel_submit` ✓ · Parallelität: `ConcurrencyTest::test_CON_005_parallel_starts` ✓ · Timeout: `ExamTest::test_GM_035_expiry` ✓ · Partnerausfall: n/a (kein Partner; Netzwerkabbruch siehe Retry) · Retry: `ExamTest::test_GM_038_offline_answers_over_rest` ✓ · Widerruf: `ExamTest::test_GRANT_027_revoked_during_exam` ✓ · Recovery: `ExamTest::test_R120_reload_resume` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 5 von 10 mit Test-Tag; ohne Tag: NFR-005, REC-011, SEC-009, SEC-012, SEC-013

### LEARN-05 · Prüfung (Wiederholung, Limit, Sperrfrist)

*R0-12 §1.1:* Nicht bestanden, Wiederholung, Versuchslimit, Sperrfrist; keine Umgehung per URL/REST · Tasks R1-08, R1-09, R1-20

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-030 | `GoldenMasterTest::test_GM_030` ✓, `GoldenMasterTest::test_GM_030_part_p2_over_module_group` ✓ |
| GM-040 | `ExamTest::test_GM_040_041_cancel` ✓, `GoldenMasterGapsTest::test_GM_051_cancel_dialog` ✓ |
| GM-041 | `ExamTest::test_GM_040_041_cancel` ✓ |
| GM-046 | `ExamTest::test_R120_start_rate_limit` ✓ |
| GM-210 | `ExamTest::test_GM_210_attempts_and_cooldown` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ExamTest::test_GM_210_attempts_and_cooldown` ✓ · Ablehnung: `ExamTest::test_R120_replay_and_manipulation` ✓ · Duplicate: n/a (Start-Token je Versuch, siehe LEARN-04) · Parallelität: `ConcurrencyTest::test_CON_005_parallel_starts` ✓ · Timeout: `ExamTest::test_GM_210_attempts_and_cooldown` ✓ · Partnerausfall: n/a · Retry: `ExamTest::test_R120_start_rate_limit` ✓ · Widerruf: n/a (Versuchslimit ist kein Zugang) · Recovery: ~~Lücke (REV-024: Regeländerung bei Sperrfrist)~~ → `Flow101Test::test_LEARN_05_REV_024_attempts_of_old_rule_version_count` ✓, `Flow101Test::test_LEARN_05_cooldown_survives_rule_change` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 2 von 4 mit Test-Tag; ohne Tag: SEC-015, SET-060

### LEARN-06 · Lernen (Smarttrainer, Karten, Listen)

*R0-12 §1.1:* Smarttrainer, Karteikarten, Favoriten, Fehlertraining, Wiederholungsplan · Tasks R1-11, R1-12

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-055 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-056 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-057 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-058 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-059 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-060 | `LearningListsTest::test_GM_055_060_favorites_and_collections` ✓ |
| GM-061 | `GoldenMasterGapsTest::test_GM_061_learning_answer_idempotency` ✓ |
| GM-062 | `GoldenMasterTest::test_E332_GM_082_015_062_kind_limits_at_once` ✓, `GoldenMasterTest::test_GM_062_063_flashcards` ✓, `LearningListsTest::test_GM_062_self_assessment` ✓ |
| GM-063 | `GoldenMasterTest::test_GM_062_063_flashcards` ✓, `LearningListsTest::test_GM_063_streak` ✓ |
| GM-064 | `GoldenMasterImportTest::test_GM_064_card_archived_and_restored` ✓ |
| GM-065 | `SmartTrainerTest::test_GM_065_order` ✓ |
| GM-066 | `SmartTrainerTest::test_GM_066_067_stages_and_intervals` ✓ |
| GM-067 | `SmartTrainerTest::test_GM_066_067_stages_and_intervals` ✓ |
| GM-068 | `LearningStagesTest::test_GM_068_legacy_rows_without_due_at` ✓ |
| GM-069 | `SmartTrainerTest::test_GM_069_tabs_and_recent` ✓ |
| GM-070 | `LearningListsTest::test_GM_070_071_error_training` ✓ |
| GM-071 | `LearningListsTest::test_GM_070_071_error_training` ✓ |
| GM-072 | `SmartTrainerTest::test_GM_072_scope_and_GM_004_topics` ✓ |
| GM-073 | `SmartTrainerTest::test_GM_073_rate_limit` ✓ |
| GM-074 | `GoldenMasterLearningTest::test_GM_074_targeted_practice` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `SmartTrainerTest::test_GM_066_067_stages_and_intervals` ✓ · Ablehnung: `QuestionBankTest::test_SEC_016_running_exam_locks_questions` ✓ · Duplicate: `GoldenMasterGapsTest::test_GM_061_learning_answer_idempotency` ✓ · Parallelität: `SmartTrainerTest::test_GM_069_tabs_and_recent` ✓ · Timeout: n/a · Partnerausfall: n/a · Retry: `SmartTrainerTest::test_GM_073_rate_limit` ✓ · Widerruf: `GoldenMasterImportTest::test_GM_064_card_archived_and_restored` ✓ · Recovery: `LearningStagesTest::test_GM_068_legacy_rows_without_due_at` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 5 von 8 mit Test-Tag; ohne Tag: REV-029, REV-035, SEC-018

### LEARN-07 · Fortschritt (Completion, Mastery, Kompetenz)

*R0-12 §1.1:* Completion, Mastery, Competency getrennt · Tasks R1-10

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-009 | `GoldenMasterTest::test_GM_009` ✓, `ProgressTest::test_GM_009_completion` ✓ |
| GM-066 | `SmartTrainerTest::test_GM_066_067_stages_and_intervals` ✓ |
| GM-075 | `LearningStagesTest::test_GM_075_stage_counts` ✓ |
| GM-076 | `GoldenMasterTest::test_partial_access_and_GM_086` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ProgressTest::test_competency` ✓ · Ablehnung: `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status` ✓ · Duplicate: n/a (Neuberechnung idempotent) · Parallelität: `ConcurrencyTest::test_CON_019_double_completion` ✓ · Timeout: `CertificateTest::test_CRT_015_016_verification_policy` ✓ · Partnerausfall: n/a · Retry: `ProgressTest::test_rebuild` ✓ · Widerruf: `CertificateTest::test_CRT_013_014_028_revocation` ✓ · Recovery: `ProgressTest::test_REV_010_completed_course_stays_completed` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 3 von 3 mit Test-Tag

### LEARN-08 · Zertifikat

*R0-12 §1.1:* Zertifikat ausstellen, verifizieren, korrigieren, widerrufen · Tasks R1-35, R1-44

*Dimensionen (R0-41 §2):* Happy Path: `CertificateTest::test_CRT_001_002_auto_issue_once` ✓ · Ablehnung: `CertificateTest::test_CRT_004_011_grant_and_evidence_rules` ✓ · Duplicate: `CertificateTest::test_CRT_001_002_auto_issue_once` ✓ · Parallelität: ~~Lücke (CON-037: parallele Ausstellung; Unique `evidence_rev` nur indirekt)~~ → `ConcurrencyGaps2Test::test_CON_037_parallel_issue_and_revocation_visible_at_once` ✓, `ProcessCatalogGapsTest::test_NFR_010_enrollment_and_certificate_races_keep_invariants` ✓ · Timeout: `CertificateTest::test_CRT_015_016_verification_policy` ✓ · Partnerausfall: n/a (Verifikation hängt nie an Pro, CR-5) · Retry: `CertificateTest::test_CRT_003_010_012_correction` ✓ · Widerruf: `CertificateTest::test_CRT_013_014_028_revocation` ✓ · Recovery: `CertificateTest::test_CRT_018_019_template_and_integrity` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 11 von 18 mit Test-Tag; ohne Tag: REV-045, PRIV-025, PUB-038, PUB-039, LOC-020, LOC-021, LOC-022

### LEARN-10 · Autoren (Import, Rollback, Löschen)

*R0-12 §1.1:* Kurs löschen/archivieren, Inhalte importieren, Rollback · Tasks R1-15, R1-27, R1-41

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-118 | `GoldenMasterMediaTest::test_GM_118_package_path_and_counts` ✓, `GoldenMasterTest::test_GM_118` ✓ |
| GM-119 | `GoldenMasterTest::test_GM_119` ✓ |
| GM-120 | `GoldenMasterTest::test_pkg_v2` ✓ |
| GM-121 | `ImportTest::test_import_lifecycle` ✓ |
| GM-122 | `ImportTest::test_validation` ✓ |
| GM-123 | `GoldenMasterImportTest::test_GM_123_rights_override` ✓ |
| GM-124 | `ImportBatchTest::test_BIG_037_resume_prechecks` ✓ |
| GM-125 | `GoldenMasterMediaTest::test_GM_125_steps_equal_whole_and_media_by_bytes` ✓, `ImportBatchTest::test_BIG_020_chunked_commit_and_idempotent_reimport` ✓ |
| GM-126 | `ImportBatchTest::test_BIG_030_cancel_and_discard` ✓ |
| GM-127 | `GoldenMasterImportTest::test_GM_127_bulk_release` ✓ |
| GM-128 | `GoldenMasterMediaTest::test_GM_128_media_types_and_quarantine` ✓, `GoldenMasterTest::test_GM_128_bad_media` ✓ |
| GM-129 | `GoldenMasterImportTest::test_GM_129_upload_limit_and_drop_folder` ✓ |
| GM-130 | `GoldenMasterImportTest::test_GM_130_link_import` ✓ |
| GM-131 | `PrivacyOpsTest::test_retention` ✓ |
| GM-132 | `GoldenMasterTest::test_GM_132` ✓ |
| GM-133 | `ImportTest::test_export` ✓ |
| GM-134 | `ImportBatchTest::test_cli_run_status_and_report` ✓ |
| GM-135 | `SchemaValidatorTest::test_SV_01_valid_manifest` ✓, `SchemaValidatorTest::test_SV_02_additional_const_required` ✓, `SchemaValidatorTest::test_SV_03_ref_over_files` ✓, `SchemaValidatorTest::test_SV_04_nested_ref_and_format` ✓, `SchemaValidatorTest::test_SV_05_if_then` ✓, `SchemaValidatorTest::test_SV_06_else` ✓, `SchemaValidatorTest::test_SV_07_contains` ✓, `SchemaValidatorTest::test_SV_08_unknown_keyword_aborts` ✓, `SchemaValidatorTest::test_SV_09_unresolvable_ref` ✓, `SchemaValidatorTest::test_SV_10_types_and_combinators` ✓ |
| GM-136 | `ImportBatchTest::test_BIG_023_crash_resume_and_lease` ✓, `ImportBatchTest::test_BIG_035_object_isolation_and_threshold` ✓, `ImportBatchTest::test_GM_136_defects_abort_at_half_and_resume` ✓, `ImportBatchTest::test_GM_136_pkg_large_full_volume` s, `ImportBatchTest::test_step_stays_within_budget` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `GoldenMasterMediaTest::test_GM_118_package_path_and_counts` ✓ · Ablehnung: `ImportTest::test_validation` ✓, `GoldenMasterMediaTest::test_GM_128_media_types_and_quarantine` ✓ · Duplicate: `GoldenMasterTest::test_GM_119` ✓ · Parallelität: `ImportBatchTest::test_BIG_023_crash_resume_and_lease` ✓ · Timeout: `ImportBatchTest::test_step_stays_within_budget` ✓ · Partnerausfall: `GoldenMasterImportTest::test_GM_130_link_import` ✓ · Retry: `ImportBatchTest::test_BIG_026_deadlock_retry` ✓ · Widerruf: `ImportTest::test_import_lifecycle` ✓, `CourseModelTest::test_deletion_guard` ✓ · Recovery: `ImportBatchTest::test_GM_136_defects_abort_at_half_and_resume` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 32 von 42 mit Test-Tag; ohne Tag: IMP-006, IMP-007, REV-026, REV-027, REV-041, REV-042, SUP-032, LOC-025, LOC-026, SEC-029

### ACCESS-01 · Zugang (manuell, Selbsteinschreibung, Regel)

*R0-12 §1.1:* Kostenloser, manueller, administrativer oder Einladungszugang · Tasks R1-13

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-081 | `GoldenMasterTest::test_GM_081` ✓ |
| GM-087 | `AccessTest::test_GRANT_002_003_manual` ✓ |
| GM-094 | `AccessTest::test_SEAT_001_021_create` ✓ |
| GM-098 | `AccessTest::test_SEAT_002_005_invitations` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_GRANT_002_003_manual` ✓ · Ablehnung: `AccessTest::test_GRANT_002_003_manual` ✓ · Duplicate: `AccessTest::test_GRANT_002_003_manual` ✓ · Parallelität: `GrantSourceParallelTest::test_GRANT_005_same_source_key_in_parallel` ✓ · Timeout: n/a (manueller Grant ohne Pending) · Partnerausfall: n/a (keine Quelle) · Retry: `OutboxTest::test_delivery` ✓ · Widerruf: `AccessTest::test_GRANT_007_009_final_states` ✓ · Recovery: `OpsDashboardTest::test_INT_012_014_dead_letter_repair` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 7 von 7 mit Test-Tag

### ACCESS-02 · Zugang (Quelle, Idempotenz)

*R0-12 §1.1:* Kauf-/Voucher-/Ticket-/Mitgliedschaftsgrant mit stabiler Quellreferenz · Tasks R1-13; R3-02, R3-04, R3-07

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-088 | `AccessTest::test_GRANT_004_006_source_idempotency` ✓ |
| GM-089 | `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ · Ablehnung: `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ · Duplicate: `CoreAcceptanceTest::test_CORE_03_same_callback_ten_times_gives_one_grant` ✓ · Parallelität: `GrantSourceParallelTest::test_GRANT_005_same_source_key_in_parallel` ✓ · Timeout: `AccessTest::test_GRANT_015_016_020_precedence_and_retry` ✓ · Partnerausfall: `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` ✓ · Retry: `AccessTest::test_GRANT_015_016_020_precedence_and_retry` ✓ · Widerruf: `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ · Recovery: `OutboxTest::test_reconciler_with_fake_source` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 3 von 4 mit Test-Tag; ohne Tag: GRANT-024

### ACCESS-03 · Zugang (mehrere Quellen)

*R0-12 §1.1:* Mehrere gültige Grants für denselben Kurs · Tasks R1-13

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-085 | `AccessTest::test_GRANT_010_no_access_change_with_second_source` ✓ |
| GM-092 | `GoldenMasterG3Test::test_GM_092_manual_group_and_free_rule_combined` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `GoldenMasterG3Test::test_GM_092_manual_group_and_free_rule_combined` ✓ · Ablehnung: n/a (Mehrfachgrants sind kein Fehlerfall) · Duplicate: `AccessTest::test_GRANT_004_006_source_idempotency` ✓ · Parallelität: `GrantSourceParallelTest::test_GRANT_011_revocation_and_second_source_in_parallel` ✓ · Timeout: n/a · Partnerausfall: n/a · Retry: n/a · Widerruf: `AccessTest::test_GRANT_010_no_access_change_with_second_source` ✓ · Recovery: `AccessTest::test_GRANT_012_chain_and_restack` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 2 von 2 mit Test-Tag

### ACCESS-04 · Zugang (Statusautomat, Pending-Timeout)

*R0-12 §1.1:* Grant pending → active/failed/expired/revoked · Tasks R1-13; R3-10

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-091 | `LearnerTest::test_GM_091_access_states` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_GRANT_001_transition_table` ✓ · Ablehnung: `AccessTest::test_GRANT_007_009_final_states` ✓ · Duplicate: `CoreAcceptanceTest::test_CORE_07_refund_before_late_payment_never_regrants` ✓ · Parallelität: `GrantSourceParallelTest::test_GRANT_017_cas_conflict_reevaluates_without_lost_events` ✓ · Timeout: `AccessTest::test_GRANT_015_016_020_precedence_and_retry` ✓ · Partnerausfall: `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` ✓ · Retry: `AccessTest::test_GRANT_015_016_020_precedence_and_retry` ✓ · Widerruf: `AccessTest::test_GRANT_007_009_final_states` ✓ · Recovery: `AccessTest::test_GRANT_018_atomic_transition` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 5 von 7 mit Test-Tag; ohne Tag: GRANT-022, SUP-029

### ACCESS-05 · Zugang (Ablauf, Verlängerung, Pause)

*R0-12 §1.1:* Ablauf, Verlängerung, Pause, Reaktivierung · Tasks R1-13, R1-14, R1-17, R1-25

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-084 | `AccessTest::test_GRANT_012_chain_and_restack` ✓ |
| GM-086 | `GoldenMasterTest::test_partial_access_and_GM_086` ✓ |
| GM-089 | `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_GRANT_012_chain_and_restack` ✓ · Ablehnung: `AccessTest::test_GRANT_007_009_final_states` ✓ · Duplicate: ~~Lücke (doppelte Verlängerung; GRANT-013 ist der Scope-Fall, siehe §4.2)~~ → `ConcurrencyGaps2Test::test_ACCESS_05_duplicate_renewal_extends_once` ✓ · Parallelität: `GrantSourceParallelTest::test_CON_013_expiry_cron_and_extension_in_parallel` ✓ · Timeout: `AccessTest::test_GRANT_007_009_final_states` ✓ · Partnerausfall: n/a · Retry: n/a (Ablauf per Cron, idempotent) · Widerruf: `AccessTest::test_group_link_full_rotation_and_status` ✓ · Recovery: `AccessTest::test_GRANT_007_009_final_states` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 8 von 9 mit Test-Tag; ohne Tag: I18N-009

### ACCESS-06 · Zugang (Refund, Historie bleibt)

*R0-12 §1.1:* Rückerstattung nach Kursbeginn oder nach Zertifikat · Tasks R1-13, R1-25, R1-27; R3-03

*Dimensionen (R0-41 §2):* Happy Path: `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status` ✓ · Ablehnung: `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status` ✓ · Duplicate: `OutboxTest::test_reconciler_with_fake_source` ✓ · Parallelität: `GrantSourceParallelTest::test_CON_010_paid_and_refund_in_parallel` ✓ · Timeout: R3 (Refund-Fristen beim Shop) · Partnerausfall: R3 · Retry: `CoreAcceptanceTest::test_CORE_07_refund_before_late_payment_never_regrants` ✓ · Widerruf: `ExamTest::test_GRANT_027_revoked_during_exam` ✓ · Recovery: `AccessTest::test_GRANT_012_chain_and_restack` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 11 von 12 mit Test-Tag; ohne Tag: GRANT-023

### ACCESS-07 · Zugang (Plätze reduzieren, Bundle)

*R0-12 §1.1:* Paket/Bündel, mehrere Plätze, Teilwiderruf · Tasks R1-13, R1-04; R3-03

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-101 | `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓ |
| GM-198 | `PolicyTest::test_bundle_grants_access_to_contained_courses` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓ · Ablehnung: `AccessTest::test_SEAT_009_010_remove_and_reduce` ✓ · Duplicate: `GrantSourceParallelTest::test_CON_004_reduction_parallel_to_joins` ✓ · Parallelität: `ConcurrencyTest::test_CON_001_002_last_seat` ✓ · Timeout: `AccessTest::test_SEAT_007_015_expiry_and_address_binding` ✓ · Partnerausfall: R3 (Teilrefund Woo, SEAT-020) · Retry: n/a · Widerruf: `CoreAcceptanceTest::test_CORE_05_partial_refund_revokes_only_that_line` ✓ · Recovery: `GroupAuditTest::test_D11_reinstate_ended_group` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 4 von 5 mit Test-Tag; ohne Tag: SEAT-020

### ACCESS-08 · Zugang (Content-Gate, Dateien)

*R0-12 §1.1:* Gesperrter Kurs, eingeschränkte Lektion, geschützte Downloads; Prüfung bei jedem Zugriff · Tasks R1-14, R1-37

| GM | Tests (`@group` bzw. Methodenname) |
|---|---|
| GM-015 | `ContentGateTest::test_protected_files` ✓, `GoldenMasterTest::test_E332_GM_082_015_062_kind_limits_at_once` ✓, `GoldenMasterTest::test_GM_015_downloads` ✓ |
| GM-107 | `ContentGateTest::test_protected_pages` ✓ |
| GM-108 | `ContentGateTest::test_protected_pages` ✓ |
| GM-109 | `ContentGateTest::test_protected_pages` ✓ |
| GM-110 | `ContentGateTest::test_protected_pages` ✓ |
| GM-111 | `ContentGateTest::test_protected_files` ✓ |
| GM-112 | `ContentGateTest::test_protected_files` ✓ |
| GM-113 | `GoldenMasterG3Test::test_GM_113_move_legacy_folder_with_fallback` ✓ |
| GM-114 | `GoldenMasterG3Test::test_GM_114_private_folder_outside_web_root` ✓ |
| GM-115 | `GoldenMasterG3Test::test_GM_115_http_self_test` ✓ |
| GM-116 | `CompatibilityTest::test_KOMP_03x_page_cache_signals` ✓ |

*Dimensionen (R0-41 §2):* Happy Path: `ContentGateTest::test_protected_pages` ✓ · Ablehnung: `LessonViewTest::test_locked_lesson_403_and_unknown_404` ✓, `PolicyTest::test_RBAC_012_module_of_other_course_is_not_found` ✓ · Duplicate: n/a (lesend) · Parallelität: `CacheTest::test_CON_028_user_scope` ✓ · Timeout: `ContentGateTest::test_drip` ✓ · Partnerausfall: n/a · Retry: n/a · Widerruf: `ExamTest::test_GRANT_027_revoked_during_exam` ✓ · Recovery: `GoldenMasterG3Test::test_GM_113_move_legacy_folder_with_fallback` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 32 von 45 mit Test-Tag; ohne Tag: MED-006, MED-007, MED-008, MED-009, MED-012, MED-013, CON-031, CON-032, CON-033, CON-035, SEC-032, SEC-033, LOC-010

### ACCESS-09 · Zugang (Quelle fällt aus)

*R0-12 §1.1:* Quelle/Partner deaktiviert oder inkompatibel; kein stiller Massenwiderruf · Tasks R1-13, R1-43; R3-10; R3-06

*Dimensionen (R0-41 §2):* Happy Path: `OpsDashboardTest::test_CT_09_integration_status` ✓ · Ablehnung: n/a (kein schreibender Partneraufruf in R1) · Duplicate: `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` ✓ · Parallelität: R3 · Timeout: R3 (Partner-Timeout) · Partnerausfall: `OutboxTest::test_reconciler_with_fake_source` ✓ · Retry: R3 · Widerruf: `GoldenMasterG3Test::test_GM_089_grant_api_rules` ✓ · Recovery: `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` ✓

*Weitere Katalogfälle (R0-12 §1.1, nicht Paritätsmatrix):* 4 von 5 mit Test-Tag; ohne Tag: RBAC-048

## 3. Lücken der Dimensionsmatrix (R0-41 §4.2) – Stand 09.12.2026

R0-41 §4.2 führte für die 25 Abläufe sechs offene Zellen (Stand `a76a5b9`). Alle sind jetzt mit einem bestandenen Test belegt:

| Fall | Dimension | Lücke laut R0-41 | geschlossen durch | Herkunft |
|---|---|---|---|---|
| ID-02 | Recovery | Claim nach Konto- oder Adresswechsel | `Flow101Test::test_ID_02_claim_after_address_change_recovery` (Einladung an alte Adresse nach Adresswechsel abgelehnt, ändert nichts; neue Einladung an neue Adresse wirkt; späterer Adresswechsel lässt Platz und Grant unverändert, ID-008; übertragbare Einladung bleibt annehmbar, ID-007). Die in der Zelle genannten Katalogfälle ID-003/ID-004 belegen `ProcessCatalogGapsTest::test_ID_003_preview_with_valid_token_changes_nothing` und `::test_ID_004_claim_without_nonce_or_by_get_changes_nothing` | neu (FLOW-101) bzw. vorhanden |
| ID-05 | Duplicate | doppelter Löschantrag | `Flow101Test::test_ID_05_duplicate_erasure_request_creates_one_request` (zweiter Antrag: `resent`, eine Anfrage, ein Audit-Eintrag), `ProcessCatalogGapsTest::test_OPS_01_eraser_twice_is_idempotent` (zweiter Eraser-Lauf ändert nichts) | neu bzw. vorhanden |
| ID-05 | Parallelität | Löschung während Join/Grant-Änderung (ID-014) | `ProcessCatalogGapsTest::test_ID_014_account_deletion_parallel_to_join`, `ConcurrencyGaps2Test::test_CON_014_account_deletion_parallel_to_join_and_grant` | vorhanden |
| LEARN-05 | Recovery | Regeländerung während Sperrfrist (REV-024) | `Flow101Test::test_LEARN_05_REV_024_attempts_of_old_rule_version_count`, `::test_LEARN_05_cooldown_survives_rule_change` – **deckten einen Fehler auf, behoben (§4)** | neu |
| LEARN-08 | Parallelität | parallele Ausstellung (CON-037) | `ConcurrencyGaps2Test::test_CON_037_parallel_issue_and_revocation_visible_at_once`, `ProcessCatalogGapsTest::test_NFR_010_enrollment_and_certificate_races_keep_invariants` | vorhanden |
| ACCESS-05 | Duplicate | doppelte Verlängerung | `ConcurrencyGaps2Test::test_ACCESS_05_duplicate_renewal_extends_once` | vorhanden |

Die übrigen §4.2-Zeilen (OPS-01, OPS-02) gehören nicht zu FLOW-101.

## 4. Befund: Versuchslimit und Sperrfrist begannen mit jeder Regelversion neu (behoben)

**Spezifikation:** R0-23 RV-17 (MUSS) und E-107: „Der Versuchszähler (`max_attempts`, Cooldown) zählt standardmäßig je Prüfung über alle Versionen“; REV-024: neue Regelversion, Lernender hatte 3 von `max_attempts = 3` mit alter Version → Start abgelehnt (`ccap_exam_attempts_exhausted`). Begründung in RV-17: „sonst ließe sich ein Versuchslimit durch Regeländerung umgehen“.

**Ist (vor der Korrektur):** `ExamSessions::assert_attempts_left()` zählte Versuche und den letzten nicht bestandenen Versuch nur mit `rule_id = <aktuelle Regel>`. Jede neue Regelversion ist eine eigene Zeile in `ccap_exam_rule` (die vorige wird `retired`), also begann das Limit nach jedem Veröffentlichen wieder bei null, und eine laufende Sperrfrist fiel weg. `R1-27-nachweis.md` führt REV-024 mit `ExamTest::test_GM_210_attempts_and_cooldown`; dieser Test prüft aber nur eine Version.

**Korrektur (minimal):** beide Abfragen zählen jetzt über alle Regelversionen der Kursprüfung (`rule_id IN (SELECT id FROM ccap_exam_rule WHERE course_id = <Kurs der Regel>)`). Je Kurs ist höchstens eine Regel veröffentlicht (`ExamRules::publish()` setzt alle anderen auf `retired`), die Versionen eines Kurses sind also genau die Versionen dieser Prüfung. Ausnahmen nach E-108/E-137 (`withdrawn`, `support_void`) gelten unverändert. Datei `src/Exam/ExamSessions.php` (`assert_attempts_left`).

**Angepasste Tests:** zwei Bestandstests legten in einem Kurs mehrere Regelversionen an und verließen sich auf den Neubeginn: `ExamTest::test_GM_210_attempts_and_cooldown` (erster Versuch jetzt bestanden, damit seine Sperrfrist nicht in die nächste Version reicht) und `ExamTest::test_E147_feedback_visibility` (`max_attempts` 2 statt 1, weil der Versuch der Vorversion mitzählt). Beide prüfen weiter dasselbe.

**Doku:** `docs/API-CHANGELOG.md` (changed vor Release), `docs/user/autoren.md` (Prüfungsregeln).

**Offen (fehlende Funktion):** die in E-107 vorgesehene Option „Versuchszähler zurücksetzen“ beim Veröffentlichen einer neuen Regelversion (mit Audit; R0-23 Δ-23-2 `reset_attempts`) gibt es nicht. Ohne sie gilt immer der Standard von E-107. Neue Aufgabe **FLOW-101a**.

## 5. Weitere Katalogfälle ohne zuordenbaren Test

Neben den GM-Zeilen nennt R0-12 §1.1 je Ablauf weitere Katalog-Testfälle (RBAC, SEAT, GRANT, SEC, PUB, IMP, MED, LOC, MS …). Sie gehören nicht zur Paritätsmatrix, ihre Zuordnung führt R0-41 §4.1. Gezählt mit derselben Regel wie `gm-coverage.php` (ID als `@group` oder im Methodennamen) tragen 235 von 360 Nennungen einen Test; die Nennungen ohne Tag stehen je Ablauf in §2 („ohne Tag“). Ein großer Teil sind Sammelbereiche, die unter anderen Codes getestet sind (z. B. PUB-001…052 aus R0-22, deren Erwartungen als VAL-Regeln der Veröffentlichungsprüfung getestet sind, oder IMP-001…032 aus R0-10, deren Import-Tests kein IMP-Tag tragen). Eine Einzelzuordnung oder begründete Ausnahme je ID steht aus. Neue Aufgabe **FLOW-101b**.

## 6. Testläufe

| Lauf | Ergebnis |
|---|---|
| Integration (Einzelsite), Basis `8a1d8a1` vor der Änderung, `ccap_test_d` | OK, 1127 Tests, 3 übersprungen |
| Integration (Einzelsite) mit Korrektur und `Flow101Test`, `ccap_test_d` | OK, 1131 Tests, 30286 Assertions, 3 übersprungen |
| Integration (Multisite) mit Korrektur, `ccap_test_d` | 1150 Tests, 3 übersprungen; 2 Fehlschläge in `GoldenMasterLearningTest` (GM-010, GM-074: Lernpfad, nicht Prüfung; gemeinsamer Upload-Ordner der parallelen Worktrees), Datei einzeln wiederholt: OK (5 Tests) |
| Unit | OK, 310 Tests |
| `Flow101Test` vor der Korrektur | 2 Fehlschläge (REV-024, Sperrfrist), damit ist der Befund §4 belegt |

Alle in §1–§3 genannten PHPUnit-Tests liegen in diesen Läufen und sind bestanden; ausgenommen sind nur die mit `?` markierten Playwright-Skripte (`tools/qa/e2e`), die hier nicht laufen (GM-050 hat zusätzlich die PHP-Tests `ExamTest::test_GM_038_offline_answers_over_rest` und `ExamTest::test_R120_offline_buffer_and_tabs`).

## 7. Ergebnis und offene Punkte

- **Verknüpft:** alle 24 R1-Abläufe (ohne LEARN-09/R2) sind mit ihren Paritätszeilen (104 verschiedene GM-IDs), ihren Owner-Komponenten und ihren führenden und Dimensionstests verknüpft; jede GM-Zeile hat einen bestandenen Test oder eine freigegebene Ausnahme (GM-077 R2/E-05, GM-045 teilweise/E-333).
- **Abgenommen mit Einschränkung:** LEARN-05 erfüllt E-107 nur im Standardfall; die Option „Versuchszähler zurücksetzen“ fehlt (FLOW-101a). Die Katalogfälle ohne Test-Tag (§5) sind nicht einzeln zugeordnet (FLOW-101b).
- **Frage an die Inhaberin (FLOW-101a):** Soll „Versuchszähler zurücksetzen“ noch in R1 (Free) kommen, wie E-107 es vorsieht, oder genügt bis auf Weiteres der Standard „Versuche alter Versionen zählen“? Falls ja: für alle Lernenden des Kurses oder nur für solche ohne laufenden/bestandenen Versuch?
- **Frage an die Inhaberin (FLOW-101b):** Zählt die Einzelzuordnung der Katalogfälle (R0-41 §4.1) zur Abnahme von FLOW-101, oder reicht die Abnahme über Paritätsmatrix und Dimensionsmatrix?

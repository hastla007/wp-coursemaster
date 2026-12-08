# Messkonzept und OPS-Matrix (TODO Z. 723, SEAM-109, FLOW-203)

**Stand:** 07.12.2026 (Claude, Paket P3 „Ops, Metriken, Journeys“)
**Bezug:** Konzept Kap. 23.3 (lokale, datensparsame Messung), Kap. 28.6 (keine erfundenen Zielerreichungen); `docs/r0/R0-14-nichtfunktionale-ziele.md` (Schwellen – nach Inhaberentscheidung 11 vom 07.12.2026 **verbindlich** für R3-09); `docs/r0/R0-26-ux-abnahme-nutzertests.md` §7 (Baselines aus den Nutzertests); `docs/r0/R0-13-support-betrieb.md` §2 (Systemstatus); `docs/r0/R0-41-prozesskatalog-matrix.md` §2.5 (OPS-Fälle); Entscheidungen E-840…E-849 (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „P3“).
**Abgrenzung:** Es gibt **keine Telemetrie**. Alle Zahlen werden auf der Site selbst aus den eigenen Tabellen berechnet und verlassen sie nicht. Zeitmessungen unter Last (NFR-001 ff.) bleiben ein Release-Gate auf R-M (E-60, E-192); hier steht nur, was lokal, in der CI und im Produkt gemessen wird.

## 1. Grundsätze

1. **Lokal und lesend.** Kennzahlen im Produkt (`Ops\Metrics`) lesen nur eigene Tabellen, schreiben keine Zeile, keine Option und keinen Audit-Eintrag und senden nichts (geprüft in `OpsMetricsTest::test_SEAM_109_read_only_rights_cli_and_site_health`).
2. **Billig.** Höchstens 8 Abfragen je Auswertung, unabhängig von der Datenmenge; große Tabellen nur über den Primärschlüssel (neueste N Zeilen) oder einen Index, nie `type = ALL` (R0-14 §1.1 Scanregel; `PerformanceTest::test_SEAM_109_metrics_query_budget_and_scan_rule`, gemessen: 5 Abfragen leer, 7 bei 12 000 Grants, 20 ms lokal).
3. **Schwellen aus R0-14.** Jede Warnschwelle nennt ihre Quelle in R0-14 bzw. dem Beschluss, aus dem sie abgeleitet ist (§3). Wo R0-14 keine Zahl hat, steht „Baseline, keine Schwelle“.
4. **Keine erfundenen Werte.** Was noch nicht gemessen ist, steht als „nicht gemessen“ mit dem Ort, an dem es gemessen wird (Kap. 28.6, R0-26 §7).
5. **Nur IDs.** Ausgaben enthalten UIDs (`grant:<uid>`), keine Namen, Adressen oder Nutzer-IDs.

## 2. Kennzahlen, Messort und Baselines (TODO Z. 723)

| Nr. | Kennzahl | Messort | Baseline (Stand 07.12.2026) | Schwelle | Quelle der Schwelle |
|---|---|---|---|---|---|
| K-01 | Zeit bis zur Kursveröffentlichung | Labor: `tools/qa/e2e/author-productivity.sh` (Flows F1–F3, Median aus 3 Läufen); Menschen: R1-29 UX-013/UX-090 | F1 Vorlage → Revision 1: **16,6 s**, F2 Kursänderung als neue Revision: **12,6 s**, R1-Neuaufbau 78,6 s (`docs/r2/R2-07-nachweis.md` §2, Maschinenzeit ohne Denkzeit). Mit Personen: nicht gemessen (R1-29) | Regression: 1,5 × Median (`author-productivity-thresholds.json`); Personen: Median ≤ 90 min (E-166) | R2-07 §5, E-166 |
| K-02 | Kursabschluss / Abschlussquote | Produkt: `ccap_course_progress` (abgeschlossen je Kurs, Lernende mit Zugang); E2E: `journey-learner` (Abschluss → Nachweis) | Labor: E2E-Abschluss 1/1 je Lauf (`live-smoke`, `journey-learner`). Quote mit Personen: nicht gemessen (R1-29 LE-GES) | Baseline, keine Schwelle | R0-26 §7 |
| K-03 | Prüfungsfehler | Produkt: H-30 (`broken`-Sitzungen), M-06; E2E: Abgabe inkl. Reload/Offline (`exam-room.js`, `journey-learner`) | 0 `broken` in allen E2E-Läufen; Fehlerquote bei Abgabe mit Personen: nicht gemessen (UX-026/UX-032) | `broken` > 0 → Warnung (H-30); L2-Fehlerquote < 0,1 % | R0-13 H-30, R0-14 NFR-005 |
| K-04 | Job-Wiederherstellung | Produkt: M-03 (Retry-Erfolg), H-28 (Rückstand), Dead-Letter-Reparatur; CI: `PerformanceTest::test_NFR_009_outbox_backlog` | 2 000 Ereignisse in begrenzten Läufen abgebaut, jeder Lauf < 20 s (R1-22); Retry-Erfolg im Produkt: ab Installation | dauerhaft gescheitert ≤ 0,1 %; Rückstand ≤ 60 min | R0-14 L1, NFR-009 |
| K-05 | Supportlast | Produkt: M-05 (manuelle Reparaturaktionen im Audit, 7 Tage); Menschen: H1/H2 je Aufgabe (R1-29) | ab Installation; mit Personen: nicht gemessen | Baseline, keine Schwelle | R0-26 §7, E-845 |
| K-06 | Konversion (Free → Pro) | **nicht im Kern**: keine Telemetrie, keine Kaufdaten im Free-Plugin (Kap. 23.3) | nicht gemessen | – | Kap. 28.6; Inhaberin (Pro/Lizenzserver) |
| K-07 | Zeit bis Zugang | Produkt: M-01 | ab Installation | p95 ≤ 60 min | R0-14 NFR-009/L4, E-841 |
| K-08 | Verwaiste Pending-Grants | Produkt: M-02 (zusätzlich H-29 ab 24 h) | ab Installation | 0 älter als 24 h + Cron-Warnzeit | E-201, R0-14 RB-01, E-842 |
| K-09 | Doppelte Seiteneffekte | Produkt: M-04; CI: Race-Tests (CON-, GRANT-, SEAT-) | 0 in allen Race-Läufen der CI | 0 | R0-14 NFR-010, E-844 |
| K-10 | End-to-End-Erfolgsquote | Produkt: M-06; E2E: `journey-learner`, `journey-trainer` | E2E 2/2 Journeys grün (07.12.2026, §5) | gescheitert ≤ 0,1 % | R0-14 L1, E-843 |

### 2.1 Kennzahlen im Produkt (SEAM-109)

`Ops\Metrics` (Site-Health-Test `course_captain_metrics`, WP-CLI `wp course-captain metrics [--format=json]`, Exit 0 = ok, 2 = Warnung; Lesen nur mit `ccap_view_system_status` bzw. als CLI):

| ID | Schlüssel | Berechnung | Stichprobe | Warnung |
|---|---|---|---|---|
| M-01 | `time_to_access` | Sekunden von `paid_at` (sonst Anlage des Grants) bis zum ersten Ereignis `to_status = active`; p50/p95/max | neueste 500 Grants, davon die der letzten 7 Tage | p95 > 3 600 s |
| M-02 | `orphaned_pending` | `pending_confirmation` älter als 24 h (E-201) + Cron-Warnzeit (Einstellung, Standard 3 h) | alle (Index `status_until`) | ab 1 |
| M-03 | `retry` | wiederholt, nach Wiederholung zugestellt, `dead`; Retry-Erfolg = zugestellt nach Retry / (das + `dead`); Ausfallquote = `dead` / (zugestellt + `dead`) | neueste 1 000 Zustellungen | Ausfallquote > 0,1 % |
| M-04 | `duplicates` | zweiter lebender Grant (pending, suspended, aktiv und nicht abgelaufen) derselben Quellzeile (`source_type`, `source_id`, `source_line`, Kurs, Modul) | neueste 2 000 Grants, Gegenstück über Index `grant_source` | ab 1 |
| M-05 | `support` | Audit-Aktionen manueller Reparatur (Retry, Verwerfen, erneut senden, Cache leeren, Import fortsetzen/verwerfen …) | 7 Tage (Index `action`/`created_at`) | keine (Baseline) |
| M-06 | `e2e_success` | Anteil der abgeschlossenen Grants des Fensters, die Zugang erreicht haben; `failed` zählt als Fehlschlag | wie M-01 | Fehlschläge > 0,1 % |

Supportfälle im engeren Sinn (Tickets) kennt der Kern nicht; M-05 ist die Näherung (E-845). Kleine Stichproben schlagen bei der 0,1-%-Schwelle schon mit einem einzelnen Fehlschlag an; das ist gewollt (ein dauerhaft gescheitertes Ereignis ist immer einen Blick wert).

## 3. Verbindliche Schwellen aus R0-14 (Inhaberentscheidung 11)

`OpsMatrixTest::test_FLOW_203_r0_14_thresholds_are_binding` liest diese Tabelle und vergleicht jeden Wert mit der Code-Konstante.

| Nr. | Schwelle (R0-14) | Wert | Code |
|---|---|---|---|
| T-01 | RB-01/NFR-013: Warnung nach 3 h ohne Wartungslauf | 10800 | `CourseCaptain\Ops\Monitor::CRON_STALE` |
| T-02 | NFR-009/L4: Rückstand innerhalb von 60 min abgebaut (Warnung H-28) | 3600 | `CourseCaptain\Ops\OpsStatus::BACKLOG_STALE` |
| T-03 | RB-04: Deadlock höchstens 3× wiederholen | 3 | `CourseCaptain\Storage\Database::DEADLOCK_RETRIES` |
| T-04 | RB-04/D-14-03: `innodb_lock_wait_timeout` interaktiv 5 s | 5 | `CourseCaptain\Storage\Database::INTERACTIVE_LOCK_WAIT` |
| T-05 | RB-02: Zeitbudget je Schritt ≤ 20 s (Import) | 20 | `CourseCaptain\Import\ImportRunner::MAX_SECONDS` |
| T-06 | RB-02: Zeitbudget je Cron-Lauf ≤ 20 s (Mails) | 20 | `CourseCaptain\Notification\NotificationService::TIME_BUDGET` |
| T-07 | RB-02: verwaiste Sperre nach 600 s übernehmbar | 600 | `CourseCaptain\Import\ImportRunner::STALE_SECONDS` |
| T-08 | RB-04/D-14-03: Named Lock interaktiv höchstens 2 s (Gruppen) | 2 | `CourseCaptain\Access\GroupService::LOCK_WAIT` |
| T-09 | L1/NFR-005: Fehlerquote < 0,1 % | 0.001 | `CourseCaptain\Ops\Metrics::FAILURE_RATE_WARN` |
| T-10 | NFR-009 → Zeit bis Zugang p95 ≤ 60 min (E-841) | 3600 | `CourseCaptain\Ops\Metrics::ACCESS_P95_WARN` |
| T-11 | E-201: Pending-Timeout 24 h | 86400 | `CourseCaptain\Ops\Metrics::PENDING_TIMEOUT` |
| T-12 | §1.1: Abfragebudget der Kennzahlen (E-840) | 8 | `CourseCaptain\Ops\Metrics::QUERY_BUDGET` |

Die Abfragebudgets OP-01…OP-07 prüft `PerformanceTest` mit eigenen Konstanten (`BUDGET`, `CEILING`, Abweichungen E-388).

### 3.1 Offene Abweichungen von R0-14

Der Test verlangt, dass genau diese Abweichungen bestehen: Eine neue Abweichung oder eine behobene (dann Zeile löschen) macht ihn rot.

| Nr. | Schwelle | Ist | Code | Status |
|---|---|---|---|---|
| A-01 | RB-04/D-14-03: Named Lock interaktiv ≤ 2 s | 10 | `CourseCaptain\Exam\ExamSessions::START_LOCK_WAIT` | offen seit R1-42 A-5 (R0-08 §6.5 nennt 10 s); Frage an die Inhaberin (E-847) |
| A-02 | RB-04/D-14-03: Named Lock interaktiv ≤ 2 s | 10 | `CourseCaptain\Access\SelfEnrollment::LOCK_WAIT` | offen; Einschreibecode gehört nicht zu P3 (E-847) |

## 4. OPS-Matrix (FLOW-203)

Je Fall `OPS-01…10` (R0-41 §1) und Spalte mindestens ein Test, der genau das prüft, oder `n/a` mit Begründung. „Connector“ heißt: mit registriertem und freigeschaltetem Connector (Fake-Connector bzw. Referenzquelle), „Standalone“: nur Free, ohne Partner. `OpsMatrixTest::test_FLOW_203_matrix_is_complete_and_every_test_exists` prüft, dass jede Zelle gefüllt ist und jeder genannte Test existiert.

| Fall | Standalone | Connector | Deaktivierung | Upgrade | Sicherheit | Datenschutz | Last | Recovery |
|---|---|---|---|---|---|---|---|---|
| OPS-01 | `PrivacyOpsTest::test_GM_172_export_and_erase` | `IntegrationGateTest::test_IGT_007_privacy_export_and_erasure_with_two_sources` | n/a (ohne aktives Plugin keine Export-/Löschhandler; Daten bleiben: `UninstallTest::test_REC_018_default_uninstall_keeps_data`) | `PersonalColumnScanTest::test_PRIV_001_every_person_column_is_registered` (jede neue Personenspalte registriert) | `PolicyTest::test_RBAC_077_080_085_086_089_import_export_privacy` | `GmOpsPrivacyFaqTest::test_GM_175_async_export` | `GmOpsPrivacyFaqTest::test_GM_162_audit_retention_in_batches` | `RecoveryTest::test_PRIV_010_erasure_then_restore_is_detected` |
| OPS-02 | `ApiContractTest::test_CT_02_03_anonymous_and_error_format` | `ConnectorContractTest::test_CONN_010_diagnostics_and_rights` | `HardeningTest::test_PSD_045_kill_switch_and_unlock` | `SchemaTest::test_GM_149_writes_get_503_while_migration_is_due` | `SettingsSecurityAuditTest::test_SET_CC_P4_admin_post_actions_need_nonce_and_right` | `HardeningTest::test_PSD_056_data_minimisation` | `ApiContractTest::test_rate_limit_problem` | `HardeningTest::test_PSD_044_fail_closed` |
| OPS-03 | `OutboxTest::test_reconciler_with_fake_source`, `OpsMetricsTest::test_SEAM_109_duplicate_side_effects` | `ConnectorContractTest::test_CONN_006_out_of_order_commands` | `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates` | `UpgradeCompatibilityTest::test_UPG_004_deactivate_reactivate_with_pending_outbox_and_inbox` | `ConnectorContractTest::test_CONN_005_duplicate_and_invalid_commands` | `ConnectorRecoveryTest::test_MON_003_failed_event_view_has_metadata_only` | `GrantSourceParallelTest::test_CON_018_same_idempotency_key_in_parallel` | `RecoveryTest::test_REC_016_restore_of_older_database_never_resends` |
| OPS-04 | `ConcurrencyTest::test_CON_001_002_last_seat` | `GrantSourceParallelTest::test_CON_010_paid_and_refund_in_parallel` | n/a (Sperren sind verbindungs- bzw. lease-gebunden; keine überdauert eine Deaktivierung: `UpgradeProbeTest::test_upgrade_with_pending_outbox_and_orphaned_locks`) | `MigrationResumeTest::test_MIG_001_parallel_triggers_migrate_exactly_once` | `GrantSourceParallelTest::test_SEAT_006_lock_busy_and_lock_unavailable` | n/a (Sperr- und Lease-Namen enthalten nur IDs, keine Personendaten) | `ConcurrencyTest::test_CON_043_deadlock_retries_and_busy` | `ConcurrencyTest::test_CON_040_real_deadlock_retried` |
| OPS-05 | `OutboxBackoffLadderTest::test_recovery_delivers_once` | `ConnectorRecoveryTest::test_MON_004_retry` | `ConnectorRecoveryTest::test_MON_006_pause_and_resume` | `MigrationResumeTest::test_MIG_025_background_jobs_pause_in_w1` | `ConnectorRecoveryTest::test_MON_008_admin_post_rights_and_nonces` | `ConnectorRecoveryTest::test_MON_011_cli_and_diagnostics_without_leak` | `PerformanceTest::test_NFR_009_outbox_backlog` | `OpsDashboardTest::test_INT_012_014_dead_letter_repair`, `OpsMetricsTest::test_SEAM_109_retry_rate` |
| OPS-06 | `OpsDashboardTest::test_SUP_024_checks_with_ids`, `OpsMetricsTest::test_SEAM_109_read_only_rights_cli_and_site_health` | `IntegrationDiagnosticsTest::test_DIA_004_support_export_content`, `OpsMatrixTest::test_FLOW_203_ops_surfaces_with_connector_on_and_off` | `OpsMatrixTest::test_FLOW_203_ops_surfaces_with_connector_on_and_off` | `DowngradeE90Test::test_E90_002_refusal_names_schema_newer` | `OpsDashboardTest::test_SUP_001_006_roles` | `OpsDashboardTest::test_SUP_017_021_redacted_diagnostics` | `PerformanceTest::test_SEAM_109_metrics_query_budget_and_scan_rule` | `GoldenMasterG3Test::test_GM_117_read_only_restore_check` |
| OPS-07 | `SchemaTest::test_GM_163_activation_creates_complete_schema` | `UpgradeCompatibilityTest::test_UPG_001_release_path_keeps_data` | `LifecycleTest::test_GM_158_activation_deactivation_reactivation` | `UpgradeProbeTest::test_REC_023_upgrade_from_previous_release_keeps_data`, `DowngradeE90Test::test_E90_001_one_minor_expand_only_runs_normally` | `UninstallTest::test_REC_019_confirmed_deletion_removes_only_manifest_names` | `SettingsSecurityAuditTest::test_SET_CC_P4_uninstall_removes_new_data` | `MigrationResumeTest::test_MIG_009_time_budget_splits_backfill_over_runs` | `RollbackRestoreTest::test_REC_009_rollback_with_contract_step_needs_restore`, `RollbackRestoreTest::test_REC_017_partial_restore_of_a_course_via_package`, `MigrationResumeTest::test_MIG_021_restore_of_mid_migration_snapshot_continues` |
| OPS-08 | `NotificationTest::test_NTF_001_008_one_mail_per_event_and_replay` | `OpsMatrixTest::test_FLOW_203_OPS_08_connector_grant_mails_once` | `NotificationTest::test_NTF_006_016_017_outbound_modes` | `NotificationTest::test_NTF_034_templates` | `NotificationTest::test_NTF_021_022_023_content` | `NotificationTest::test_NTF_030_032_privacy_and_retention` | `NotificationTest::test_NTF_026_batches` | `RecoveryTest::test_REC_002_new_domain_holds_mails_until_moved_is_confirmed` |
| OPS-09 | `PerformanceTest::test_OP_01_my_learning_constancy` | `GrantSourceParallelTest::test_GRANT_005_same_source_key_in_parallel` | n/a (Last kennt keinen Abschaltzustand; Abschalten unter Last: `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates`) | `MigrationResumeTest::test_MIG_009_time_budget_splits_backfill_over_runs` | `SmartTrainerTest::test_GM_073_rate_limit` | n/a (Lastpfade schreiben keine zusätzlichen Personendaten) | `PerformanceTest::test_OP_05_06_07_exam_constancy`, `ImportBatchTest::test_step_stays_within_budget` | `ImportBatchTest::test_BIG_023_crash_resume_and_lease` |
| OPS-10 | `LifecycleTest::test_LIC_008_activation_creates_no_license_state` | `IntegrationGateTest::test_IGT_001_standalone_free_learning_path` | `IntegrationGateTest::test_IGT_004_both_deactivated_or_incompatible` | `UpgradeProbeTest::test_REC_018_deactivate_uninstall_reinstall_keeps_everything` | `FreeGuardTest::test_LIC_001_source_tree_is_clean` | `OpsMatrixTest::test_FLOW_203_OPS_10_ops_surfaces_send_nothing` | n/a (keine Partner- oder Lizenzlast im Free-Betrieb) | `CertificateTest::test_CORE_10_pro_licence_end_keeps_free_learning_history_and_verification` |

**Grenzen der Matrix.** Die Connector-Spalte läuft gegen Fake- und Referenzquellen des Kerns; echte Partner-Plugins (Woo, Voucher, Partner-Connectoren in captain-pro) gehören zu FLOW-201/202 und R3-09 (Inhaberentscheidung 1). Die Last-Spalte prüft Abfragebudgets, Konstanz und Rückstände (R-CI); Zeitbudgets unter L1–L4 brauchen R-M (E-192, R1-22 A-1).

## 5. Kundenreisen (FLOW-205) und Läufe

Spezifikation: `docs/r3/FLOW-205-journeys.md`. Läufe am 07.12.2026 (Chromium, axe-core 4.10.2 über `AXE_PATH`):

| Lauf | Ergebnis |
|---|---|
| `tools/qa/e2e/journey-learner.sh` | OK: J-L01…J-L07, 13 Seiten ohne axe-Befund, 1 Mail (Wiederholung 0), M-02/M-04 `ok` (FLOW-205 §5) |
| `tools/qa/e2e/journey-trainer.sh` | OK: J-T01…J-T06, 10 Seiten ohne axe-Befund, 1 Mail, Status/Kennzahlen ohne Fehler (FLOW-205 §5) |

## 6. Was offen bleibt

- Zeitmessung L1–L4 und NFR-001/004/005/006/008 auf R-M (E-192; R1-22 A-1) – unverändert offen.
- Baselines mit Personen (K-01…K-05) aus R1-29 – wartet auf die Nutzertests (E-341).
- Konversion (K-06) – kein Kern-Thema; Entscheidung der Inhaberin, ob und wie Pro sie misst.
- Abweichungen A-01/A-02 (§3.1) – Frage an die Inhaberin (E-847).

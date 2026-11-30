# R3-06 · R3.3 – Gemeinsames Integrations-Gate – Nachweis (Free-Kern, Teilstand)

**Stand:** 30.11.2026 · **Branch:** `local/r306` (auf PR #13: R3-01, R3-10…R3-13, R3-16, R3-17, R3-19, E-90)
**DoD (TODO R3-06):** Standalone-Free, beide Adapter, Upgrade/Deactivate/Retry, Privacy, Suite UX grün.
**Umfang:** Inhaberentscheidung 30.11.2026 – die echten Connectoren WooCommerce und Voucher Captain liegen nur in `hastla007/captain-pro` (`addons/course-captain-pro`, Schlüssel `course.commerce`); der Free-Kern enthält keinen Pro-Code. Dieser Nachweis deckt den **Kern-Teil** des Gates: was der Kern mit neutralen Partner-Doubles garantieren muss, die Zuordnung jedes Gate-Kriteriums zu Tests und die dabei gefundenen Kernfehler. **Das Gate selbst ist nicht abgehakt**: es fehlen der Pro-Teil (echter Shop, kombinierte Woo-Bestellung mit echtem Voucher, Lizenzserver offline – parallel in captain-pro) und die Freigabe der Inhaberin (E-686).
**Voraussetzungen:** R3-03, R3-05 (Kern-Teile erledigt, Pro-Teile in captain-pro).
**Quellen:** Konzept Kap. 32.1–32.3 (Nr. 4 „R3.3 Gemeinsame Abnahme“ und Go/No-Go), Kap. 34.3/34.4 (ACCESS-09, COMMERCE-07), Kap. 35.2–35.5; TODO R3-FIRST-105…107; R0-09 §2/§7, R0-16, R0-17 §5.2, R0-31 RT-13/RT-27, R0-34, R0-39, R0-40 §1.1/§1.2/§6 (FIN-INV-06, FIN-027, FIN-055); ENTSCHEIDUNGEN §7 („Voucher allein“), E-31, E-305, E-504, E-541…E-545, E-620, E-660…E-663; Nachweise `docs/r3/R3-01…R3-20-nachweis.md`. Neue Festlegungen **E-680…E-688** (`docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-06“). Clean Room (E-01).

## 1. Ergebnis in einem Satz

Jedes Kriterium des gemeinsamen Gates, das der Kern selbst erfüllen muss, ist einem grünen Test zugeordnet; neun neue Integrationstests (`IntegrationGateTest` IGT-001…IGT-009) schließen die Lücken „Free ganz ohne Partner bis zum Zertifikat“, „Shop allein / Voucher allein / beide“, „kombinierte Bestellung ohne Doppel-Grant“, „beide deaktiviert oder inkompatibel“, „Refund nach Kursbeginn über den Connector-Vertrag“, „Backup-Restore mit Reconcile“, „Export/Löschung mit zwei Quellen“ und „Status pending/active/expired/revoked/failed für Lernende und Betreiber“ und „Platzgruppe einer Bestellposition über den Vertrag lesen“ – dabei wurden zwei Kernfehler gefunden und behoben: die Löschung ließ den Personenbezug `user:<id>` in Outbox-Ereignissen stehen (F-1, E-683), und Betreiber sahen beendete und fehlgeschlagene Zugänge eines Lernenden nirgends in der Oberfläche (F-2, E-684).

## 2. Gate-Matrix (Kriterium → Test → Status)

Status: **abgedeckt** = grüner Test im Kern; **Pro** = Teil liegt in captain-pro; **n/a Kern** = der Kern hat dafür keinen Code (mit Grund). „neu“ = in diesem Branch hinzugekommen. Tests ohne Pfad liegen unter `tests/integration/`.

### 2.1 R3-FIRST-105 und Konzept 32.3 Nr. 4

| Nr. | Kriterium | Test (Datei::Methode) | Status | Hinweis |
|---|---|---|---|---|
| G-01 | Free bleibt ohne beide vollständig nutzbar | **neu** `IntegrationGateTest::test_IGT_001_standalone_free_learning_path`; `ContractCompatibilityTest::test_CC_004_addon_absent_older_newer` (FG-05); `CertificateTest::test_CORE_10_pro_licence_end_keeps_free_learning_history_and_verification`; `LifecycleTest::test_LIC_007_no_updater_hooks`, `::test_LIC_008_activation_creates_no_license_state`; `CodeRedeemTest::test_CRD_001_route_only_with_a_redeemer`; `RedeemUxFlowTest::test_RUX_001_screen_only_with_an_enabled_redeemer` | abgedeckt | IGT-001: Selbst- und manuelle Einschreibung, Lektionen, Prüfung, automatisches Zertifikat, Verifikation; kein Connector, keine Integrationszeile, keine Connector-Zustellung, keine Inbox-Zeile, kein ausgehender Request, keine Einlöseroute, nur Katalogeinträge `not_installed`, Systemstatus ohne `fail` |
| G-02 | WooCommerce allein | **neu** `IntegrationGateTest::test_IGT_002_shop_alone_voucher_alone_and_both` (Teil „Shop allein“); `FinancialEventsContractTest::test_fixture` FX-05…FX-09; `CoreAcceptanceTest::test_CORE_03_same_callback_ten_times_gives_one_grant`, `::test_CORE_05_partial_refund_revokes_only_that_line`, `::test_CORE_07_refund_before_late_payment_never_regrants`; `SourceSeatGroupsTest` SSG-001…006 | abgedeckt (Kern) · **Pro** | Kern mit Profil `order` (neutrale Nachbildung von E-466); echter Shop (HPOS/Classic, Blocks/Classic, Gastkonto) in captain-pro |
| G-03 | Voucher allein (soweit vertraglich möglich) | **neu** IGT-002 (Teil „Voucher allein“, kein Shop-Connector registriert); FX-01…FX-03; `CodeRedeemTest` CRD-001…CRD-007; `RedeemUxFlowTest` RUX-001…RUX-009 | abgedeckt (Kern) · **Pro** | ENTSCHEIDUNGEN §7 ließ „Voucher allein“ entfallen, weil Voucher damals WooCommerce voraussetzte; mit E-31/E-305/E-504 gibt es den direkten Kurskanal (R-52) ohne Shop – der Kern prüft ihn deshalb (E-680). Ob der echte Voucher Captain ohne WooCommerce läuft, prüft captain-pro |
| G-04 | Beide gemeinsam | **neu** IGT-002 (Teil „beide“); FX-04; `AccessTest::test_GRANT_010_no_access_change_with_second_source`; `GrantSourceParallelTest::test_GRANT_011_revocation_and_second_source_in_parallel` | abgedeckt | zwei unabhängige Grants (FIN-055), ein Zugang, ein Eintrag in „Mein Lernen“, ein `access.changed`; Void lässt den Zugang über den Shop-Grant, ohne „beendet“-Hinweis; Refund beendet ihn genau einmal |
| G-05 | Doppel-Grant bei kombinierter Bestellung verhindern | **neu** `IntegrationGateTest::test_IGT_003_combined_order_without_double_grant`; FX-09; `FinancialEventsContractTest::test_FES_001_interleaved_same_key`, `::test_FES_003_parallel_duplicate_purchase_events` (CI mit pcntl); CORE-03 | abgedeckt (Kern) · **Pro** | Woo-Bestellung teils mit Gutschein bezahlt: Gutschein-Einlösung ohne Kursziel → kein Grant; Bestellposition einzige Quelle (FIN-INV-06, E-681); Webhook-Sturm beider Partner, Wiederholung desselben Schlüssels, Batch- und Einzel-Reconcile → 1 Grant, 1 `grant.created`, 1 `access.changed`; Vollrefund → 1 `grant.revoked`, Freigabe des Guthabens ändert im Kern nichts (FIN-027). Echte kombinierte Bestellung (VRC-006 gegen den echten Woo-Connector) in captain-pro |
| G-06 | Beide deaktiviert | **neu** `IntegrationGateTest::test_IGT_004_both_deactivated_or_incompatible` (a, c, d, e); `CoreAcceptanceTest::test_CORE_12_source_off_and_back_without_mass_revocation_or_duplicates`; `SourceDisabledPolicyTest::test_ACCESS_09_policy_keep_changes_nothing`, `::test_ACCESS_09_policy_keep_and_flag_marks_for_review`, `::test_ACCESS_09_final_grants_are_not_flagged`; `ContractCompatibilityTest::test_CC_003_partner_update_deactivation_and_removal`, `::test_CC_005_addon_deactivated_with_open_deliveries`; `ConnectorCompatibilityTest::test_EVC_005_disabled_partners` | abgedeckt | kein stiller Massenwiderruf (ACCESS-09, Z-6): Grants, Grant-Ereignisse, offene Zustellungen unverändert; Status sichtbar (`inactive/plugin_inactive` je Partner); Betreiber-Opt-out überspringt Zustellungen, widerruft nie; ein ohne Daten neu installierter Partner widerruft nichts, `keep_and_flag` markiert (E-682) |
| G-07 | Version inkompatibel | **neu** IGT-004 (b); `FinancialEventsContractTest::test_FES_004_partner_version_handshake`, FX-12; `ConnectorContractTest::test_CONN_002_incompatible_contract_is_disabled_with_diagnostic`; `ContractCompatibilityTest::test_CC_001_handshake_matrix`, `::test_CC_002_connector_update_needing_newer_core_pauses_deliveries`; `ConnectorCompatibilityTest::test_EVC_007_version_handshake_matrix` | abgedeckt | beide Partner zugleich `active_incompatible/version_too_low` (E-660): Befehl `ccap_incompatible_contract` ohne Wirkung, Zustellungen gehalten, Grants unverändert |
| G-08 | Upgrade | `UpgradeCompatibilityTest::test_UPG_001_release_path_keeps_data`, `::test_UPG_002_skipped_release_every_trigger`, `::test_UPG_004_deactivate_reactivate_with_pending_outbox_and_inbox`, `::test_UPG_005_newer_schema_without_e90_cover_is_never_touched`, `::test_UPG_006_wordpress_floor_and_current_line`; `UpgradeProbeTest::test_REC_023_upgrade_from_previous_release_keeps_data`, `::test_upgrade_with_pending_outbox_and_orphaned_locks`, `::test_REC_018_deactivate_uninstall_reinstall_keeps_everything`; `ConnectorContractTest::test_CONN_013_migration_from_schema_1_1_0`; `DowngradeE90Test` E90-001…003 | abgedeckt (wiederverwendet) | UPG-001 enthält Connector-Grants, Zustellungen und Inbox-Zeilen über 1.0.0 → 1.1.0 → 1.2.0; kein neuer Test nötig (E-686). Upgrade alter Release-ZIPs: R3-09 |
| G-09 | Backup-Restore | **neu** `IntegrationGateTest::test_IGT_006_backup_restore_then_reconcile`; `UpgradeCompatibilityTest::test_UPG_003_restore_older_backup_then_upgrade`; `RecoveryTest::test_REC_016_restore_of_older_database_never_resends`, `::test_PRIV_010_erasure_then_restore_is_detected`; `BackupCheckH3Test::test_backup_check_every_area_ok_warn_fail_read_only` | abgedeckt | IGT-006: Connector-Zustand (Grants, Grant-Ereignisse, Inbox, Outbox, Zustellungen) auf einen älteren Stand zurückgespielt; alte Befehle → `duplicate`; Reconcile je Connector stellt den Partnerzustand mit genau einem Übergang je Grant her, zweiter Lauf und späte Wiederholung ohne Wirkung. Grenze: nach dem Backup **neu** entstandene Quellobjekte kennt der Batch-Reconcile nicht – Reconcile je Referenz oder Partner-Backfill (E-685) |
| G-10 | Lizenzserver offline | `CertificateTest::test_CORE_10_pro_licence_end_keeps_free_learning_history_and_verification`; `LifecycleTest::test_LIC_007_no_updater_hooks`, `::test_LIC_008_activation_creates_no_license_state`; IGT-001 (kein ausgehender Request) | n/a Kern · **Pro** | der Kern hat keinen Lizenzclient (R0-39, E-93) und sendet keine Requests; Lizenzserver offline (FIN-043) in captain-pro |
| G-11 | Refund nach Kursbeginn | **neu** `IntegrationGateTest::test_IGT_005_refund_after_course_start_keeps_history`; `CertificateTest::test_CORE_06_refund_after_certificate_keeps_history_and_status`; `RedeemUxFlowTest::test_RUX_006_refund_revoke_and_reactivation`; FX-07 | abgedeckt | IGT-005 über `source.sync`: Grant `revoked/order_refunded`, ein `grant.revoked`, ein `access.changed`; Fortschritt, Versuch und Zertifikat byte-gleich, Verifikation `valid`, Hinweis „wegen Erstattung beendet“; Refund zurückgenommen → Revision 2 `refund_reversed`, Lernende machen weiter, kein zweites Zertifikat |

### 2.2 R3-FIRST-106 – Sicherheits-, Datenschutz-, Kompatibilitäts-, Upgrade-, Backup- und Recovery-Gates

| Nr. | Gate | Test | Status | Hinweis |
|---|---|---|---|---|
| G-12 | Sicherheit (Rechte, Nonce, IDOR, Befehlsprüfung) | `ConnectorContractTest::test_CONN_005_duplicate_and_invalid_commands`, `::test_CONN_010_diagnostics_and_rights`, `::test_CONN_011_course_uid_and_learner_required`; `ConnectorRecoveryTest::test_MON_008_admin_post_rights_and_nonces`; `ProviderStatusTest::test_PST_002_permissions`; `FlowHandoverTest::test_FLW_011_rights_cli_admin`; `CodeRedeemTest::test_CRD_002_login_and_idempotency_key`, `::test_CRD_005_rate_limit_is_fail_closed`, `::test_CRD_006_rights` | abgedeckt | unverändert grün; neue Admin-Listen (F-2) prüfen VIEW_LEARNER je Zeile |
| G-13 | Datenschutz | **neu** `IntegrationGateTest::test_IGT_007_privacy_export_and_erasure_with_two_sources`; `PurchaseSourceRegistryTest::test_eraser_pseudonymises_registered_connector_source`; `PrivacyOpsTest::test_GM_172_export_and_erase`; `ProviderStatusTest::test_PST_003_no_cross_plugin_access_and_no_personal_data`; `ConnectorRecoveryTest::test_MON_011_cli_and_diagnostics_without_leak`; FX-01…FX-13 (kein Geldschlüssel in Envelopes/Inbox) | abgedeckt (nach F-1) | Export: jeder Grant mit Quelltyp und Quellreferenz (E-688, Adressen in Referenzen maskiert), ohne Geld; Löschung: laufende Kauf-Grants `account_deleted`, pseudonymisiert (RT-13); kein `user:<id>`, keine Adresse, kein Name in Inbox/Outbox/Zustellungen; Partner erhalten das Ende ohne Personenbezug |
| G-14 | Kompatibilität | `ContractCompatibilityTest` CC-001…CC-007; `ConnectorCompatibilityTest` EVC-001…EVC-008; FES-004; `tests/unit/ContractBumpMatrixTest.php`, `tests/unit/EventContractTest.php` | abgedeckt | – |
| G-15 | Upgrade, Backup, Recovery | G-08, G-09; `ConnectorRecoveryTest` MON-001…MON-012; FX-13 | abgedeckt | Betreiberpfad: Retry/Verwerfen/Pause/Reconcile/Replay (R3-10, R3-12) |

### 2.3 R3-FIRST-107 – Admin-Diagnose, Lernendenstatus, Support- und Wiederanlaufpfade

| Nr. | Kriterium | Test | Status | Hinweis |
|---|---|---|---|---|
| G-16 | Lernendenstatus `pending/active/expired/revoked/failed` | **neu** `IntegrationGateTest::test_IGT_008_status_matrix_learner_and_admin`; `RedeemUxFlowTest::test_RUX_004_redeem_pending_then_active`, `::test_RUX_005_dispute_suspend_and_resume`, `::test_RUX_006_refund_revoke_and_reactivation`, `::test_RUX_008_windows_failed_and_isolation` | abgedeckt | IGT-008: je Kurs Zugangszustand (Kursraum und „Mein Lernen“: `pending`, `active`, `expired`, `not_granted`, `not_granted`) und Hinweis (`pending`, `confirmed`, keiner, `revoked_cancelled`, `failed`) |
| G-17 | Admin-Diagnose | **neu** IGT-008 (Zugangsliste, „Beendete oder fehlgeschlagene Zugänge“, „Zugangsverlauf“ – F-2); `OpsDashboardTest::test_SUP_024_checks_with_ids` (H-29), `::test_CT_09_integration_status`; `ConnectorRecoveryTest::test_MON_003_failed_event_view_has_metadata_only`, `::test_MON_009_detail_page`; `ProviderStatusTest::test_PST_001_provider_record`, `::test_PST_005_admin_view` | abgedeckt (nach F-2) | Zugangsliste: „wartet auf Bestätigung“, „aktiv“, „abgelaufen“; beendete/fehlgeschlagene Zugänge mit Grundcode (`voucher_voided`, `pending_timeout`) und Link zur Person; H-29 nennt den fehlgeschlagenen Grant |
| G-18 | Support- und Wiederanlaufpfade | **neu** IGT-008 (später bestätigte Einlösung → Reconcile der Referenz → aktiv, H-29 `ok`), IGT-006; `ConnectorRecoveryTest::test_MON_004_retry`, `::test_MON_007_reconcile`; FX-13; `CodeRedeemTest::test_CRD_007_reconciler_target_failed` | abgedeckt | – |

### 2.4 Go/No-Go (Konzept 32.3)

| Bedingung | Belege | Status |
|---|---|---|
| Kein doppelter Kurszugang aufgrund derselben Quelloperation | IGT-002, IGT-003, CORE-03, FES-001, FES-003, FX-09 | Kern erfüllt · echter Shop: Pro |
| Kein verlorener Kauf-/Einlösezustand | IGT-006, FX-03, FX-13, CRD-007, CC-005 | Kern erfüllt (Grenze E-685) |
| Nachvollziehbarer Refund/Widerruf | IGT-005, IGT-008 (Grund sichtbar), CORE-05, FX-05, FX-07 | Kern erfüllt |
| Keine Löschung historischer Lernnachweise | IGT-005, CORE-06, CORE-10 | Kern erfüllt |
| Sichere Identitätszuordnung | `CoreAcceptanceTest::test_CORE_01_foreign_address_without_claim_creates_nothing`, FX-09 (anderer Nutzer → Konflikt), CONN-011 | Kern erfüllt · Gastkauf: Pro |
| Kein direkter Fremdtabellenzugriff | `tests/unit/FinancialInvariantsTest.php` FIN-050, `tests/guards/free-guard.php`, PST-003 | Kern erfüllt |
| Dokumentierter Betreiber-Recovery-Pfad | `docs/r3/R3-10-nachweis.md`, `docs/API.md` (Monitoring und Support-Recovery), IGT-006, IGT-008 | Kern erfüllt |
| Bestandene End-to-End-Tests | dieser Nachweis (Kern) | **offen:** E2E mit echten Connectoren in captain-pro |

## 3. Neue Tests (`@group R3-06`, `tests/integration/IntegrationGateTest.php`)

Partner sind `FinancialPartner`-Doubles unter den Katalog-IDs `woocommerce` (Profil `order`, Quelle `fin_order`) und `voucher-captain` (Profil `voucher`, Quelle `fin_voucher`); sie sprechen nur über den Connector-Vertrag v1. Lernkurs mit Modul, zwei Lektionen, drei Fragen, Prüfungsregel 2/3, automatische Zertifikate.

| Test | Anker | Inhalt |
|---|---|---|
| IGT-001 `standalone_free_learning_path` | Kap. 32.3 Nr. 4, W12, FG-05 | siehe G-01 |
| IGT-002 `shop_alone_voucher_alone_and_both` | R3-FIRST-105, FIN-055, CORE-04, GRANT-010, COMMERCE-07 | siehe G-02…G-04 |
| IGT-003 `combined_order_without_double_grant` | Kap. 32.2 Doppelquellen-Schutz, FIN-INV-06, FIN-027 | siehe G-05 |
| IGT-004 `both_deactivated_or_incompatible` | ACCESS-09, Z-6, E-620, E-660, CT-08/CT-09 | siehe G-06, G-07 |
| IGT-005 `refund_after_course_start_keeps_history` | Kap. 32.3 Nr. 4, CORE-06, FIN-024 | siehe G-11 |
| IGT-006 `backup_restore_then_reconcile` | R0-16, REC-016, IA-05/E-543 | siehe G-09 |
| IGT-007 `privacy_export_and_erasure_with_two_sources` | R0-17 §5.2, RT-13, RT-27, DK-07, DK-12 | siehe G-13; schlug vor F-1 fehl |
| IGT-008 `status_matrix_learner_and_admin` | R3-FIRST-107, R0-34, E-601, H-29 | siehe G-16…G-18; schlug vor F-2 fehl |
| IGT-009 `source_group_lookup_through_the_query` | E-687, captain-pro PR #55 | Platzgruppe einer Bestellposition (2 × 5 Plätze) über die Abfrage `grants` → `groups[]` (UID, Zeile, Status, Plätze, belegt, Besitzer-Ref, Revision, Ziele); nach Teilerstattung frisch 5 Plätze; anderer Connector, Präfix- und unbekannte Referenz, `manual` → nichts |

## 4. Gefundene Kernfehler

| Nr. | Fehler | Wirkung | Behebung | Test |
|---|---|---|---|---|
| F-1 | `PrivacyService::erase_user()` ließ Outbox-Ereignisse der gelöschten Person unverändert: Spalte `user_ref` und das gespeicherte Envelope trugen weiter `user:<id>` (R0-17 §5.2 und R0-31 RT-27 verlangen „Payloads mit Nutzer-UID neutralisieren“). | Bis zur Aufbewahrungsgrenze (90 Tage) blieb der Personenbezug in Systemdaten; offene Zustellungen – auch die `account_deleted`-Widerrufe der Löschung selbst – lieferten die Nutzer-ID der gelöschten Person an Connectoren aus. Mit nur einer Quelle und internen Abonnenten in R1 nicht aufgefallen. | In der Löschtransaktion `user_ref = NULL` in Spalte und Envelope (`neutralise_outbox()`); Ereignisse und Zustellungen bleiben, Partner ordnen über `object_id` (Grant-UID) zu; Inbox speichert keinen Personenbezug (geprüft). E-683, API-Changelog | IGT-007 |
| F-2 | Betreiber sahen beendete (`revoked`) und fehlgeschlagene (`failed`) Zugänge eines Lernenden in keiner Oberfläche: die Zugangsliste zeigt nur laufende Zustände, die Detailseite nur Fortschritt; Widerrufe aus `source.sync` schreiben kein Audit, nur Grant-Ereignisse. Allein H-29 nannte fehlgeschlagene Grants als UID. | Der Supportfall „gekauft/eingelöst, aber kein Zugang“ war ohne Datenbankzugriff nicht zu klären (R3-FIRST-107). | Kursseite der Lernenden-Verwaltung: Abschnitt „Beendete oder fehlgeschlagene Zugänge“ (neueste 20, mit Grundcode, Quelle, Zeit und Link zur Person); Detailseite: „Zugangsverlauf“ aller Grants der Person im Kurs; Status „beendet“/„fehlgeschlagen“; nur Grundcodes, keine Freitexte; Recht VIEW_LEARNER je Zeile. E-684; 5 neue Texte (du/Sie) | IGT-008 |

Geprüft und **kein** Fehler: zweite Quelle für denselben Kurs ändert den Zugang nicht und erzeugt kein zweites `access.changed`; „Mein Lernen“ führt den Kurs einmal; Void neben Shop-Grant zeigt keinen „beendet“-Hinweis (Konsistenzregel E-601); Opt-out widerruft nie; ein leerer Partner widerruft nichts; Restore + Reconcile ohne Doppelübergang; Refund nach Zertifikat ohne Zertifikatsaktion; Hinweise aus dem Pro-Teil (captain-pro PR #55) umgesetzt: Lesezugriff auf quellgebundene Gruppen über den Vertrag statt direkt auf `ccap_group` (E-687) und Quellreferenz im Datenschutz-Export (E-688).

## 5. Festlegungen (E-680…E-686)

Kurzfassung, Wortlaut in `docs/r0/ENTSCHEIDUNGEN.md`, Abschnitt „R3-06“: E-680 Kern-Abnahme mit neutralen Doubles, „Voucher allein“ über den direkten Kurskanal; E-681 kombinierte Bestellung – Bestellposition ist die einzige Quelle, Kern garantiert Eindeutigkeit je Quelle; E-682 „beide deaktiviert“ ändert keine Grants, Status über den Katalog; E-683 Outbox-Neutralisierung bei Löschung (F-1); E-684 Betreiberansichten für beendete/fehlgeschlagene Zugänge (F-2); E-685 Restore-Pfad und seine Grenze; E-686 Gate bleibt offen (Pro-Teil, Inhaberfreigabe), Upgrade/Lizenz aus vorhandenen Tests; E-687 Gruppen-Lesezugriff `groups[]` in der Abfrage `grants` (Merkmal `connectors.source_groups.v1`); E-688 `source_id` im Export `cc-grants`, Adressen maskiert.

## 6. Dateien

| Datei | Änderung |
|---|---|
| `tests/integration/IntegrationGateTest.php` | **neu**: IGT-001…IGT-009 |
| `src/Privacy/PrivacyService.php` | `neutralise_outbox()` in der Löschtransaktion (F-1); `source_id` im Export, `mask_reference()` (E-688) |
| `src/Access/GroupService.php`, `src/Connector/QueryService.php`, `src/Contract/Api.php` | `find_by_source()`/`find_by_reference()`, `groups[]` in der Abfrage `grants`, Merkmal `connectors.source_groups.v1` (E-687) |
| `src/Admin/LearnersScreen.php` | `ended_list()`, `access_history()`, gemeinsame Zellen, Status „beendet“/„fehlgeschlagen“ (F-2) |
| `docs/API.md`, `docs/API-CHANGELOG.md`, `docs/r0/ENTSCHEIDUNGEN.md`, `docs/r0/R0-12-tests-gates-backlog.md`, `docs/r0/R0-17-threat-model-dsfa.md` §5.2, `TODO-WETTBEWERBSANALYSE.md` | Vertrag/Changelog (F-1, E-687, E-688), E-680…E-688, Traceability COMMERCE-07/ACCESS-09, Exportzeile Grants, Teilstand R3-06 |
| `languages/*` | `.pot` neu, 5 neue Texte in `de_DE` und `de_DE_formal`, `.mo` neu |

**Schema:** unverändert **1.2.0**. **Keine neuen Hooks oder Routen**; neues Vertragsmerkmal `connectors.source_groups.v1` (additiv). **Kein neues `FOR UPDATE`.**

## 7. Offen (nicht Kern) und Übergabe an captain-pro

| Thema | Wo |
|---|---|
| Echter WooCommerce allein (HPOS/Classic, Blocks/Classic, Gastkonto, Bestellstatus), echte kombinierte Bestellung mit Voucher als Zahlung (VRC-006 gegen den echten Woo-Connector), Voucher Captain ohne WooCommerce, Lizenzserver offline (FIN-043) | captain-pro (`course.commerce`), parallel |
| Fremde Doppel-Zuordnung (beide Partner melden dieselbe Position mit Kursziel) kann der Kern nicht erkennen – Pflicht des Partner-Mappings (FIN-INV-06, E-681) | captain-pro |
| Partner-Backfill nach Restore für nach dem Backup entstandene Objekte (E-685) | captain-pro (Backfill R3-02) |
| FES-003 (Mehrprozess) lokal ohne pcntl übersprungen | CI-Zeile mit pcntl |
| Freigabe des Gates | Inhaberin (E-686) |

## Läufe

Lauf 30.11.2026 im Worktree `local/r306`, Datenbanken `ccap_test_r306` / `ccap_test_r306_ms` (PHP 8.5):

Integration **917 / 53 331**, grün, 63 übersprungen (Multisite-/Gruppenausschlüsse wie bisher, FES-003 ohne pcntl; 14:46 min; neu `IntegrationGateTest` 9 Tests) · Multisite: `IntegrationGateTest`, `PrivacyOpsTest`, `PurchaseSourceRegistryTest`, `RecoveryMultisiteTest`, `MultisiteTest` 29 Tests grün · Unit **288 / 3 867** grün (2 übersprungen, vorbestehend) · phpcs 0 · PHPStan 0 (`--memory-limit=2G`) · Free-Guard 0 Befunde (302 Dateien) · Textdomain-Lint 0 · `check-address` 0 Befunde (du/Sie) · `.pot` neu (3 492 msgids), 5 neue Texte in `de_DE` und `de_DE_formal` übersetzt, 0 unübersetzt/fuzzy, `.mo` neu · Schema unverändert **1.2.0** · keine neuen Hooks/Routen · kein neues `FOR UPDATE`. Gegenprobe: IGT-007 und IGT-008 schlugen vor den Korrekturen F-1/F-2 fehl (Outbox `user:<id>` 15 Zeilen; Abschnitt „Ended or failed accesses“ fehlte).

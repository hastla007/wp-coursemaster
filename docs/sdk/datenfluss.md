# Datenfluss: Zugänge, Ereignisse, Outbox und Connectoren

**Stand:** 09.12.2026 · **Geprüft gegen:** `src/Access/{GrantService,GrantReconciler,GroupService}.php`, `src/Connector/{ConnectorRegistry,ConnectorClient,CommandProcessor,QueryService,FlowOwnership}.php`, `src/Event/{Outbox,OutboxDispatcher,AuditLog}.php`, `src/Ops/ConnectorRecovery.php`, `src/Kernel/{Plugin,CronHooks}.php`, Tabellen aus `src/Storage/Schema.php`.
Zurück zur [SDK-Anleitung](README.md). Normative Beschreibung: [`docs/API.md`](../API.md) §4.

Die Diagramme sind Mermaid (GitHub und die meisten Markdown-Ansichten zeigen sie als Bild). Tabellennamen ohne WordPress-Präfix.

## 1. Überblick

```mermaid
flowchart LR
    subgraph Quellen["Zugangsquellen"]
        M["Manuell<br/>(Learners, Begründung)"]
        G["Gruppenplatz<br/>(Einladung, Gruppenlink)"]
        F["Freie Einschreibung"]
        C["Quell-Connector<br/>(grant_source)"]
    end

    subgraph Kern["Course Captain (Free-Kern)"]
        CP["CommandProcessor<br/>Idempotenz, Reihenfolge"]
        GS["GrantService<br/>Zustandsautomat"]
        GR["GrantReconciler<br/>Soll/Ist-Abgleich"]
        OB["Outbox::record()"]
        OD["OutboxDispatcher<br/>Lease, Backoff, Dead-Letter"]
        AU["AuditLog<br/>Hash-Kette"]
    end

    subgraph Tabellen["Tabellen"]
        T1[("ccap_grant<br/>ccap_grant_event")]
        T2[("ccap_inbox_event<br/>ccap_source_map")]
        T3[("ccap_outbox_event<br/>ccap_outbox_delivery")]
        T4[("ccap_integration")]
    end

    subgraph Abnehmer["Abonnenten"]
        I1["intern: cache,<br/>notification, certificates"]
        I2["connector:&lt;id&gt;<br/>(event_subscriber)"]
    end

    M --> GS
    G --> GS
    F --> GS
    C -- "ConnectorClient::command()" --> CP
    CP --> T2
    CP --> GS
    GR --> GS
    GS --> T1
    GS --> OB
    GS --> AU
    OB --> T3
    OD -- "liest" --> T3
    OD --> I1
    OD -- "nur freigegeben,<br/>Datenklassen erlaubt" --> I2
    T4 -. "Freigabe, Datenklassen,<br/>letzter Erfolg/Fehler" .- OD
```

- Jede Änderung eines Zugangs läuft durch `GrantService` und schreibt eine Zeile in `ccap_grant_event` und – wenn es einen Abonnenten gibt – ein Ereignis in `ccap_outbox_event` mit einer Zustellzeile je Abonnent in `ccap_outbox_delivery`. Ohne Abonnent wird kein Ereignis gespeichert.
- Connectoren erscheinen als Abonnent `connector:<id>` nur, wenn sie registriert, kompatibel und vom Betreiber freigegeben sind, das Ereignis abonniert haben (gleicher Schema-Major) und die Datenklassen des Ereignisses freigegeben sind (`ConnectorRegistry::delivery_decision()`).
- `ccap_integration` hält je Connector Freigabe, freigegebene Datenklassen, letzten Erfolg und letzten Fehler (nie Payloads).

## 2. Eingehend: Befehl eines Quell-Connectors

```mermaid
sequenceDiagram
    autonumber
    participant P as Partner (z. B. Shop)
    participant C as Connector
    participant CC as ConnectorClient
    participant CP as CommandProcessor
    participant IB as ccap_inbox_event
    participant GS as GrantService
    participant OB as Outbox

    P->>C: Bestellung bezahlt (Partner-Hook)
    C->>CC: command(grant.create, idempotency_key, object_version)
    CC->>CP: Freigabe? Quelltyp eigener? Schema 1.x?
    alt nicht freigegeben / fremder Quelltyp / anderer Major
        CP-->>C: WP_Error (ccap_feature_unavailable / ccap_source_not_allowed / ccap_incompatible_contract)
    else Schlüssel schon verarbeitet, gleicher Inhalt
        CP->>IB: gespeichertes Ergebnis lesen
        CP-->>C: code: duplicate, replayed: true (ohne Wirkung)
    else Schlüssel bekannt, anderer Inhalt
        CP-->>C: WP_Error ccap_idempotency_conflict (409)
    else object_version älter als zuletzt verarbeitet
        CP-->>C: code: stale (ohne Wirkung)
    else neu
        CP->>IB: Schlüssel reservieren (Lease)
        CP->>GS: Grant anlegen/ändern (Akteur connector:<id>)
        GS->>OB: grant.created … (correlation_id des Befehls)
        CP->>IB: Ergebnis speichern
        CP-->>C: code: created|updated|unchanged, grant_uids[]
    end
```

## 3. Ausgehend: Zustellung an einen Connector

```mermaid
sequenceDiagram
    autonumber
    participant CR as WP-Cron (ccap_outbox_dispatch, ccap_hourly)
    participant OD as OutboxDispatcher
    participant DL as ccap_outbox_delivery
    participant R as ConnectorRegistry
    participant C as Connector (EventSubscriber)

    CR->>OD: dispatch()
    OD->>R: halted_subscribers() (pausiert, failed, Partner weg, inkompatibel)
    OD->>DL: fällige Zeilen mit Lease 60 s holen (je Objekt in Reihenfolge)
    loop je Zustellung
        alt Abonnent angehalten
            OD->>DL: bleibt pending (höchstens 30 Tage)
        else Connector abgeschaltet
            OD->>DL: skipped/disabled
        else
            OD->>R: Handler connector:<id>
            R->>C: handle(envelope) bzw. handle_delivery(envelope, DeliveryContext)
            alt Erfolg
                R->>R: record_success (letzte Annahme)
                OD->>DL: delivered
            else PermanentDeliveryError
                R->>R: record_failure (validation)
                OD->>DL: failed (kein weiterer Versuch)
            else andere Ausnahme
                R->>R: record_failure (partner_error)
                OD->>DL: pending mit next_attempt_at (1 min … 24 h), nach 8 Versuchen dead
            end
        end
    end
```

Der Connector muss auf `event_id` deduplizieren: Wiederholung, manueller Retry und Replay liefern dasselbe Ereignis erneut (`DeliveryContext::is_redelivery()`).

## 4. Abgleich und Wiederherstellung

```mermaid
flowchart TB
    OP["Betreiber<br/>Systemstatus › Integrationen<br/>oder wp course-captain integrations …"]
    REC["ConnectorRecovery"]
    OP --> REC
    REC -- "retry() / discard()" --> DL[("ccap_outbox_delivery<br/>failed|dead → pending / skipped")]
    REC -- "replay(since, types)" --> DL
    REC -- "pause() / resume()" --> HP["ConnectorHealth<br/>Option course_captain_connector_pause"]
    REC -- "reconcile(reference)" --> AD["GrantSourceAdapter::snapshot()"]
    AD --> MAP["SourceStatusMapper::desired_grants()"]
    MAP --> GR["GrantReconciler"]
    GR --> GS["GrantService"]
    GR --> GRP["GroupService::sync_source_group()"]
    GR -. "Quelle liefert nicht mehr" .-> SR["SourceReview (H-29a)"]
```

- Jede Aktion braucht `ccap_manage_integrations`; `discard()`, `replay()` und `reconcile()` zusätzlich `ccap_run_maintenance`. `discard()`, `pause()` und `replay()` verlangen eine Begründung (mindestens 10 Zeichen). Alle Aktionen schreiben ins Protokoll; die Liste fehlgeschlagener Ereignisse (`failures()`) zeigt nur Metadaten und braucht nur `ccap_view_system_status`.
- Ein unbekannter Quellstatus ergibt im Mapper `no_change`: der Abgleich ändert dann nichts. Ein beendeter Zugang wird nie erneut beendet.

## 5. Übernahme einer Kern-Mail (`flow_owner`)

```mermaid
stateDiagram-v2
    [*] --> queued: Ereignis (z. B. access.changed)
    queued --> handover_pending: Übernehmer angenommen und wirksam
    queued --> sent_native: kein wirksamer Übernehmer
    handover_pending --> handed_over: claim_flow(take)
    handover_pending --> sent_native: decline / Zustellung failed|dead|skipped / 3 600 s ohne Anspruch / Übernehmer nicht mehr wirksam
    handed_over --> [*]
    sent_native --> [*]
```

Beanspruchung und nativer Versand bewegen dieselbe Zeile in `ccap_notification` per Compare-and-Swap: genau einer handelt. Gesendete Fallback-Mails tragen `reason_code` `fallback:<grund>`.

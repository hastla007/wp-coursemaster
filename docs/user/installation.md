# Installation und erste Schritte

Geprüft gegen: `course-captain.php`, `readme.txt`, `composer.json`, `src/Kernel/{Requirements,Activator,NetworkGuard,HoldMode,SiteIdentity,Plugin,Uninstaller,UninstallManifest,CronHooks}.php`, `src/Storage/Schema.php`, `src/Admin/SetupWizard.php`, `src/Ops/{Compatibility,MigrateCommand,IdentityCommand,OpsCommand,RestoreCheck,OpsScreen}.php`, `src/Admin/Readiness.php` (Stand 08.12.2026).

## 1. Voraussetzungen

| Bereich | Mindestens (harte Grenze) | Empfohlen | Prüfung |
|---|---|---|---|
| PHP | 8.5 | 8.5 (8.6 in Erprobung) | bei Aktivierung und bei jeder Anfrage |
| WordPress | 7.0 | 7.1 (`Tested up to`) | bei Aktivierung und bei jeder Anfrage |
| Datenbank | MariaDB 10.6 oder MySQL 8.0 (darunter keine Aktivierung; bis MariaDB 12.2 / MySQL 9.6 nur mit Warnung im Systemstatus) | MariaDB 12.3+ oder MySQL 9.7+ (MINVER-1) | nur bei Aktivierung |
| Tabellen-Engine | InnoDB | – | bei Aktivierung |
| Datenbankfunktionen | `JSON_VALID`, Zeichensatz `utf8mb4` | – | bei Aktivierung |
| PHP-Erweiterung `intl` | Systemvoraussetzung (E-392) | – | **keine Aktivierungssperre**; Warnung `php_intl` im Systemstatus und im Website-Zustand („Course Captain compatibility“). Ohne `intl` werden Texte nicht nach Unicode NFC normalisiert: Prüfsummen von Zertifikaten, Fingerabdrücke von Importpaketen und Antwortvergleiche können dann von Servern mit `intl` abweichen |
| Permalinks | – | sprechende Permalinks (nicht „Einfach“) | **keine Aktivierungssperre**: Mit „Einfach“ nutzen Lernbereich, Nachweis-, Abmelde- und Dateilinks Abfrage-Adressen (`?course_captain_app=…`) statt `/lernen/…`. Die Bereitschaftsprüfung des Einrichtungsassistenten meldet das als Blocker, der Systemstatus als Warnung |

Nicht nötig: WooCommerce, andere Plugins, ein Lizenzschlüssel oder ein Konto beim Hersteller. Course Captain sendet keine Telemetrie.

Ist eine harte Grenze verletzt, bricht die Aktivierung mit einer Meldung ab, **bevor** etwas in die Datenbank geschrieben wird. Die Fehlercodes lauten `ccap_requirement_php`, `ccap_requirement_wordpress`, `ccap_requirement_database`, `ccap_requirement_innodb`, `ccap_requirement_json` und `ccap_requirement_utf8mb4`. Fällt eine Voraussetzung später weg (etwa nach einem PHP-Downgrade), lädt das Plugin nicht und zeigt im Admin einen Hinweis statt eines Fatal Errors.

## 2. Installation und Aktivierung

1. ZIP unter „Plugins › Installieren › Plugin hochladen“ hochladen oder den Ordner `course-captain` nach `wp-content/plugins/` kopieren.
2. Plugin aktivieren. Die Aktivierung läuft in dieser Reihenfolge: Netzwerkblockade, Systemprüfung, Tabellenanlage (58 Tabellen mit Präfix `<wp-präfix>ccap_`), Rollen und Rechte, stündlicher Wartungslauf (`ccap_hourly`), Neuaufbau der Permalinks beim nächsten Seitenaufruf.
3. Existiert bereits eine gleichnamige Tabelle ohne Course-Captain-Eigentumsmarke, bricht die Aktivierung ab, ohne etwas zu verändern (Schutz vor Kollisionen mit anderen Plugins).

Erneutes Aktivieren ist gefahrlos: Tabellen und Rollen werden nur ergänzt, nichts wird überschrieben.

**Einrichtungsassistent:** Nach der Aktivierung zeigt Course Captain Administratoren auf dem Dashboard, der Plugin-Seite und den eigenen Seiten den Hinweis „Start setup“. Der Assistent hat acht Schritte (jeder eine eigene Seite, funktioniert ohne JavaScript); „Save and continue“ speichert nur die Felder des Schritts, „Skip“ speichert nichts. Er lässt sich später unter Course Captain › Settings über „Open the setup assistant“ wieder öffnen. Eine automatische Weiterleitung nach der Aktivierung gibt es nicht; der Hinweis lässt sich ausblenden.

### 2.1 Datenbank-Updates

Neue Versionen bringen Schemaänderungen über einen eigenen Migrator mit Sperre mit. Solange eine Migration fällig ist, antworten **schreibende** REST-Anfragen an `course-captain/v1` mit `503 ccap_maintenance` und `Retry-After: 30`. Lesende Anfragen funktionieren weiter. Die Migration läuft über das Ereignis `ccap_migrate` von selbst. Von Hand: `wp course-captain migrate` (`--status` nur anzeigen, `--format=json`; Exit-Code 0 bei `done`, `none`, `skipped_locked`, `newer_compatible`). Noch nicht unterstützt: `--dry-run`, `--step`, `--all-sites`.

## 3. Multisite

- **Netzwerkweite Aktivierung ist blockiert** (Oberfläche, WP-CLI `--network`). Course Captain wird auf jeder Site einzeln aktiviert. Jede Site hat eigene Tabellen, Rollen und Einstellungen.
- Wurde das Plugin trotzdem netzwerkweit erzwungen (z. B. per Datenbank), startet es im **Haltemodus**: keine Cron-Handler, keine Migration, keine Erweiterungen. Netzwerk- und Site-Admins sehen einen Hinweis. Abhilfe: netzwerkweite Aktivierung aufheben und auf den gewünschten Sites einzeln aktivieren.
- **Haltemodus nach Umzug, Kopie oder Restore** (geänderte Site-Identität bzw. zurückgespielte Datenbank): Course Captain läuft weiter (Lernen, Cron), hält aber ausgehende Mails zurück, bis ein Administrator im Admin-Hinweis „gleicher Ort“, „umgezogen“ oder „Kopie“ bestätigt (oder per `wp course-captain identity confirm <same_place|moved|copy>`; Status mit `wp course-captain identity`). „Kopie“ behält den Halt dauerhaft (Staging-Kopie). Einen Restore am gleichen Ort erkennt Course Captain nur, wenn `COURSE_CAPTAIN_PRIVACY_JOURNAL_DIR` auf einen Ordner außerhalb des Backups zeigt.

## 4. Erste Schritte nach der Aktivierung

1. **Einrichtungsassistent durchgehen** (Hinweis „Start setup“); der letzte Schritt zeigt die Bereitschaftsprüfung mit Blockern und Warnungen.
2. **Permalinks prüfen** (Einstellungen › Permalinks, nicht „Einfach“). Der Lernbereich liegt unter `/lernen/`, Kurse öffentlich unter `/kurs/<slug>/` (beides in den Einstellungen änderbar).
3. **Systemstatus und Website-Zustand öffnen** (Course Captain › System status bzw. Werkzeuge › Website-Zustand). Course Captain meldet dort u. a. geschützte Ablage, Wartungslauf, Datenbank, Ereignis- und Mailzustellung, Site-Identität und Kompatibilität (siehe [troubleshooting.md](troubleshooting.md) §4).
4. **Echten System-Cron einrichten**, wenn die Site wenig Besucher hat oder `DISABLE_WP_CRON` gesetzt ist. Mails, Zertifikate, Ablauf von Zugängen und Fristen von Prüfungen hängen am Cron.
5. **Geschützte Ablage**: Auf nginx eine Regel ergänzen, die den Direktzugriff auf die Ordner `uploads/course-captain/protected-*` und `packages-*` verbietet, oder `COURSE_CAPTAIN_PRIVATE_DIR` in `wp-config.php` auf einen Ordner außerhalb des Webroots setzen. Apache wird über mitgelieferte `.htaccess`-Dateien geschützt.
6. **Mailversand prüfen**: Außerhalb von `production` (`WP_ENVIRONMENT_TYPE`) gehen Mails standardmäßig an eine Fangadresse (Modus `catch`), siehe [admin.md](admin.md) §5.
7. **Rollen zuweisen** (Benutzer › Profil): Kursmanager, Autor, Trainer, Support (siehe [admin.md](admin.md) §1).
8. **Ersten Kurs anlegen**: Course Captain › Courses › Erstellen (siehe [autoren.md](autoren.md)).

## 5. Deaktivierung

Deaktivieren entfernt nur die eigenen Cron-Ereignisse und die Rewrite-Regeln. **Daten bleiben vollständig erhalten.** Nach erneuter Aktivierung sehen Lernende denselben Stand.

## 6. Deinstallation (Löschen)

Beim Löschen über „Plugins › Löschen“ läuft `uninstall.php`:

| Was | Standard | Mit bestätigter Datenlöschung |
|---|---|---|
| Cron-Ereignisse, Transients, Rewrite-Regeln | entfernt | entfernt |
| Tabellen `ccap_*` (nur mit Eigentumsmarke) | **bleiben** | gelöscht |
| Optionen `course_captain_*` (exakte Liste, kein Platzhalter) | **bleiben** | gelöscht |
| Rollen `ccap_*`, eigene Post-Meta, User-Meta und User-Optionen | **bleiben** | gelöscht |
| Kurs-, Modul- und Lektionsbeiträge (WordPress-Beiträge, mit Revisionen) | bleiben | gelöscht (Anhänge bleiben in der Mediathek) |
| Abgabedateien und Exportdateien in der geschützten Ablage | bleiben | gelöscht |
| übrige Ordner der geschützten Ablage (z. B. Importpakete) | bleiben | **bleiben** (von Hand entfernen) |

Die Datenlöschung greift nur, wenn in den allgemeinen Einstellungen `delete_data_on_uninstall` den Wert `true` hat (Course Captain › Settings › General, Abschnitt „Removing the plugin“). Dieses Feld darf nur ein Administrator ändern; zum Einschalten muss das Bestätigungswort `LÖSCHEN` (oder `LOESCHEN`) bzw. `DELETE` eingetippt werden, die Änderung wird im Audit-Protokoll vermerkt. Ohne diese Einstellung bleiben bei einer Deinstallation **immer alle Daten** erhalten. Setzen Sie den Wert nicht per SQL oder `wp option update`.

Multisite: Die Deinstallation läuft je Site mit der Einstellung dieser Site. Netzwerkweite User-Meta wird nur entfernt, wenn **keine** Site ihre Daten behält.

Vor einer Datenlöschung immer ein Backup von Datenbank und `uploads/` anlegen. Nach einem Restore prüft `wp course-captain backup-check` (nur lesend; `--full` prüft alle Dateien) Schema, Tabellen, Fremdschlüssel, Optionen, Ablage, Importpakete, Dateien und Stichproben von Zugängen; Exit-Code 1 bei Fehler, 2 bei Warnung.

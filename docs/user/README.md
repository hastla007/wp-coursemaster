# Course Captain – Dokumentation (Entwicklungsstand 1.0.0-dev)

Diese Dokumentation beschreibt den **tatsächlichen Stand des Codes** (Stand der einzelnen Seiten jeweils im Kopf). Funktionen, die nicht gebaut sind, sind als **„nicht vorhanden“**, **„nicht umgesetzt“** oder **„geplant“** gekennzeichnet. Was dort steht, ist nicht verfügbar. Der Unit-Test `UserDocsStateTest` prüft, dass keine Seite eine erledigte Aufgabe noch als „geplant (R1-xx)“ führt.

> **Wichtig:** Course Captain ist eine Entwicklungsversion und nicht für Produktivseiten freigegeben. Einzelne Funktionen haben noch keine Oberfläche (z. B. Karteikarten-Lektionen und Favoriten im Lernbereich, feste Prüfungsvarianten im Admin); die Seiten nennen sie jeweils.

| Dokument | Für wen | Inhalt |
|---|---|---|
| [installation.md](installation.md) | Betreiber | Voraussetzungen, Aktivierung, Multisite, Deaktivierung, Deinstallation und Datenlöschung, erste Schritte |
| [admin.md](admin.md) | Administratoren, Kursmanager | Rollen und Rechte, Einstellungen, Gruppen und Plätze, Benachrichtigungen, Zertifikate, Import/Export, Website-Zustand, Protokoll |
| [autoren.md](autoren.md) | Autorinnen und Autoren | Kurse, Module, Lektionen, Activity-Typen, Fragetypen, Prüfungsregeln und Blueprints, Veröffentlichungsprüfung mit VAL-Codes |
| [lernende.md](lernende.md) | Lernende (Vorlage für Betreiber-Hilfeseiten) | Lernbereich, Quiz und Aufgaben, Notizen, Smarttrainer, Karteikarten, Favoriten, Prüfungen, Nachweise, Benachrichtigungen |
| [troubleshooting.md](troubleshooting.md) | Support, Betreiber | Fehlercodes, Runbooks, Wartungslauf und Ereigniszustellung, Caches, Rate-Limits, Forum-Regeln, Sicherheitsmeldung |
| [integrationen.md](integrationen.md) | Betreiber, Support | Betreiberhandbuch Integrationen: Zustände, Fehlerklassen und Fehlercodes, Wiederherstellung je Connector-Typ (WooCommerce, Voucher Captain, Mitgliedschaften, Suite) |
| [betrieb.md](betrieb.md) | Betreiber, Support | Betriebsrezepte für Integrationen, Leerzustände der Admin-Seiten und des Lernbereichs |
| [datenschutz.md](datenschutz.md) | Betreiber, Datenschutzbeauftragte | Datenklassen, Export und Löschung, Aufbewahrungsfristen, Speicherorte, externe Dienste |
| [entwickler.md](entwickler.md) | Entwickler, Integratoren | Einstieg mit Verweisen auf `docs/API.md`, WP-CLI-Übersicht, Lernbereichspfade, Ereignisse, Konstanten |
| [release.md](release.md) | Release-Verantwortliche | Änderungsprotokoll R1, Release-Checkliste, Release-Notes-Vorlage |

Die normative API-Referenz steht in [`docs/API.md`](../API.md) und [`docs/API-CHANGELOG.md`](../API-CHANGELOG.md), alle Einstellungen in [`docs/EINSTELLUNGEN.md`](../EINSTELLUNGEN.md). Für Connector-Autoren: [`docs/sdk/README.md`](../sdk/README.md) (SDK-Anleitung, Beispiel-Connector, Datenfluss). Was die CI prüft: [`docs/CI-MATRIX.md`](../CI-MATRIX.md). Die Übersicht in `entwickler.md` verweist dorthin.

**Begriffe:** *Grant* = Kurszugang einer Person; *Platz* (Seat) = Mitgliedschaft in einer Gruppe; *Kursrevision* = eingefrorener, veröffentlichter Stand eines Kurses; *Outbox* = interne Ereigniswarteschlange (Mails, Zertifikate, Cache); *Lernbereich* = Frontend unter `/lernen/` (Slug einstellbar).

Sprache der Oberfläche: Die Quelltexte sind Englisch. Deutsche Übersetzungen werden über translate.wordpress.org bzw. mitgelieferte Sprachdateien geladen. Bezeichnungen in dieser Dokumentation geben daher teils den englischen Originaltext an.

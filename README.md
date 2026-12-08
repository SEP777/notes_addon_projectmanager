# Notes-Addon: Projektmanagement

Projektmanagement für [Notes](https://github.com/SEP777/notes): Dashboard, Kanban-Board pro Projekt, Meilensteine, Aufgabenabhängigkeiten, Statistiken, Aktivitätsverlauf, Projektvorlagen und eine globale Aufgabenübersicht.

**Projekte und Aufgaben bleiben Notes-Notizen.** Das Addon nutzt die eingebauten Notiztypen `project` und `task` (die Zuordnung steht im Aufgabenfeld `project`) und speichert nur die Zusatzdaten in eigenen Tabellen. Es gibt keine Kopien von Aufgabeninhalten.

Benutzer-Anleitung: [`resources/handbook/projektmanagement.md`](resources/handbook/projektmanagement.md) (erscheint in der Notes-Anleitung).

## Installation

Auf dem Server als Nutzer `notes`:

```bash
sudo -u notes git clone https://github.com/SEP777/notes_addon_projectmanager.git /var/www/notes/addons/projektmanagement
```

Der Ordnername muss `projektmanagement` sein (= `id` im Manifest). Danach unter **System** aktualisieren (baut die Oberfläche neu), unter **System → Erweiterungen** einschalten (dabei laufen die Migrationen) und unter **Einstellungen → Erweiterungen** für das eigene Konto.

## Aufbau

| Bereich | Datei |
| --- | --- |
| Manifest (Schnittstelle `^1.0`) | `addon.json` |
| Provider: Seitenleiste, Palette, Sprache, Startseite, Ereignisse, Export, Anleitung | `src/ProjektmanagementAddon.php` |
| Laden und Kennzahlen (Fortschritt, überfällig, blockiert, Statistiken, Zyklusprüfung) | `src/Workspace.php` |
| Seiten und Aktionen | `src/Http/Controller.php`, `routes/web.php` |
| Verlauf aus `NoteSaved`/`NoteDeleted`, Aufräumen beim Löschen | `src/Listeners.php` |
| Vorlagen (eingebaut und eigene) | `src/Templates.php` |
| Export/Import-Block | `src/Transfer.php` |
| Claude-Werkzeug `list-projects` (nur lesend) | `src/Tools/ListProjects.php` |
| Modelle | `src/Models/*` |
| Migration | `database/migrations/…_create_projektmanagement_tables.php` |
| Seiten | `resources/js/pages/{Index,Project,Tasks,Milestones,Activity,Templates}.vue` |
| Bausteine | `resources/js/components/*` |
| Tests | `tests/ProjektmanagementTest.php` |

### Tabellen (alle mit `user_id`, Fremdschlüssel `cascadeOnDelete`, eigener Index)

| Tabelle | Inhalt |
| --- | --- |
| `projektmanagement_cards` | Board-Spalte, Reihenfolge und Meilenstein je Aufgabe |
| `projektmanagement_milestones` | Meilensteine je Projekt |
| `projektmanagement_dependencies` | „Aufgabe B wird blockiert durch A“ (zyklusfrei) |
| `projektmanagement_links` | Mit einem Projekt verknüpfte Notizen |
| `projektmanagement_activities` | Verlauf: Ereignis, Objekt-ID, Kurzwerte – nie Notiztext oder Titel |
| `projektmanagement_templates` | Eigene Vorlagen (JSON-Struktur, keine Notiz-IDs) |

Notiz-IDs sind keine Fremdschlüssel auf die Kerntabelle (nicht Teil der Schnittstelle); beim Löschen einer Notiz räumt der Listener auf `NoteDeleted` auf.

### Routen (alle unter `/projektmanagement`, hinter `addon:projektmanagement`)

| Methode | Pfad | Zweck |
| --- | --- | --- |
| GET | `/` | Dashboard und Projektliste |
| GET | `/aufgaben`, `/meilensteine`, `/aktivitaet`, `/vorlagen` | globale Ansichten |
| GET | `/projekte/{id}` | Projekt (Übersicht, Board, Meilensteine, Statistiken, Aktivität, Notizen) |
| GET | `/notizsuche?q=` | Notizsuche für Verknüpfungen (JSON) |
| POST | `/projekte` | Projekt anlegen (optional aus Vorlage) |
| POST | `/projekte/{id}/aufgaben` | Aufgabe anlegen oder vorhandene zuordnen |
| PATCH | `/aufgaben/{id}` | Spalte/Platz, Meilenstein, Priorität, Fälligkeit |
| DELETE | `/aufgaben/{id}/projekt` | Aufgabe aus dem Projekt nehmen |
| POST/DELETE | `/aufgaben/{id}/abhaengigkeiten`, `/abhaengigkeiten/{id}` | Abhängigkeiten |
| POST/PATCH/DELETE | `/projekte/{id}/meilensteine`, `/meilensteine/{id}` | Meilensteine |
| POST/DELETE | `/projekte/{id}/notizen`, `/notizen/{id}` | Verknüpfte Notizen |
| POST/DELETE | `/vorlagen`, `/vorlagen/{id}` | Projekt als Vorlage speichern, Vorlage löschen |

## Entscheidungen aus dem Audit (Phase 0)

- **Projekt-Typ:** Notes hat den Typ `project` bereits eingebaut (Status Geplant/Aktiv/Pausiert/Abgeschlossen, Beginn, Ziel, Beteiligte). Das Addon registriert keinen zweiten Typ.
- **Aufgaben-Typ:** `task` mit Status Offen/In Arbeit/Erledigt, Fällig, Priorität Hoch/Mittel/Niedrig, Projekt, Zuständig. Die Spalte „Prüfung“ kennt der Kern nicht: Sie wird im Addon gespeichert, der Notes-Status ist dann „In Arbeit“. Die Spalte wird bei jedem Laden aus dem Status abgeleitet, darum bleibt das Board auch bei Änderungen in Notes stimmig.
- **Pinwände** des Kerns sind freie Flächen mit Fäden, kein Kanban – darum eigene Board-Daten.
- **Schreiben** in Notizen nur über `$user->notes()`; der Kern bereinigt Eigenschaften beim Speichern (`NoteTypes::clean`, Verweise nur auf eigene Notizen).
- **Ereignisse:** `NoteSaved` liefert jede Änderung, auch Tippen im Editor. Der Verlauf zählt nur Typ- und Eigenschaftsänderungen.
- **Schnittstelle:** `NoteTypes::addField` wird nicht gebraucht, darum `requires: ^1.0`.

## Prüfen

In Notes (Addon unter `addons/projektmanagement`):

```bash
php artisan test --testsuite=Addons
vendor/bin/pint addons/projektmanagement
vendor/bin/phpstan analyse
npm run check:fix && npm run types:check && npm run build
```

Die GitHub-Action `.github/workflows/tests.yml` macht das bei jedem Push und jeden Montag gegen den aktuellen Stand von Notes.

## Hinweis zu Tailwind

Notes schließt `addons/` per `.gitignore` aus, und Tailwind 4 überspringt ignorierte Ordner. Ein Addon bekommt darum nur Klassen, die der Kern selbst verwendet; alle Klassen dieses Addons sind dagegen geprüft. Neue Klassen vorher im gebauten CSS von Notes nachsehen.

## Einschränkungen (V1)

- Feste Board-Spalten; nur die Abhängigkeit „wird blockiert durch“.
- Keine Projektfarben, keine Zeitleiste der Fortschrittsentwicklung, keine konfigurierbaren Dashboard-Kacheln.
- Claude liest Board, Meilensteine und Abhängigkeiten nur (`list-projects`); geändert wird über die Notiz-Werkzeuge des Kerns.
- Der Verlauf wird auch für Konten geschrieben, die das Addon (noch) nicht eingeschaltet haben – nur eigene Zeilen, sichtbar erst nach dem Einschalten; die Schnittstelle bietet keine Prüfung „Addon an?“.
- Alle Aufgaben eines Kontos werden pro Seitenaufruf geladen (feste Zahl an Abfragen); bei sehr vielen Aufgaben auf Abfragen pro Projekt umstellen.

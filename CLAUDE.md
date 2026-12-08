# CLAUDE.md – Notes-Addon „Projektmanagement“

Läuft nur innerhalb einer Notes-Installation unter `addons/projektmanagement`.

## Vor jeder Änderung lesen

Die Addon-Schnittstelle ist verbindlich beschrieben in Notes unter `resources/handbook/addon-entwicklung.md`. Nur was dort steht, darf genutzt werden; alles andere unter `App\` ist intern.

## Regeln

- Projekte und Aufgaben sind Notizen des Kerns (Typ `project`/`task`, Zuordnung im Feld `project`). Nie Aufgabeninhalte kopieren; Zusatzdaten nur in eigenen Tabellen.
- Eigene Tabellen nur mit Präfix `projektmanagement_`, jede mit `user_id` (Fremdschlüssel `cascadeOnDelete`, eigener Index); `user_id` nie massenzuweisbar (`Model::makeFor($user, …)`).
- Jede Abfrage über das Konto (`Model::of($user)`, `$user->notes()`); zu jeder Route ein Test, der fremde Daten als gesperrt nachweist.
- Kennzahlen nur in `src/Workspace.php` berechnen, nie speichern. Verlauf: nie Notiztext oder Titel speichern.
- Abhängigkeiten zyklusfrei (`Workspace::wouldCycle`, unter Sperre in einer Transaktion).
- Rate-Limits mit eigenem Schlüssel: `throttle:N,1,projektmanagement`.
- Texte auf Deutsch, mobil zuerst (Tippflächen 44 px, Eingaben 16 px), Hell- und Dunkelmodus, Akzent `amber`.
- Nur Tailwind-Klassen nutzen, die der Kern selbst schon verwendet: Notes ignoriert `/addons/*` per `.gitignore`, Tailwind 4 scannt das Addon darum nicht – fremde Klassen fehlen still im CSS. Neue Farben/Abstände gegen `public/build/assets/*.css` prüfen.
- Jede Änderung in `resources/handbook/projektmanagement.md` beschreiben, neue Daten auch in `src/Transfer.php`.

## Prüfen

In Notes: `php artisan test --testsuite=Addons`, `vendor/bin/pint addons/projektmanagement`, `npm run check:fix`, `npm run types:check`.

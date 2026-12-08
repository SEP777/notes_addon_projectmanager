# Projektmanagement

Das Addon **Projektmanagement** macht aus deinen Notizen Projekte: mit Dashboard, Kanban-Board, Meilensteinen, Abhängigkeiten, Statistiken, Verlauf und Vorlagen. Du schaltest es unter **Einstellungen → Erweiterungen** für dein Konto ein. Danach findest du **Projekte** in der Seitenleiste, in der Befehlspalette oder per Sprache („öffne Projekte“).

## Projekte und Aufgaben sind Notizen

- Ein **Projekt** ist eine Notiz vom Typ **Projekt** mit Status, Beginn und Ziel.
- Eine **Aufgabe** ist eine Notiz vom Typ **Aufgabe**. Zu welchem Projekt sie gehört, steht in ihrem Feld **Projekt**.

Es gibt also keine Kopien: Änderst du eine Aufgabe in Notes (z. B. Status „Erledigt“), siehst du das sofort im Board – und umgekehrt. Titel, Status und Daten eines Projekts änderst du in der Projektnotiz („Projektnotiz öffnen“). Das Addon speichert nur, was Notes selbst nicht kennt: Board-Spalte und Reihenfolge, Meilensteine, Abhängigkeiten, verknüpfte Notizen, Verlauf und eigene Vorlagen.

## Dashboard

Die Startseite zeigt Kennzahlen (aktive Projekte, offene, überfällige und erledigte Aufgaben – antippen öffnet die gefilterte Liste), deine Projekte mit Fortschritt, Ziel und nächster Etappe, den **Handlungsbedarf** (überfällige und blockierte Aufgaben) und die nächsten Meilensteine. Angeheftete Projektnotizen stehen als Favoriten oben. **Neues Projekt** legt ein Projekt an – leer oder aus einer Vorlage, auf Wunsch in einem Ordner. Neue Aufgaben des Projekts landen im selben Ordner.

## Kanban-Board

Im Projekt unter **Aufgaben** hat jedes Projekt ein Board mit den Spalten **Offen**, **In Arbeit**, **Prüfung** und **Erledigt**. Ziehe Karten mit der Maus zwischen und innerhalb der Spalten; am Handy oder mit der Tastatur wählst du die Spalte im Auswahlfeld der Karte. Die Spalte setzt den Status der Notes-Aufgabe: Offen → „Offen“, In Arbeit und Prüfung → „In Arbeit“ (Prüfung kennt Notes nicht), Erledigt → „Erledigt“.

Unten in jeder Spalte legst du direkt eine Aufgabe an. **Vorhandene Aufgabe zuordnen** holt eine Aufgabe ohne Projekt ins Board. Filter: Priorität, Fälligkeit, Meilenstein. Ein Tipp auf den Titel öffnet die Aufgabe in Notes; **…** öffnet die Details mit Priorität, Fälligkeit, Meilenstein, Abhängigkeiten und „Aus dem Projekt entfernen“ (die Aufgabe bleibt erhalten).

## Meilensteine

Ein Meilenstein ist ein Projektziel mit Titel, Beschreibung, Zieldatum und Status (**Geplant**, **In Bearbeitung**, **Erreicht**). Aufgaben ordnest du in ihren Details einem Meilenstein zu; der Fortschritt zählt deren erledigte Aufgaben. Ist das Zieldatum vorbei und der Meilenstein nicht erreicht, steht **Überfällig** dabei – erreicht ist er erst, wenn du es einstellst. **Meilensteine** im Menü zeigt die Etappen aller Projekte.

## Abhängigkeiten

In den Details einer Aufgabe legst du fest, **wodurch sie blockiert wird**. Solange ein Vorgänger nicht erledigt ist, trägt die Karte **Blockiert**; ist er erledigt, fällt die Blockade von selbst weg. Eine Aufgabe kann sich nicht selbst blockieren, und Kreise (A wartet auf B, B auf A) lehnt Notes ab.

## Statistiken

- **Fortschritt** = erledigte Aufgaben / alle Aufgaben des Projekts. Ohne Aufgaben: „Noch keine Aufgaben“.
- **Überfällig** = Fälligkeit vor heute und nicht erledigt.
- **Blockiert** = mindestens ein Vorgänger ist nicht erledigt.
- **Meilensteinfortschritt** = erledigte / alle zugeordneten Aufgaben.
- Dazu die Verteilung nach Spalten und Prioritäten.

Alles wird beim Öffnen frisch berechnet, nichts davon gespeichert.

## Alle Aufgaben

**Alle Aufgaben** zeigt deine Notes-Aufgaben über alle Projekte – auch die ohne Projekt. Ansichten: Alle, Offen, Heute fällig, Demnächst (nächste 7 Tage), Überfällig, Blockiert, Erledigt. Filter: Projekt, Status, Priorität, Meilenstein, Suche.

## Aktivität

Der Verlauf zeigt, was in einem Projekt geschah: Projekt angelegt, geändert oder gelöscht, Aufgabe angelegt, zugeordnet, geändert, verschoben, erledigt oder gelöscht, Meilenstein angelegt oder erreicht, Abhängigkeit und Notiz-Verknüpfung hinzugefügt oder entfernt. Auch Änderungen, die du direkt in Notes machst, erscheinen hier – reines Tippen im Notiztext nicht. Gespeichert werden nur Ereignis, Zeit und Kurzwerte wie der neue Status; Titel werden beim Anzeigen aus deinen Notizen gelesen, Notiztexte nie.

## Verknüpfte Notizen

Unter **Notizen** im Projekt suchst du beliebige Notizen (Dokumentation, Protokolle) und verknüpfst sie mit dem Projekt.

## Vorlagen

Beim Anlegen wählst du eine Vorlage: **Leeres Projekt** oder **Softwareprojekt** (sechs Aufgaben, drei Meilensteine, Abhängigkeiten). Im Projekt speichert **Als Vorlage speichern** die Struktur als eigene Vorlage: Aufgabentitel, Prioritäten, Meilensteine, Abhängigkeiten und Fälligkeiten relativ zum Projektbeginn. Anwenden legt immer neue Notizen an; die Vorlage bleibt unverändert. Unter **Vorlagen** löschst du eigene Vorlagen.

## Löschen

Löschst du eine Aufgabe oder ein Projekt in Notes, verschwinden die Zusatzdaten mit (Board-Platz, Abhängigkeiten, Meilensteine des Projekts, Verknüpfungen). Die Aufgaben eines gelöschten Projekts bleiben als Notizen erhalten.

## Claude

Claude kann deine Projekte mit dem Werkzeug **list-projects** lesen: ohne Suchwort eine Übersicht mit Status und Fortschritt, mit Suchwort das Board eines Projekts samt Meilensteinen, Fälligkeiten und Blockaden – z. B. „Was blockiert GearTrack gerade?“. Ändern kann Claude Aufgaben über die normalen Notiz-Werkzeuge (Status, Fälligkeit, Projekt), wenn du ihm das Schreiben erlaubt hast.

## Import und Export

Ein Export enthält Meilensteine, Board-Plätze, Abhängigkeiten und Verknüpfungen der exportierten Notizen; ein Export des ganzen Kontos auch deine Vorlagen. Der Verlauf wird nicht exportiert. Beim Import kommen die Daten zu den neu angelegten Notizen; ein fehlerhafter Block bricht den ganzen Import ab.

## Grenzen dieser Version

- Board-Spalten sind fest; eigene Spalten kommen später.
- Nur die Abhängigkeit „wird blockiert durch“.
- Projektfarben und eine Zeitleiste der Fortschrittsentwicklung gibt es noch nicht.
- Claude kann Board, Meilensteine und Abhängigkeiten nur lesen, nicht ändern.

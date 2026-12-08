<?php

namespace Addons\Projektmanagement;

use Addons\Projektmanagement\Tools\ListProjects;
use App\Actions\Help\LoadHandbook;
use App\Actions\Transfer\NotesFormat;
use App\Addons\Addon;
use App\Events\NoteDeleted;
use App\Events\NoteSaved;
use App\Mcp\Servers\NotesServer;
use Illuminate\Support\Facades\Event;

/**
 * Projektmanagement für Notes. Projekte und Aufgaben sind die eingebauten
 * Notiztypen „project“ und „task“ (die Zuordnung steht im Aufgabenfeld
 * „project“); das Addon ergänzt Board, Meilensteine, Abhängigkeiten,
 * Verlauf, Statistiken und Vorlagen in eigenen Tabellen.
 */
class ProjektmanagementAddon extends Addon
{
    public function boot(): void
    {
        $this->slot('sidebar', ['label' => 'Projekte', 'href' => '/projektmanagement']);
        $this->slot('palette', ['label' => 'Projekte öffnen', 'href' => '/projektmanagement']);
        $this->slot('palette', ['label' => 'Alle Aufgaben', 'href' => '/projektmanagement/aufgaben']);
        $this->voice('projekte', '/projektmanagement', 'Projekte');
        $this->feature('Projekte', 'Projekte mit Kanban-Board, Meilensteinen und Abhängigkeiten – mit deinen Aufgaben aus Notes.');

        Event::listen(NoteSaved::class, Listeners::saved(...));
        Event::listen(NoteDeleted::class, Listeners::deleted(...));

        NotesServer::register(ListProjects::class);

        NotesFormat::register('projektmanagement', Transfer::export(...), Transfer::import(...));

        LoadHandbook::register(
            'projektmanagement',
            'Projektmanagement',
            'Projekte, Kanban-Board, Meilensteine und Vorlagen',
            $this->manifest->path.'/resources/handbook/projektmanagement.md',
        );
    }
}

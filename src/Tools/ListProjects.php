<?php

namespace Addons\Projektmanagement\Tools;

use Addons\Projektmanagement\Workspace;
use App\Models\Note;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Nur lesend: was die Notiz-Werkzeuge nicht zeigen – Board-Spalten,
 * Meilensteine, Blockaden und Fortschritt. Ändern geht über update-note
 * (Status, Fälligkeit, Projekt der Aufgabe).
 */
#[Name('list-projects')]
#[Description('Projekte (Addon Projektmanagement) der Person: Status, Fortschritt, Meilensteine und Kanban-Board mit Aufgaben, Fälligkeit und Blockaden. Ohne Suchwort eine Übersicht aller Projekte, mit Suchwort die Details der passenden Projekte. Projekte und Aufgaben sind Notizen (Typ Projekt/Aufgabe), IDs passen zu get-note und update-note.')]
#[IsReadOnly]
class ListProjects extends Tool
{
    public function handle(Request $request): Response
    {
        $data = $request->validate(['query' => ['nullable', 'string', 'max:200']]);
        /** @var User $user */
        $user = $request->user();
        $ws = new Workspace($user);
        $query = mb_strtolower(trim($data['query'] ?? ''));

        if ($query === '') {
            $lines = array_map(fn (array $p) => sprintf(
                '- %s (ID %d) – %s, %s, %d/%d Aufgaben erledigt%s%s',
                $p['title'] ?: 'Ohne Titel', $p['id'], $p['status'] ?? 'ohne Status',
                $p['progress'] === null ? 'noch keine Aufgaben' : "Fortschritt {$p['progress']} %",
                $p['done'], $p['total'],
                $p['overdue'] ? ", {$p['overdue']} überfällig" : '',
                $p['blocked'] ? ", {$p['blocked']} blockiert" : '',
            ), $ws->projectList());

            return Response::text($lines === [] ? 'Keine Projekte.' : "Projekte:\n".implode("\n", $lines));
        }

        $matches = $ws->projects->filter(fn (Note $p) => str_contains(mb_strtolower($p->title), $query))->take(5);

        return Response::text($matches->isEmpty() ? 'Kein Projekt passt.' : $matches->map(fn (Note $p) => $this->details($ws, $p))->implode("\n\n"));
    }

    private function details(Workspace $ws, Note $note): string
    {
        $p = $ws->project($note);
        $out = ["# {$p['title']} (ID {$p['id']})", 'Status: '.($p['status'] ?? '–').', Beginn: '.($p['start'] ?? '–').', Ziel: '.($p['due'] ?? '–')
            .', Fortschritt: '.($p['progress'] === null ? 'noch keine Aufgaben' : "{$p['progress']} %")];

        $out[] = 'Meilensteine:';
        foreach ($ws->milestonesOf($note->id) as $m) {
            $out[] = "- {$m['title']} – {$m['status']}".($m['due'] ? ", Ziel {$m['due']}" : '').($m['overdue'] ? ', überfällig' : '')."; {$m['done']}/{$m['total']} Aufgaben erledigt";
        }

        $tasks = collect($ws->tasksOf($note->id));
        foreach (Workspace::COLUMNS as $key => $label) {
            $out[] = "{$label}:";
            foreach ($tasks->where('column', $key) as $t) {
                /** @var list<array{title: string, done: bool}> $all */
                $all = $t['blockers'];
                $blockers = implode(', ', array_column(array_filter($all, fn (array $b) => ! $b['done']), 'title'));
                $out[] = "- {$t['title']} (ID {$t['id']})".($t['priority'] ? ", {$t['priority']}" : '').($t['due'] ? ", fällig {$t['due']}" : '')
                    .($t['overdue'] ? ', überfällig' : '').($t['milestone_title'] ? ", Meilenstein {$t['milestone_title']}" : '')
                    .($blockers !== '' ? ", blockiert durch: {$blockers}" : '');
            }
        }

        return implode("\n", $out);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Teil des Projekttitels für die Details (optional).'),
        ];
    }
}

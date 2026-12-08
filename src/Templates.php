<?php

namespace Addons\Projektmanagement;

use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use Addons\Projektmanagement\Models\Template;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Projektvorlagen: Aufgaben, Meilensteine und Abhängigkeiten mit Fälligkeiten
 * relativ zum Startdatum (Tage). Anwenden legt neue Notizen an; die Vorlage
 * bleibt unverändert. Eingebaute Vorlagen stehen hier, eigene in der Tabelle.
 *
 * Format: {tasks: [{title, priority?, days?, milestone?}], milestones: [{title, description?, days?}],
 * dependencies: [[blockerIndex, taskIndex]]} – Indizes zählen in tasks bzw. milestones.
 */
final class Templates
{
    /** @return array<string, array{name: string, data: array<string, mixed>}> */
    public static function builtIn(): array
    {
        return [
            'leer' => ['name' => 'Leeres Projekt', 'data' => ['tasks' => [], 'milestones' => [], 'dependencies' => []]],
            'software' => ['name' => 'Softwareprojekt', 'data' => [
                'milestones' => [
                    ['title' => 'Konzept steht', 'days' => 7],
                    ['title' => 'Beta-Version', 'days' => 28],
                    ['title' => 'Veröffentlichung', 'days' => 42],
                ],
                'tasks' => [
                    ['title' => 'Anforderungen sammeln', 'priority' => 'Hoch', 'days' => 3, 'milestone' => 0],
                    ['title' => 'Datenmodell entwerfen', 'priority' => 'Hoch', 'days' => 7, 'milestone' => 0],
                    ['title' => 'Kernfunktionen umsetzen', 'priority' => 'Hoch', 'days' => 21, 'milestone' => 1],
                    ['title' => 'Tests schreiben', 'priority' => 'Mittel', 'days' => 25, 'milestone' => 1],
                    ['title' => 'Dokumentation', 'priority' => 'Mittel', 'days' => 38, 'milestone' => 2],
                    ['title' => 'Release vorbereiten', 'priority' => 'Hoch', 'days' => 42, 'milestone' => 2],
                ],
                'dependencies' => [[0, 1], [1, 2], [2, 3], [3, 5], [4, 5]],
            ]],
        ];
    }

    /** @return array<string, list<string>|string> Regeln für den Inhalt einer Vorlage (auch Import) */
    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'tasks' => ['present', 'array', 'max:200'],
            $prefix.'tasks.*.title' => ['required', 'string', 'max:200'],
            $prefix.'tasks.*.priority' => ['nullable', 'in:Hoch,Mittel,Niedrig'],
            $prefix.'tasks.*.days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            $prefix.'tasks.*.milestone' => ['nullable', 'integer', 'min:0'],
            $prefix.'milestones' => ['present', 'array', 'max:50'],
            $prefix.'milestones.*.title' => ['required', 'string', 'max:200'],
            $prefix.'milestones.*.description' => ['nullable', 'string', 'max:2000'],
            $prefix.'milestones.*.days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            $prefix.'dependencies' => ['present', 'array', 'max:500'],
            $prefix.'dependencies.*' => ['array', 'size:2'],
            $prefix.'dependencies.*.*' => ['integer', 'min:0'],
        ];
    }

    /** @return array<string, mixed>|null Daten einer eingebauten oder eigenen Vorlage */
    public static function find(User $user, string $key): ?array
    {
        if (isset(self::builtIn()[$key])) {
            return self::builtIn()[$key]['data'];
        }

        return is_numeric($key) ? Template::of($user)->find((int) $key)?->data : null;
    }

    /**
     * Legt das Projekt samt Aufgaben, Meilensteinen und Abhängigkeiten an – in einer Transaktion.
     *
     * @param  array<string, mixed>  $data
     */
    public static function apply(User $user, string $title, string $start, ?int $folderId, array $data): Note
    {
        return DB::transaction(function () use ($user, $title, $start, $folderId, $data) {
            $date = fn (?int $days) => $days === null ? null : Carbon::parse($start)->addDays($days)->toDateString();
            $project = $user->notes()->create([
                'custom_title' => $title,
                'folder_id' => $folderId,
                'type' => 'project',
                'properties' => ['status' => 'Geplant', 'start' => $start],
            ]);

            $milestones = [];
            foreach ($data['milestones'] ?? [] as $i => $row) {
                $milestones[$i] = Milestone::makeFor($user, [
                    'project_note_id' => $project->id,
                    'title' => $row['title'],
                    'description' => $row['description'] ?? null,
                    'due' => $date($row['days'] ?? null),
                    'status' => 'Geplant',
                    'position' => $i,
                ]);
            }

            $tasks = [];
            foreach ($data['tasks'] ?? [] as $i => $row) {
                $tasks[$i] = $user->notes()->create([
                    'custom_title' => $row['title'],
                    'folder_id' => $folderId,
                    'type' => 'task',
                    'properties' => array_filter([
                        'status' => 'Offen',
                        'priority' => $row['priority'] ?? null,
                        'due' => $date($row['days'] ?? null),
                        'project' => $project->id,
                    ], fn ($v) => $v !== null),
                ]);
                Card::makeFor($user, [
                    'task_note_id' => $tasks[$i]->id,
                    'column' => 'offen',
                    'position' => $i,
                    'milestone_id' => isset($row['milestone']) ? ($milestones[$row['milestone']]->id ?? null) : null,
                ]);
            }

            foreach ($data['dependencies'] ?? [] as [$blocker, $task]) {
                // Vorlagen sind geprüft, aber Indizes außerhalb oder Selbstkanten werden übersprungen.
                if (isset($tasks[$blocker], $tasks[$task]) && $blocker !== $task) {
                    Dependency::makeFor($user, ['blocker_note_id' => $tasks[$blocker]->id, 'task_note_id' => $tasks[$task]->id]);
                }
            }

            return $project;
        });
    }

    /**
     * Macht aus einem Projekt eine Vorlage: Titel, Priorität, Fälligkeit relativ zum Projektbeginn.
     *
     * @return array<string, mixed>
     */
    public static function fromProject(Workspace $ws, Note $project): array
    {
        $start = Workspace::prop($project, 'start') ?? $project->created_at?->toDateString() ?? $ws->today;
        $days = fn (?string $date) => $date === null ? null : max(0, (int) Carbon::parse($start)->diffInDays(Carbon::parse($date), false));
        $milestones = collect($ws->milestonesOf($project->id))->values();
        $milestoneIndex = $milestones->pluck('id')->flip();
        $tasks = collect($ws->tasksOf($project->id))->values();
        $taskIndex = $tasks->pluck('id')->flip();

        $dependencies = [];
        foreach ($tasks as $i => $task) {
            foreach ($task['blockers'] as $blocker) {
                if ($taskIndex->has($blocker['id'])) {
                    $dependencies[] = [$taskIndex[$blocker['id']], $i];
                }
            }
        }

        return [
            'milestones' => $milestones->map(fn ($m) => array_filter(['title' => $m['title'], 'description' => $m['description'], 'days' => $days($m['due'])], fn ($v) => $v !== null))->all(),
            'tasks' => $tasks->map(fn ($t) => array_filter([
                'title' => $t['title'] !== '' ? $t['title'] : 'Aufgabe',
                'priority' => $t['priority'],
                'days' => $days($t['due']),
                'milestone' => $t['milestone_id'] !== null ? $milestoneIndex[$t['milestone_id']] ?? null : null,
            ], fn ($v) => $v !== null))->all(),
            'dependencies' => $dependencies,
        ];
    }
}

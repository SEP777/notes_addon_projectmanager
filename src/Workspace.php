<?php

namespace Addons\Projektmanagement;

use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Alle Projekte, Aufgaben und Board-Daten eines Kontos, einmal pro Anfrage
 * geladen (feste Zahl von Abfragen, kein N+1). Projekte sind Notizen vom Typ
 * „project“, Aufgaben Notizen vom Typ „task“; die Zuordnung steht im
 * Aufgabenfeld „project“ des Kerns. Kennzahlen werden hier berechnet, nie gespeichert.
 *
 * shortcut: lädt alle Aufgaben des Kontos; bei sehr vielen (> ~5000) Aufgaben auf Abfragen pro Projekt umstellen.
 */
final class Workspace
{
    public const COLUMNS = ['offen' => 'Offen', 'in_arbeit' => 'In Arbeit', 'pruefung' => 'Prüfung', 'erledigt' => 'Erledigt'];

    /** Spalte → Status der Notes-Aufgabe („Prüfung“ gibt es im Kern nicht, dort „In Arbeit“). */
    public const STATUS_OF = ['offen' => 'Offen', 'in_arbeit' => 'In Arbeit', 'pruefung' => 'In Arbeit', 'erledigt' => 'Erledigt'];

    /** @var Collection<int, Note> */
    public Collection $projects;

    /** @var Collection<int, Note> */
    public Collection $tasks;

    /** @var Collection<int, Card> */
    public Collection $cards;

    /** @var Collection<int, Milestone> */
    public Collection $milestones;

    /** @var array<int, list<int>> Aufgabe → IDs der Aufgaben, die sie blockieren */
    public array $blockers = [];

    /** @var array<int, list<int>> Aufgabe → IDs der Aufgaben, die sie blockiert */
    public array $blocking = [];

    /** @var array<string, int> Abhängigkeit „blocker.task“ → ID der Zeile */
    public array $dependencyIds = [];

    public string $today;

    public function __construct(public User $user)
    {
        $this->today = now()->toDateString();
        $notes = $user->notes()->whereIn('type', ['project', 'task'])
            ->get(['id', 'title', 'type', 'properties', 'pinned', 'folder_id', 'updated_at']);
        $this->projects = $notes->where('type', 'project')->keyBy('id');
        $this->tasks = $notes->where('type', 'task')->keyBy('id');
        $this->cards = Card::of($user)->get()->keyBy('task_note_id');
        $this->milestones = Milestone::of($user)->orderBy('position')->orderBy('due')->orderBy('id')->get()->keyBy('id');
        foreach (Dependency::of($user)->get() as $dependency) {
            $this->blockers[$dependency->task_note_id][] = $dependency->blocker_note_id;
            $this->blocking[$dependency->blocker_note_id][] = $dependency->task_note_id;
            $this->dependencyIds[$dependency->blocker_note_id.'.'.$dependency->task_note_id] = $dependency->id;
        }
    }

    public static function column(?string $status, ?string $stored): string
    {
        return match (true) {
            $status === 'Erledigt' => 'erledigt',
            $status === 'In Arbeit' => $stored === 'pruefung' ? 'pruefung' : 'in_arbeit',
            default => 'offen',
        };
    }

    public static function prop(Note $note, string $key): mixed
    {
        return $note->properties[$key] ?? null;
    }

    public function isDone(int $taskId): bool
    {
        $task = $this->tasks->get($taskId);

        return $task !== null && self::prop($task, 'status') === 'Erledigt';
    }

    /** @return list<int> Vorgänger, die noch nicht erledigt sind */
    public function openBlockers(int $taskId): array
    {
        return array_values(array_filter($this->blockers[$taskId] ?? [], fn (int $id) => $this->tasks->has($id) && ! $this->isDone($id)));
    }

    /** @return array<string, mixed> */
    public function task(Note $task): array
    {
        $card = $this->cards->get($task->id);
        $status = self::prop($task, 'status');
        $due = self::prop($task, 'due');
        $done = $status === 'Erledigt';
        $projectId = self::prop($task, 'project');
        $milestone = $card?->milestone_id !== null ? $this->milestones->get($card->milestone_id) : null;

        return [
            'id' => $task->id,
            'title' => $task->title,
            'status' => $status ?? 'Offen',
            'priority' => self::prop($task, 'priority'),
            'due' => $due,
            'project_id' => $projectId,
            'project_title' => $projectId !== null ? $this->projects->get($projectId)?->title : null,
            'column' => self::column($status, $card?->column),
            'position' => $card->position ?? PHP_INT_MAX,
            'milestone_id' => $milestone?->id,
            'milestone_title' => $milestone?->title,
            'done' => $done,
            'overdue' => ! $done && $due !== null && $due < $this->today,
            'blocked' => ! $done && $this->openBlockers($task->id) !== [],
            'blockers' => array_map(fn (int $id) => [
                'id' => $id,
                'title' => $this->tasks->get($id)->title ?? '',
                'done' => $this->isDone($id),
                'dependency_id' => $this->dependencyIds[$id.'.'.$task->id],
            ], array_values(array_filter($this->blockers[$task->id] ?? [], fn (int $id) => $this->tasks->has($id)))),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function tasksOf(?int $projectId = null): array
    {
        $tasks = $this->tasks->filter(fn (Note $task) => $projectId === null || self::prop($task, 'project') === $projectId);

        return $tasks->map(fn (Note $task) => $this->task($task))
            ->sortBy([['position', 'asc'], ['due', 'asc'], ['id', 'asc']])->values()->all();
    }

    /** @return array<string, mixed> */
    public function milestone(Milestone $milestone): array
    {
        $ids = $this->cards->where('milestone_id', $milestone->id)->keys()
            ->filter(fn (int $id) => $this->tasks->has($id));
        $done = $ids->filter(fn (int $id) => $this->isDone($id))->count();
        $reached = $milestone->status === 'Erreicht';

        return [
            'id' => $milestone->id,
            'project_id' => $milestone->project_note_id,
            'project_title' => $this->projects->get($milestone->project_note_id)?->title,
            'title' => $milestone->title,
            'description' => $milestone->description,
            'due' => $milestone->due,
            'status' => $milestone->status,
            // Berechnet, nie gespeichert: Datum vorbei und nicht erreicht.
            'overdue' => ! $reached && $milestone->due !== null && $milestone->due < $this->today,
            'total' => $ids->count(),
            'done' => $done,
            'progress' => $ids->count() > 0 ? (int) round($done / $ids->count() * 100) : null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function milestonesOf(?int $projectId = null): array
    {
        return $this->milestones
            ->filter(fn (Milestone $m) => $this->projects->has($m->project_note_id) && ($projectId === null || $m->project_note_id === $projectId))
            ->map(fn (Milestone $m) => $this->milestone($m))->values()->all();
    }

    /** @return array<string, mixed> */
    public function project(Note $project): array
    {
        $tasks = $this->tasksOf($project->id);
        $total = count($tasks);
        $done = count(array_filter($tasks, fn ($t) => $t['done']));
        $next = collect($this->milestonesOf($project->id))->where('status', '!=', 'Erreicht')
            ->sortBy(fn ($m) => $m['due'] ?? '9999')->first();

        return [
            'id' => $project->id,
            'title' => $project->title,
            'status' => self::prop($project, 'status'),
            'start' => self::prop($project, 'start'),
            'due' => self::prop($project, 'due'),
            'pinned' => $project->pinned,
            'folder_id' => $project->folder_id,
            'updated_at' => $project->updated_at?->toIso8601String(),
            'total' => $total,
            'done' => $done,
            'overdue' => count(array_filter($tasks, fn ($t) => $t['overdue'])),
            'blocked' => count(array_filter($tasks, fn ($t) => $t['blocked'])),
            // Ohne Aufgaben kein Fortschritt („Noch keine Aufgaben“).
            'progress' => $total > 0 ? (int) round($done / $total * 100) : null,
            'next_milestone' => $next !== null ? ['title' => $next['title'], 'due' => $next['due']] : null,
        ];
    }

    /** @return array<int, array<string, mixed>> Favoriten (angeheftet) zuerst, dann zuletzt geändert */
    public function projectList(): array
    {
        return $this->projects->sortBy([['pinned', 'desc'], ['updated_at', 'desc']])
            ->map(fn (Note $p) => $this->project($p))->values()->all();
    }

    /**
     * Kennzahlen eines Projekts (oder aller Aufgaben). Definitionen siehe Handbuch.
     *
     * @return array<string, mixed>
     */
    public function stats(?int $projectId = null): array
    {
        $tasks = collect($this->tasksOf($projectId));
        $milestones = collect($this->milestonesOf($projectId));
        $total = $tasks->count();
        $done = $tasks->where('done', true)->count();

        return [
            'total' => $total,
            'done' => $done,
            'open' => $total - $done,
            'overdue' => $tasks->where('overdue', true)->count(),
            'blocked' => $tasks->where('blocked', true)->count(),
            'progress' => $total > 0 ? (int) round($done / $total * 100) : null,
            'milestones_total' => $milestones->count(),
            'milestones_reached' => $milestones->where('status', 'Erreicht')->count(),
            'by_column' => collect(self::COLUMNS)->map(fn ($label, $key) => ['label' => $label, 'count' => $tasks->where('column', $key)->count()])->values()->all(),
            'by_priority' => collect(['Hoch', 'Mittel', 'Niedrig', null])->map(fn ($p) => ['label' => $p ?? 'Ohne', 'count' => $tasks->where('priority', $p)->count()])->values()->all(),
        ];
    }

    /** Würde „$blocker blockiert $task“ einen Zyklus schließen? (Weg von $task zu $blocker) */
    public function wouldCycle(int $blocker, int $task): bool
    {
        if ($blocker === $task) {
            return true;
        }
        $seen = [];
        $stack = [$task];
        while ($stack !== []) {
            $current = array_pop($stack);
            if ($current === $blocker) {
                return true;
            }
            if (isset($seen[$current])) {
                continue;
            }
            $seen[$current] = true;
            array_push($stack, ...($this->blocking[$current] ?? []));
        }

        return false;
    }
}

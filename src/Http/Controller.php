<?php

namespace Addons\Projektmanagement\Http;

use Addons\Projektmanagement\Models\Activity;
use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use Addons\Projektmanagement\Models\ProjectLink;
use Addons\Projektmanagement\Models\Template;
use Addons\Projektmanagement\Templates;
use Addons\Projektmanagement\Workspace;
use App\Models\Note;
use App\Models\User;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Alle Seiten und Aktionen des Addons. Jede Abfrage läuft über das
 * angemeldete Konto; fremde IDs enden in 404.
 */
final class Controller
{
    private const PRIORITIES = ['Hoch', 'Mittel', 'Niedrig'];

    private function user(): User
    {
        /** @var User */
        return auth()->user();
    }

    private function project(int $id): Note
    {
        return $this->user()->notes()->where('type', 'project')->findOrFail($id);
    }

    private function task(int $id): Note
    {
        return $this->user()->notes()->where('type', 'task')->findOrFail($id);
    }

    /** @param  array<string, mixed>  $changes */
    private function setProperties(Note $note, array $changes): void
    {
        $note->properties = array_filter(array_merge($note->properties ?? [], $changes), fn ($v) => $v !== null);
        $note->save();
    }

    // ── Seiten ────────────────────────────────────────────────────────────

    public function index(): Response
    {
        $user = $this->user();
        $ws = new Workspace($user);
        $tasks = collect($ws->tasksOf());

        return Inertia::render('projektmanagement::Index', [
            'projects' => $ws->projectList(),
            'kpis' => [
                'active' => $ws->projects->filter(fn (Note $p) => Workspace::prop($p, 'status') === 'Aktiv')->count(),
                'open' => $tasks->where('done', false)->count(),
                'overdue' => $tasks->where('overdue', true)->count(),
                'done' => $tasks->where('done', true)->count(),
            ],
            'nextMilestones' => collect($ws->milestonesOf())->where('status', '!=', 'Erreicht')
                ->sortBy(fn ($m) => $m['due'] ?? '9999')->take(5)->values(),
            'attention' => $tasks->filter(fn ($t) => $t['overdue'] || $t['blocked'])->take(10)->values(),
            'templates' => $this->templateChoices($user),
            'folders' => $user->folders()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(int $project): Response
    {
        $user = $this->user();
        $note = $this->project($project);
        $ws = new Workspace($user);
        $links = ProjectLink::of($user)->where('project_note_id', $note->id)->get();
        $linked = $user->notes()->whereIn('id', $links->pluck('note_id'))->pluck('title', 'id');

        return Inertia::render('projektmanagement::Project', [
            'project' => $ws->project($note),
            'columns' => Workspace::COLUMNS,
            'tasks' => $ws->tasksOf($note->id),
            'milestones' => $ws->milestonesOf($note->id),
            'stats' => $ws->stats($note->id),
            'activity' => $this->activity($user, $ws, $note->id),
            'links' => $links->filter(fn (ProjectLink $l) => $linked->has($l->note_id))
                ->map(fn (ProjectLink $l) => ['id' => $l->id, 'note_id' => $l->note_id, 'title' => $linked[$l->note_id]])->values(),
            // Aufgaben ohne Projekt – zum Zuordnen.
            'unassigned' => $ws->tasks->filter(fn (Note $t) => Workspace::prop($t, 'project') === null)
                ->map(fn (Note $t) => ['id' => $t->id, 'title' => $t->title])->values(),
        ]);
    }

    public function tasks(): Response
    {
        $ws = new Workspace($this->user());

        return Inertia::render('projektmanagement::Tasks', [
            'tasks' => $ws->tasksOf(),
            'projects' => $ws->projects->map(fn (Note $p) => ['id' => $p->id, 'title' => $p->title])->values(),
            'milestones' => collect($ws->milestonesOf())->map(fn ($m) => ['id' => $m['id'], 'title' => $m['title'], 'project_id' => $m['project_id']]),
            'today' => $ws->today,
        ]);
    }

    public function milestones(): Response
    {
        $ws = new Workspace($this->user());

        return Inertia::render('projektmanagement::Milestones', [
            'milestones' => collect($ws->milestonesOf())->sortBy(fn ($m) => [$m['status'] === 'Erreicht', $m['due'] ?? '9999'])->values(),
        ]);
    }

    public function activityPage(): Response
    {
        $user = $this->user();

        return Inertia::render('projektmanagement::Activity', ['activity' => $this->activity($user, new Workspace($user))]);
    }

    public function templates(): Response
    {
        $user = $this->user();

        return Inertia::render('projektmanagement::Templates', [
            'templates' => [
                ...collect(Templates::builtIn())->map(fn ($t, $key) => ['id' => $key, 'name' => $t['name'], 'builtIn' => true, ...$this->counts($t['data'])])->values(),
                ...Template::of($user)->orderBy('name')->get()->map(fn (Template $t) => ['id' => $t->id, 'name' => $t->name, 'builtIn' => false, ...$this->counts($t->data)]),
            ],
            'projects' => $user->notes()->where('type', 'project')->orderBy('title')->get(['id', 'title']),
        ]);
    }

    /** Notizsuche für „Notiz verknüpfen“ (JSON). */
    public function search(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200']]);
        $query = $this->user()->notes()->getQuery()->latest('updated_at')->limit(20);
        if (($data['q'] ?? '') !== '') {
            Like::where($query, ['title'], $data['q']);
        }

        return response()->json($query->get(['id', 'title', 'type']));
    }

    // ── Projekte und Aufgaben ─────────────────────────────────────────────

    public function storeProject(Request $request): RedirectResponse
    {
        $user = $this->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'folder_id' => ['nullable', 'integer', fn ($a, $v, $fail) => $user->folders()->whereKey($v)->exists() || $fail('Diesen Ordner gibt es nicht.')],
            'template' => ['nullable', 'string', 'max:20'],
        ], [], ['title' => 'Titel', 'start' => 'Beginn', 'folder_id' => 'Ordner', 'template' => 'Vorlage']);
        $template = Templates::find($user, $data['template'] ?? 'leer') ?? throw ValidationException::withMessages(['template' => 'Diese Vorlage gibt es nicht.']);

        $project = Templates::apply($user, trim($data['title']), $data['start'] ?? now()->toDateString(), $data['folder_id'] ?? null, $template);

        return to_route('projektmanagement.show', $project->id);
    }

    public function storeTask(Request $request, int $project): RedirectResponse
    {
        $user = $this->user();
        $note = $this->project($project);
        $data = $request->validate([
            'note_id' => ['nullable', 'integer'],
            'title' => ['required_without:note_id', 'nullable', 'string', 'max:200'],
            'priority' => ['nullable', Rule::in(self::PRIORITIES)],
            'due' => ['nullable', 'date_format:Y-m-d'],
            'column' => ['nullable', Rule::in(array_keys(Workspace::COLUMNS))],
            'milestone_id' => ['nullable', 'integer'],
        ], [], ['title' => 'Titel', 'priority' => 'Priorität', 'due' => 'Fällig']);
        $milestone = isset($data['milestone_id']) ? Milestone::of($user)->where('project_note_id', $note->id)->findOrFail((int) $data['milestone_id']) : null;
        $column = $data['column'] ?? 'offen';

        DB::transaction(function () use ($user, $note, $data, $milestone, $column) {
            if (isset($data['note_id'])) {
                // Vorhandene Notes-Aufgabe zuordnen – kein Duplikat.
                $task = $this->task($data['note_id']);
                $this->setProperties($task, ['project' => $note->id]);
            } else {
                $task = $user->notes()->create([
                    'custom_title' => trim($data['title']),
                    'folder_id' => $note->folder_id,
                    'type' => 'task',
                    'properties' => array_filter([
                        'status' => Workspace::STATUS_OF[$column],
                        'priority' => $data['priority'] ?? null,
                        'due' => $data['due'] ?? null,
                        'project' => $note->id,
                    ]),
                ]);
            }
            $last = Card::of($user)->max('position');
            $card = Card::of($user)->firstOrNew(['task_note_id' => $task->id]);
            $card->user_id = $user->id;
            $card->fill(['column' => $column, 'position' => $last === null ? 0 : $last + 1, 'milestone_id' => $milestone?->id])->save();
        });

        return back();
    }

    /** Karte verschieben (Spalte, Platz), Meilenstein, Priorität oder Fälligkeit ändern. */
    public function updateTask(Request $request, int $task): RedirectResponse
    {
        $user = $this->user();
        $note = $this->task($task);
        $data = $request->validate([
            'column' => ['sometimes', Rule::in(array_keys(Workspace::COLUMNS))],
            'position' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'milestone_id' => ['sometimes', 'nullable', 'integer'],
            'priority' => ['sometimes', 'nullable', Rule::in(self::PRIORITIES)],
            'due' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);
        $projectId = Workspace::prop($note, 'project');
        if (array_key_exists('milestone_id', $data) && $data['milestone_id'] !== null) {
            Milestone::of($user)->where('project_note_id', $projectId)->findOrFail((int) $data['milestone_id']);
        }

        DB::transaction(function () use ($user, $note, $data, $projectId) {
            $props = array_intersect_key($data, ['priority' => 1, 'due' => 1]);
            $card = Card::of($user)->firstOrNew(['task_note_id' => $note->id]);
            $card->user_id = $user->id;
            if (array_key_exists('milestone_id', $data)) {
                $card->milestone_id = $data['milestone_id'];
            }
            if (isset($data['column'])) {
                $from = Workspace::column(Workspace::prop($note, 'status'), $card->column);
                $card->column = $data['column'];
                if (Workspace::STATUS_OF[$data['column']] !== (Workspace::prop($note, 'status') ?? 'Offen')) {
                    $props['status'] = Workspace::STATUS_OF[$data['column']];
                } elseif ($from !== $data['column']) {
                    // Nur die Spalte ändert sich (z. B. In Arbeit → Prüfung): der Kern merkt davon nichts.
                    Activity::record($user->id, $projectId, 'aufgabe_verschoben', $note->id, ['column' => Workspace::COLUMNS[$data['column']]]);
                }
            }
            $card->save();
            if ($props !== []) {
                $this->setProperties($note, $props);
            }
            if (isset($data['position'], $data['column'])) {
                $this->reorder($user, $note, $projectId, $data['column'], $data['position']);
            }
        });

        return back();
    }

    /** Schreibt die Reihenfolge der Spalte neu, mit der Karte an Platz $position. */
    private function reorder(User $user, Note $moved, ?int $projectId, string $column, int $position): void
    {
        $ids = collect((new Workspace($user))->tasksOf($projectId))
            ->where('column', $column)->pluck('id')->reject(fn ($id) => $id === $moved->id)->values()->all();
        array_splice($ids, min($position, count($ids)), 0, [$moved->id]);
        $cards = Card::of($user)->whereIn('task_note_id', $ids)->get()->keyBy('task_note_id');
        foreach ($ids as $i => $id) {
            $card = $cards->get($id) ?? Card::makeFor($user, ['task_note_id' => $id, 'column' => $column]);
            if ($card->position !== $i) {
                $card->position = $i;
                $card->save();
            }
        }
    }

    public function detachTask(int $task): RedirectResponse
    {
        $note = $this->task($task);
        DB::transaction(function () use ($note) {
            $this->setProperties($note, ['project' => null]);
            Card::of($this->user())->where('task_note_id', $note->id)->update(['milestone_id' => null]);
        });

        return back();
    }

    // ── Abhängigkeiten ────────────────────────────────────────────────────

    public function storeDependency(Request $request, int $task): RedirectResponse
    {
        $user = $this->user();
        $blocked = $this->task($task);
        $data = $request->validate(['blocker_id' => ['required', 'integer']]);
        $blocker = $this->task($data['blocker_id']);

        DB::transaction(function () use ($user, $blocker, $blocked) {
            // Sperrt die Abhängigkeiten des Kontos, damit zwei Anfragen nicht gemeinsam einen Kreis schließen.
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $ws = new Workspace($user);
            if ($ws->wouldCycle($blocker->id, $blocked->id)) {
                throw ValidationException::withMessages(['blocker_id' => $blocker->id === $blocked->id
                    ? 'Eine Aufgabe kann sich nicht selbst blockieren.'
                    : 'Das ergäbe einen Kreis: Diese Aufgabe wartet schon (indirekt) auf die andere.']);
            }
            if (isset($ws->dependencyIds[$blocker->id.'.'.$blocked->id])) {
                return;
            }
            Dependency::makeFor($user, ['blocker_note_id' => $blocker->id, 'task_note_id' => $blocked->id]);
            Activity::record($user->id, Workspace::prop($blocked, 'project'), 'abhaengigkeit_hinzugefuegt', $blocked->id);
        });

        return back();
    }

    public function destroyDependency(int $dependency): RedirectResponse
    {
        $user = $this->user();
        $row = Dependency::of($user)->findOrFail($dependency);
        $row->delete();
        $task = $user->notes()->find($row->task_note_id);
        Activity::record($user->id, $task !== null ? Workspace::prop($task, 'project') : null, 'abhaengigkeit_entfernt', $row->task_note_id);

        return back();
    }

    // ── Meilensteine ──────────────────────────────────────────────────────

    /** @return array<string, list<mixed>> */
    private function milestoneRules(bool $update): array
    {
        $sometimes = $update ? ['sometimes'] : [];

        return [
            'title' => [...$sometimes, 'required', 'string', 'max:200'],
            'description' => [...$sometimes, 'nullable', 'string', 'max:2000'],
            'due' => [...$sometimes, 'nullable', 'date_format:Y-m-d'],
            'status' => [...$sometimes, 'nullable', Rule::in(Milestone::STATUSES)],
        ];
    }

    public function storeMilestone(Request $request, int $project): RedirectResponse
    {
        $user = $this->user();
        $note = $this->project($project);
        $data = $request->validate($this->milestoneRules(false), [], ['title' => 'Titel', 'due' => 'Zieldatum']);
        $milestone = Milestone::makeFor($user, [
            ...$data,
            'status' => $data['status'] ?? 'Geplant',
            'project_note_id' => $note->id,
            'position' => (int) Milestone::of($user)->where('project_note_id', $note->id)->max('position') + 1,
        ]);
        Activity::record($user->id, $note->id, 'meilenstein_erstellt', $milestone->id);

        return back();
    }

    public function updateMilestone(Request $request, int $milestone): RedirectResponse
    {
        $user = $this->user();
        $row = Milestone::of($user)->findOrFail($milestone);
        $data = $request->validate($this->milestoneRules(true), [], ['title' => 'Titel', 'due' => 'Zieldatum']);
        $wasReached = $row->status === 'Erreicht';
        $row->fill(array_filter($data, fn ($v, $k) => $k !== 'status' || $v !== null, ARRAY_FILTER_USE_BOTH))->save();
        if (! $wasReached && $row->status === 'Erreicht') {
            Activity::record($user->id, $row->project_note_id, 'meilenstein_erreicht', $row->id);
        }

        return back();
    }

    public function destroyMilestone(int $milestone): RedirectResponse
    {
        Milestone::of($this->user())->findOrFail($milestone)->delete();

        return back();
    }

    // ── Verknüpfte Notizen ────────────────────────────────────────────────

    public function storeLink(Request $request, int $project): RedirectResponse
    {
        $user = $this->user();
        $note = $this->project($project);
        $data = $request->validate(['note_id' => ['required', 'integer', Rule::notIn([$note->id])]]);
        $target = $user->notes()->findOrFail((int) $data['note_id']);
        $link = ['project_note_id' => $note->id, 'note_id' => $target->id];
        if (! ProjectLink::of($user)->where($link)->exists()) {
            ProjectLink::makeFor($user, $link);
            Activity::record($user->id, $note->id, 'notiz_verknuepft', $target->id);
        }

        return back();
    }

    public function destroyLink(int $link): RedirectResponse
    {
        $user = $this->user();
        $row = ProjectLink::of($user)->findOrFail($link);
        $row->delete();
        Activity::record($user->id, $row->project_note_id, 'notiz_entfernt', $row->note_id);

        return back();
    }

    // ── Vorlagen ──────────────────────────────────────────────────────────

    public function storeTemplate(Request $request): RedirectResponse
    {
        $user = $this->user();
        $data = $request->validate([
            'project_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:200'],
        ], [], ['name' => 'Name']);
        $project = $this->project($data['project_id']);
        Template::makeFor($user, ['name' => trim($data['name']), 'data' => Templates::fromProject(new Workspace($user), $project)]);

        return back();
    }

    public function destroyTemplate(int $template): RedirectResponse
    {
        Template::of($this->user())->findOrFail($template)->delete();

        return back();
    }

    // ── Hilfen ────────────────────────────────────────────────────────────

    /** @return list<array{id: string, name: string}> */
    private function templateChoices(User $user): array
    {
        return [
            ...collect(Templates::builtIn())->map(fn ($t, $key) => ['id' => (string) $key, 'name' => $t['name']])->values(),
            ...Template::of($user)->orderBy('name')->get()->map(fn (Template $t) => ['id' => (string) $t->id, 'name' => $t->name]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{tasks: int, milestones: int}
     */
    private function counts(array $data): array
    {
        return ['tasks' => count($data['tasks'] ?? []), 'milestones' => count($data['milestones'] ?? [])];
    }

    /** @return array<int, array<string, mixed>> Verlauf mit Titeln von heute (nichts davon gespeichert) */
    private function activity(User $user, Workspace $ws, ?int $projectId = null): array
    {
        $rows = Activity::of($user)->when($projectId !== null, fn ($q) => $q->where('project_note_id', $projectId))
            ->latest('id')->limit(100)->get();
        $noteIds = $rows->reject(fn (Activity $a) => str_starts_with($a->event, 'meilenstein_'))->pluck('subject_id')
            ->merge($rows->pluck('project_note_id'))->filter()->unique();
        $titles = $user->notes()->whereIn('id', $noteIds)->pluck('title', 'id');

        return $rows->map(fn (Activity $a) => [
            'id' => $a->id,
            'label' => Activity::EVENTS[$a->event] ?? $a->event,
            'event' => $a->event,
            'subject' => str_starts_with($a->event, 'meilenstein_')
                ? $ws->milestones->get($a->subject_id)?->title
                : $titles[$a->subject_id] ?? null,
            'subject_id' => str_starts_with($a->event, 'meilenstein_') ? null : $a->subject_id,
            'project_id' => $a->project_note_id,
            'project_title' => $titles[$a->project_note_id] ?? null,
            'meta' => $a->meta,
            'at' => $a->created_at->toIso8601String(),
        ])->all();
    }
}

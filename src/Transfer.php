<?php

namespace Addons\Projektmanagement;

use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use Addons\Projektmanagement\Models\ProjectLink;
use Addons\Projektmanagement\Models\Template;
use App\Models\Folder;
use App\Models\Note;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Block „projektmanagement“ in Export und Import. Projekte und Aufgaben
 * reisen als Notizen des Kerns mit; hier stehen nur die Zusatzdaten mit
 * Datei-IDs (n12). Der Verlauf wird nicht exportiert.
 */
final class Transfer
{
    /**
     * @param  array<int, string>  $noteRefs
     * @return array<string, mixed>|null
     */
    public static function export(User $user, ?Folder $root, array $noteRefs): ?array
    {
        $ref = fn (int $id) => $noteRefs[$id] ?? null;
        $milestones = Milestone::of($user)->orderBy('id')->get()->filter(fn (Milestone $m) => $ref($m->project_note_id) !== null)->values();
        $index = $milestones->pluck('id')->flip();

        $block = [
            'milestones' => $milestones->map(fn (Milestone $m) => [
                'project' => $ref($m->project_note_id), 'title' => $m->title, 'description' => $m->description,
                'due' => $m->due, 'status' => $m->status, 'position' => $m->position,
            ])->all(),
            'cards' => Card::of($user)->orderBy('id')->get()->filter(fn (Card $c) => $ref($c->task_note_id) !== null)->map(fn (Card $c) => [
                'task' => $ref($c->task_note_id), 'column' => $c->column, 'position' => $c->position,
                'milestone' => $c->milestone_id !== null ? $index[$c->milestone_id] ?? null : null,
            ])->values()->all(),
            'dependencies' => Dependency::of($user)->orderBy('id')->get()
                ->filter(fn (Dependency $d) => $ref($d->blocker_note_id) !== null && $ref($d->task_note_id) !== null)
                ->map(fn (Dependency $d) => ['blocker' => $ref($d->blocker_note_id), 'task' => $ref($d->task_note_id)])->values()->all(),
            'links' => ProjectLink::of($user)->orderBy('id')->get()
                ->filter(fn (ProjectLink $l) => $ref($l->project_note_id) !== null && $ref($l->note_id) !== null)
                ->map(fn (ProjectLink $l) => ['project' => $ref($l->project_note_id), 'note' => $ref($l->note_id)])->values()->all(),
            // Vorlagen gehören zum Konto, nicht zu einem Ordner.
            'templates' => $root === null ? Template::of($user)->orderBy('id')->get()->map(fn (Template $t) => ['name' => $t->name, 'data' => $t->data])->all() : [],
        ];

        return array_filter($block) === [] ? null : $block;
    }

    /**
     * Läuft in der Transaktion des Imports: erst alles prüfen, dann anlegen.
     *
     * @param  array<string, Note>  $notes
     */
    public static function import(User $user, mixed $block, array $notes): void
    {
        $refs = array_keys($notes);
        $validator = Validator::make(is_array($block) ? $block : [], [
            'milestones' => ['present', 'array', 'max:5000'],
            'milestones.*.project' => ['required', 'string', 'in:'.implode(',', $refs)],
            'milestones.*.title' => ['required', 'string', 'max:200'],
            'milestones.*.description' => ['nullable', 'string', 'max:2000'],
            'milestones.*.due' => ['nullable', 'date_format:Y-m-d'],
            'milestones.*.status' => ['required', 'in:'.implode(',', Milestone::STATUSES)],
            'milestones.*.position' => ['nullable', 'integer', 'min:0'],
            'cards' => ['present', 'array', 'max:50000'],
            'cards.*.task' => ['required', 'string', 'distinct', 'in:'.implode(',', $refs)],
            'cards.*.column' => ['required', 'in:'.implode(',', array_keys(Workspace::COLUMNS))],
            'cards.*.position' => ['nullable', 'integer', 'min:0'],
            'cards.*.milestone' => ['nullable', 'integer', 'min:0'],
            'dependencies' => ['present', 'array', 'max:50000'],
            'dependencies.*.blocker' => ['required', 'string', 'in:'.implode(',', $refs)],
            'dependencies.*.task' => ['required', 'string', 'different:dependencies.*.blocker', 'in:'.implode(',', $refs)],
            'links' => ['present', 'array', 'max:50000'],
            'links.*.project' => ['required', 'string', 'in:'.implode(',', $refs)],
            'links.*.note' => ['required', 'string', 'in:'.implode(',', $refs)],
            'templates' => ['present', 'array', 'max:500'],
            'templates.*.name' => ['required', 'string', 'max:200'],
            'templates.*.data' => ['required', 'array'],
            ...Templates::rules('templates.*.data.'),
        ]);
        if ($validator->fails()) {
            throw ValidationException::withMessages(['file' => 'Der Projektmanagement-Block ist ungültig: '.$validator->errors()->first()]);
        }
        $data = $validator->validated();

        $milestones = [];
        foreach ($data['milestones'] as $i => $row) {
            $milestones[$i] = Milestone::makeFor($user, [
                'project_note_id' => $notes[$row['project']]->id, 'title' => $row['title'], 'description' => $row['description'] ?? null,
                'due' => $row['due'] ?? null, 'status' => $row['status'], 'position' => $row['position'] ?? 0,
            ]);
        }
        foreach ($data['cards'] as $row) {
            Card::makeFor($user, [
                'task_note_id' => $notes[$row['task']]->id, 'column' => $row['column'], 'position' => $row['position'] ?? 0,
                'milestone_id' => isset($row['milestone']) ? ($milestones[$row['milestone']]->id ?? null) : null,
            ]);
        }
        // Zyklen in der Datei: die Kante, die einen Kreis schließen würde, fällt weg.
        $ws = new Workspace($user);
        foreach ($data['dependencies'] as $row) {
            $blocker = $notes[$row['blocker']]->id;
            $task = $notes[$row['task']]->id;
            if (! $ws->wouldCycle($blocker, $task) && ! isset($ws->dependencyIds[$blocker.'.'.$task])) {
                Dependency::makeFor($user, ['blocker_note_id' => $blocker, 'task_note_id' => $task]);
                $ws->blocking[$blocker][] = $task;
                $ws->dependencyIds[$blocker.'.'.$task] = 0;
            }
        }
        foreach ($data['links'] as $row) {
            $link = ['project_note_id' => $notes[$row['project']]->id, 'note_id' => $notes[$row['note']]->id];
            if (! ProjectLink::of($user)->where($link)->exists()) {
                ProjectLink::makeFor($user, $link);
            }
        }
        foreach ($data['templates'] as $row) {
            Template::makeFor($user, ['name' => $row['name'], 'data' => $row['data']]);
        }
    }
}

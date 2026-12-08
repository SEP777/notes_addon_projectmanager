<?php

namespace Addons\Projektmanagement;

use Addons\Projektmanagement\Models\Activity;
use Addons\Projektmanagement\Models\Card;
use Addons\Projektmanagement\Models\Dependency;
use Addons\Projektmanagement\Models\Milestone;
use Addons\Projektmanagement\Models\ProjectLink;
use App\Events\NoteDeleted;
use App\Events\NoteSaved;

/**
 * Hört auf die Kern-Ereignisse: Änderungen an Projekten und Aufgaben landen
 * im Verlauf – auch wenn sie in Notes selbst gemacht wurden. Reine
 * Textänderungen (Tippen im Editor) zählen nicht, nur Typ und Eigenschaften.
 */
final class Listeners
{
    public static function saved(NoteSaved $event): void
    {
        $note = $event->note;
        // wasRecentlyCreated bleibt am Objekt stehen; ein Update danach hat Änderungen.
        $created = $note->wasRecentlyCreated && $note->getChanges() === [];
        $old = $created ? [] : (array) $note->getOriginal('properties');
        $oldType = $created ? null : $note->getOriginal('type');
        $new = $note->properties ?? [];
        $changed = $created || $note->wasChanged(['type', 'properties']);
        if (! $changed) {
            return;
        }

        if ($note->type === 'project') {
            $meta = ($old['status'] ?? null) !== ($new['status'] ?? null) && isset($new['status']) ? ['status' => (string) $new['status']] : null;
            Activity::record($note->user_id, $note->id, $oldType === 'project' ? 'projekt_geaendert' : 'projekt_erstellt', $note->id, $meta);

            return;
        }

        $project = $note->type === 'task' ? ($new['project'] ?? null) : null;
        $oldProject = $oldType === 'task' ? ($old['project'] ?? null) : null;
        if ($oldProject !== null && $oldProject !== $project) {
            Activity::record($note->user_id, $oldProject, 'aufgabe_entfernt', $note->id);
        }
        if ($project === null) {
            return;
        }
        $status = $new['status'] ?? null;
        $event = match (true) {
            $oldType !== 'task' => 'aufgabe_erstellt',
            $oldProject !== $project => 'aufgabe_zugeordnet',
            $status === 'Erledigt' && ($old['status'] ?? null) !== 'Erledigt' => 'aufgabe_erledigt',
            default => 'aufgabe_geaendert',
        };
        $meta = ($old['status'] ?? null) !== $status && $status !== null ? ['status' => (string) $status] : null;
        Activity::record($note->user_id, $project, $event, $note->id, $meta);
    }

    /** Notiz gelöscht: alle Zusatzdaten, die an ihr hängen, verschwinden mit. */
    public static function deleted(NoteDeleted $event): void
    {
        $note = $event->note;
        $id = $note->id;
        Card::query()->where('user_id', $note->user_id)->where('task_note_id', $id)->delete();
        Dependency::query()->where('user_id', $note->user_id)
            ->where(fn ($q) => $q->where('task_note_id', $id)->orWhere('blocker_note_id', $id))->delete();
        ProjectLink::query()->where('user_id', $note->user_id)
            ->where(fn ($q) => $q->where('project_note_id', $id)->orWhere('note_id', $id))->delete();
        Milestone::query()->where('user_id', $note->user_id)->where('project_note_id', $id)->delete();

        if ($note->type === 'project') {
            Activity::record($note->user_id, $id, 'projekt_geloescht', $id);
        } elseif ($note->type === 'task' && ($note->properties['project'] ?? null) !== null) {
            Activity::record($note->user_id, $note->properties['project'], 'aufgabe_geloescht', $id);
        }
    }
}

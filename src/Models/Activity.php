<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $project_note_id
 * @property string $event
 * @property int|null $subject_id
 * @property array<string, string>|null $meta
 * @property Carbon $created_at
 */
#[Fillable(['project_note_id', 'event', 'subject_id', 'meta'])]
final class Activity extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_activities';

    public const UPDATED_AT = null;

    public const EVENTS = [
        'projekt_erstellt' => 'Projekt erstellt',
        'projekt_geaendert' => 'Projekt geändert',
        'projekt_geloescht' => 'Projekt gelöscht',
        'aufgabe_erstellt' => 'Aufgabe erstellt',
        'aufgabe_zugeordnet' => 'Aufgabe zugeordnet',
        'aufgabe_entfernt' => 'Aufgabe aus dem Projekt entfernt',
        'aufgabe_geaendert' => 'Aufgabe geändert',
        'aufgabe_erledigt' => 'Aufgabe erledigt',
        'aufgabe_verschoben' => 'Aufgabe verschoben',
        'aufgabe_geloescht' => 'Aufgabe gelöscht',
        'meilenstein_erstellt' => 'Meilenstein erstellt',
        'meilenstein_erreicht' => 'Meilenstein erreicht',
        'abhaengigkeit_hinzugefuegt' => 'Abhängigkeit hinzugefügt',
        'abhaengigkeit_entfernt' => 'Abhängigkeit entfernt',
        'notiz_verknuepft' => 'Notiz verknüpft',
        'notiz_entfernt' => 'Verknüpfung entfernt',
    ];

    /**
     * Schreibt einen Eintrag. $meta nur kurze, sichere Werte (Status, Spalte) – nie Notiztext oder Titel.
     *
     * @param  array<string, string>|null  $meta
     */
    public static function record(int $userId, ?int $projectId, string $event, ?int $subjectId = null, ?array $meta = null): void
    {
        $activity = new self(['project_note_id' => $projectId, 'event' => $event, 'subject_id' => $subjectId, 'meta' => $meta]);
        $activity->user_id = $userId;
        $activity->save();
    }

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }
}

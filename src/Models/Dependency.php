<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Aufgabe task_note_id wird blockiert durch blocker_note_id.
 *
 * @property int $id
 * @property int $user_id
 * @property int $blocker_note_id
 * @property int $task_note_id
 */
#[Fillable(['blocker_note_id', 'task_note_id'])]
final class Dependency extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_dependencies';
}

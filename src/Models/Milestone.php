<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $project_note_id
 * @property string $title
 * @property string|null $description
 * @property string|null $due
 * @property string $status
 * @property int $position
 */
#[Fillable(['project_note_id', 'title', 'description', 'due', 'status', 'position'])]
final class Milestone extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_milestones';

    public const STATUSES = ['Geplant', 'In Bearbeitung', 'Erreicht'];
}

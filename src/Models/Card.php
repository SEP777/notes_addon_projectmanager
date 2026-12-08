<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $task_note_id
 * @property string $column
 * @property int $position
 * @property int|null $milestone_id
 */
#[Fillable(['task_note_id', 'column', 'position', 'milestone_id'])]
final class Card extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_cards';
}

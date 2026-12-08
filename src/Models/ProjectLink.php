<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property int $project_note_id
 * @property int $note_id
 */
#[Fillable(['project_note_id', 'note_id'])]
final class ProjectLink extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_links';
}

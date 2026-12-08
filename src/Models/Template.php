<?php

namespace Addons\Projektmanagement\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property array{tasks: list<array<string, mixed>>, milestones: list<array<string, mixed>>, dependencies: list<array{int, int}>} $data
 */
#[Fillable(['name', 'data'])]
final class Template extends Model
{
    use OwnedByUser;

    protected $table = 'projektmanagement_templates';

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}

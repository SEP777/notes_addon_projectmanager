<?php

namespace Addons\Projektmanagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Jede Abfrage läuft über das Konto; user_id ist nie massenzuweisbar. */
trait OwnedByUser
{
    /** @return Builder<self> */
    public static function of(User $user): Builder
    {
        return self::query()->where('user_id', $user->id);
    }

    /** @param  array<string, mixed>  $attributes */
    public static function makeFor(User $user, array $attributes): self
    {
        $model = new self($attributes);
        $model->user_id = $user->id;
        $model->save();

        return $model;
    }
}

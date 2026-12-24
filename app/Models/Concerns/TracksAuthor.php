<?php

namespace App\Models\Concerns;

use App\Support\CurrentUser;
use Illuminate\Database\Eloquent\Model;

/** Wer eine Zeile angelegt und zuletzt geändert hat (DB-Standard A3a). */
trait TracksAuthor
{
    public static function bootTracksAuthor(): void
    {
        static::creating(function (Model $model): void {
            $id = CurrentUser::id();
            $model->setAttribute('created_by_id', $model->getAttribute('created_by_id') ?? $id);
            $model->setAttribute('updated_by_id', $model->getAttribute('updated_by_id') ?? $id);
        });
        static::updating(function (Model $model): void {
            $model->setAttribute('updated_by_id', CurrentUser::id());
        });
    }
}

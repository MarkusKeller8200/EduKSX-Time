<?php

namespace App\Models\Concerns;

use App\Support\Organization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Jede Zeile gehört einer Organisation (DB-Standard B1): beim Anlegen gesetzt, beim Lesen gefiltert. */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', /** @param Builder<Model> $query */ function (Builder $query): void {
            $query->where($query->qualifyColumn('organization_id'), Organization::id());
        });
        static::creating(function (Model $model): void {
            if ($model->getAttribute('organization_id') === null) {
                $model->setAttribute('organization_id', Organization::id());
            }
        });
    }
}

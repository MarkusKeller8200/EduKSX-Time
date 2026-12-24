<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\TracksAuthor;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Grundlage aller Fachtabellen: UUID v7, Mandant, Historie, Bearbeitungsstand und Urheber:in. Kalendertage («_on»,
 * «valid_from») bleiben Text im Format JJJJ-MM-TT; so vergleichen SQLite und PostgreSQL sie gleich.
 *
 * @property string $id
 * @property string $organization_id
 * @property int $lock_version
 * @property string|null $created_by_id
 * @property string|null $updated_by_id
 */
abstract class TimeModel extends Model
{
    use BelongsToOrganization, HasUuids, OptimisticLocking, RecordsDataChanges, TracksAuthor;

    protected $guarded = [];

    protected $attributes = ['lock_version' => 1];
}

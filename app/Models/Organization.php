<?php

namespace App\Models;

use App\Models\Concerns\TracksAuthor;
use EduKSX\Core\Data\RecordsDataChanges;
use EduKSX\Core\Eloquent\OptimisticLocking;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Schule bzw. Organisation (Mandant); führt später connect.
 *
 * @property string $id
 * @property string $name
 * @property string|null $platform_id
 * @property int $lock_version
 */
class Organization extends Model
{
    use HasUuids, OptimisticLocking, RecordsDataChanges, TracksAuthor;

    protected $guarded = [];

    protected $attributes = ['lock_version' => 1];
}

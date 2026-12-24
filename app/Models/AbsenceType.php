<?php

namespace App\Models;

/**
 * Abwesenheitsart. «is_sensitive» (Krankheit, Unfall): nur Kategorie, keine Bemerkung.
 *
 * @property string $type_key
 * @property string $name
 * @property bool $counts_as_target
 * @property bool $reduces_vacation
 * @property bool $needs_approval
 * @property bool $is_sensitive
 * @property int $sort_order
 * @property bool $is_active
 */
class AbsenceType extends TimeModel
{
    protected function casts(): array
    {
        return [
            'counts_as_target' => 'boolean',
            'reduces_vacation' => 'boolean',
            'needs_approval' => 'boolean',
            'is_sensitive' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}

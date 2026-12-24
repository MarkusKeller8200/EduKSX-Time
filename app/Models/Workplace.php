<?php

namespace App\Models;

/**
 * Arbeitsort der Schule (TIM-F-19). Koordinaten in Millionstelgrad (WGS 84), damit SQLite und PostgreSQL gleich rechnen.
 *
 * @property string $name
 * @property int $latitude_e6
 * @property int $longitude_e6
 * @property int $radius_meters
 * @property bool $is_active
 */
class Workplace extends TimeModel
{
    protected function casts(): array
    {
        return ['latitude_e6' => 'integer', 'longitude_e6' => 'integer', 'radius_meters' => 'integer', 'is_active' => 'boolean'];
    }
}

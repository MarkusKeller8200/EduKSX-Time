<?php

namespace App\Enums;

/** Rolle eines Kontos (KONZEPT-ROLLEN RO1). «Vorgesetzt» ist keine Rolle, sondern folgt aus der Zuordnung (TI7). */
enum Role: string
{
    case Reader = 'reader';
    case Editor = 'editor';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Reader => 'Mitarbeitende',
            self::Editor => 'Schulverwaltung',
            self::Admin => 'Administration',
        };
    }
}

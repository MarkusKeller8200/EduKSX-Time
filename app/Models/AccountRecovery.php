<?php

namespace App\Models;

use App\Enums\RecoveryKind;
use Carbon\CarbonImmutable;

/**
 * Eingriff der Administration in den Zugang eines Kontos, `created_by_id` = handelnde Person (leer = Befehl auf dem
 * Server). Trägt die Vier-Augen-Sperre (App\Auth\Recovery) und wird mit deren Ende gelöscht.
 *
 * @property string $user_id
 * @property RecoveryKind $recovery_kind
 * @property CarbonImmutable $recovered_at
 */
class AccountRecovery extends TimeModel
{
    protected function casts(): array
    {
        return ['recovery_kind' => RecoveryKind::class, 'recovered_at' => 'immutable_datetime'];
    }
}

<?php

namespace App\Time;

use App\Enums\AdjustmentKind;
use App\Models\BalanceAdjustment;
use App\Models\User;

/** Hält den Saldo vor dem Löschen alter Jahre als Vortrag fest; sonst änderte die Löschung den laufenden Saldo. */
final class RetentionCarry
{
    public static function hold(User $user, string $cutoff): void
    {
        $first = $user->workSchedules()->min('valid_from');
        $hasOpening = BalanceAdjustment::query()->where('user_id', $user->id)->where('adjustment_kind', AdjustmentKind::Opening)->where('effective_on', '>=', $cutoff)->exists();
        if ($first === null || $first >= $cutoff || $hasOpening) {
            return;
        }
        BalanceAdjustment::query()->create([
            'user_id' => $user->id,
            'effective_on' => $cutoff,
            'adjustment_kind' => AdjustmentKind::Opening,
            'minutes' => (new TimeAccount($user))->balanceAt(LocalTime::addDays($cutoff, -1)),
            'reason' => 'Vortrag nach Ablauf der Aufbewahrungsfrist',
        ]);
    }
}

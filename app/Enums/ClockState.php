<?php

namespace App\Enums;

/** Zustand der Stempeluhr (KONZEPT-TIME §2). */
enum ClockState: string
{
    case Out = 'out';
    case In = 'in';
    case OnBreak = 'on_break';
    case Forgotten = 'forgotten';

    public function label(): string
    {
        return match ($this) {
            self::Out => 'Nicht eingestempelt',
            self::In => 'Eingestempelt',
            self::OnBreak => 'In der Pause',
            self::Forgotten => 'Gehen fehlt',
        };
    }
}

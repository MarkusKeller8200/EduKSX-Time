<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Ausgehende Ereignisse in derselben Transaktion wie die Änderung. Die Zustellung an connect folgt, sobald es einen
 * Empfänger gibt; bis dahin bleiben die Einträge für die Frist in config/time.php liegen.
 */
final class Outbox
{
    /** @param  array<string, string>  $payload  nur Kennungen, keine Personendaten */
    public static function add(string $type, array $payload): void
    {
        DB::table('outbox_events')->insert([
            'event_id' => (string) Str::uuid7(),
            'organization_id' => Organization::id(),
            'type' => $type,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'occurred_at' => CarbonImmutable::now(),
        ]);
    }
}

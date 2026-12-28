<?php

namespace App\Support;

use App\Mail\AccountNotice;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Mailserver der Schule; ohne ihn verschickt das Modul nichts, und Links werden persönlich übergeben. */
final class MailDelivery
{
    public static function isConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', null, ''], true);
    }

    /** Meldung an die Person, `$address` nur nach einer geänderten E-Mail (bisherige Adresse). Ein Fehler hält nichts auf. */
    public static function notify(User $user, string $event, ?string $url = null, ?string $address = null): void
    {
        if (! self::isConfigured() || $user->isEmergency()) {
            return;
        }
        try {
            Mail::to($address ?? $user->email)->queue((new AccountNotice($event, $url))->afterCommit());
        } catch (Throwable $e) {
            Log::warning('time.account_notice_failed', ['event' => $event, 'exception' => $e::class]);   // nie der Text: er kann die Adresse nennen
        }
    }
}

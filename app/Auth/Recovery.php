<?php

namespace App\Auth;

use App\Enums\RecoveryKind;
use App\Models\AccountRecovery;
use App\Models\User;
use Carbon\CarbonImmutable;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Hilfe bei verlorenem Zugang (KONZEPT-ANMELDUNG §3c). Wer den zweiten Faktor zurücksetzt oder den Link dazu ausgibt, darf
 * innert 24 Stunden nicht auch das Passwort oder die E-Mail desselben Kontos ändern und umgekehrt; wer einem Konto die
 * Administration entzieht, keines von beidem. Wer die Rolle eben erst erhalten hat, wartet 24 Stunden: Sonst ersetzt ein
 * selbst angelegtes Zweitkonto die zweite Person (ZF2, ZF6). Eingriffe auf dem Server sperren für alle.
 */
final class Recovery
{
    private const LOCK_HOURS = 24;

    /** Bricht ab, wenn es für diesen Eingriff eine zweite Person braucht. Das Konto muss dabei gesperrt sein (lockForUpdate). */
    public static function assertAllowed(User $user, User $by, RecoveryKind $kind): void
    {
        $since = now()->subHours(self::LOCK_HOURS);
        if (AccountRecovery::query()->where('user_id', $by->id)->where('recovery_kind', RecoveryKind::AdminGranted)->where('recovered_at', '>', $since)->exists()) {
            throw new ProblemException(409, 'second_person_required', 'Sie haben die Rolle «Administration» erst seit Kurzem. Zugänge zurücksetzen können Sie 24 Stunden danach; bitte solange eine andere Person der Administration fragen.');
        }
        $earlier = AccountRecovery::query()->where('user_id', $user->id)->where('recovered_at', '>', $since)
            ->where(fn (Builder $query) => $query->where('created_by_id', $by->id)->orWhereNull('created_by_id'))
            ->whereNotIn('recovery_kind', [$kind, RecoveryKind::AdminGranted])->latest('recovered_at')->first();
        if ($earlier === null) {
            return;
        }
        $what = match ($earlier->recovery_kind) {
            RecoveryKind::Password => 'das Passwort zurückgesetzt oder die E-Mail geändert',
            RecoveryKind::SecondFactor => 'der zweite Faktor zurückgesetzt',
            default => 'die Rolle «Administration» entzogen',
        };
        $who = $earlier->created_by_id === null ? 'auf dem Server' : 'durch Sie';

        throw new ProblemException(409, 'second_person_required', "Bei diesem Konto wurde in den letzten 24 Stunden {$who} schon {$what}. Bitte eine andere Person der Administration fragen oder morgen nochmals versuchen.");
    }

    /**
     * Darf die Person ihren ersten zweiten Faktor freiwillig mit dem Passwort einrichten? Nicht, solange ein fremder
     * Passwort-Link oder eine fremde Änderung der E-Mail nachwirkt: Sonst übernähme eine einzelne Person der Administration
     * ein Konto, auch mit einem kurzen Wechsel der Rolle (Auflagen 20, 33). Das Anlegen des Kontos zählt nicht.
     */
    public static function mayEnrollWithPassword(User $user): bool
    {
        return ! AccountRecovery::query()->where('user_id', $user->id)->where('recovery_kind', RecoveryKind::Password)
            ->where('recovered_at', '>', self::expiredBefore())->where('recovered_at', '>', CarbonImmutable::instance($user->created_at)->addMinute())->exists();
    }

    /** Offene Links für dieses Konto entwerten, z. B. beim Sperren; nach dem Entsperren gelten sie nicht wieder. */
    public static function invalidateLinks(User $user, User $by): void
    {
        $latest = AccountRecovery::query()->where('user_id', $user->id)->whereIn('recovery_kind', [RecoveryKind::Password, RecoveryKind::SecondFactor])
            ->where('recovered_at', '>', self::expiredBefore())->latest('recovered_at')->first();
        if ($latest !== null) {
            self::record($user, $latest->recovery_kind, $by);
        }
    }

    /**
     * Eingriff merken; ältere Links für dieses Konto gelten danach nicht mehr (SetupLink). Ohne Eintrag in der Historie:
     * Die Angaben sollen mit der Sperre verschwinden, das Sicherheitsprotokoll hält den Vorgang fest.
     */
    public static function record(User $user, RecoveryKind $kind, ?User $by): void
    {
        DB::table('account_recoveries')->insert([
            'id' => (string) Str::uuid7(), 'organization_id' => $user->organization_id, 'user_id' => $user->id, 'recovery_kind' => $kind->value,
            'recovered_at' => now(), 'created_by_id' => $by?->id, 'updated_by_id' => $by?->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public static function latestId(User $user): string
    {
        return (string) AccountRecovery::query()->withoutGlobalScope('organization')->where('user_id', $user->id)->orderByDesc('recovered_at')->orderByDesc('id')->value('id');
    }

    /** Ab hier sind Sperre und Links abgelaufen, die Angaben werden gelöscht. */
    public static function expiredBefore(): CarbonImmutable
    {
        return now()->toImmutable()->subHours(max(self::LOCK_HOURS, (int) config('time.accounts.setup_link_hours')));
    }

    /** TOTP, Passkeys und Wiederherstellungscodes zusammen entfernen (ZF5) und alle Sitzungen beenden (ZF3). */
    public static function resetSecondFactor(User $user, ?User $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $user->update(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null, 'passkey_notice_at' => null]);
            Passkeys::forgetAccount($user->id);
            self::record($user, RecoveryKind::SecondFactor, $by);
            Sessions::endEverywhere($user, $by);
        });
    }
}

<?php

namespace App\Auth;

use App\Models\User;
use App\Support\MailDelivery;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Data\Actor;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;

/**
 * Neue E-Mail eines schon benutzten Kontos (KONZEPT-ANMELDUNG ZF5, PP6; Auflage 55). Bis sie bestätigt ist, gehen Links an die
 * bisherige Adresse: Sonst änderte eine einzelne Person der Administration die Adresse, wartete 7 Tage und setzte sich selbst einen
 * Zugang. Bestätigen kann die Person mit einem zweiten Faktor von vorher oder eine andere Person der Administration.
 */
final class AddressChange
{
    /**
     * Angaben, die zusammen mit der neuen E-Mail gespeichert werden. Das Konto muss gesperrt sein.
     *
     * @return array<string, mixed>
     */
    public static function attributes(User $user, string $email, User $by): array
    {
        $changed = ['email_changed_at' => now()];
        if ($user->last_login_on === null) {
            return $changed;   // vor der ersten Anmeldung ist es eine Korrektur
        }
        if ($email === $user->previous_email) {
            return $changed + self::CONFIRMED;
        }
        if ($by->id === $user->id) {
            return $changed;   // mit dem eigenen zweiten Faktor; eine offene Änderung bleibt offen
        }

        return $changed + [
            'previous_email' => $user->previous_email ?? $user->email,
            'email_unconfirmed_since' => $user->email_unconfirmed_since ?? now(),
            'email_changed_by_id' => $by->id,
        ];
    }

    private const CONFIRMED = ['previous_email' => null, 'email_unconfirmed_since' => null, 'email_changed_by_id' => null];

    /**
     * Kann die Person selbst bestätigen? Nur mit einem Faktor von vorher: Einen späteren könnte sich eingerichtet haben, wer die
     * E-Mail geändert hat. Ein Passkey trägt nur den Tag, darum zählt einer vom Tag der Änderung nicht.
     */
    public static function mayConfirm(User $user): bool
    {
        $since = $user->email_unconfirmed_since;

        return $since !== null && (($user->hasTotp() && $user->two_factor_confirmed_at?->lessThan($since))
            || (Passkeys::available() && DB::table(Passkeys::TABLE)->where('account_id', $user->id)->where('created_on', '<', $since->utc()->toDateString())->exists()));
    }

    /** `$email`: die Adresse, die die Person vor sich hat; eine seither nochmals geänderte bestätigt sie nicht ungesehen. */
    public static function confirmOwn(User $me, string $email): void
    {
        DB::transaction(function () use ($me, $email): void {
            $user = User::query()->lockForUpdate()->findOrFail($me->id);
            self::assertOpen($user);
            if ($user->email !== $email) {
                throw new ProblemException(409, 'changed_meanwhile', 'Die E-Mail wurde inzwischen nochmals geändert. Bitte die Seite neu laden.');
            }
            if (! self::mayConfirm($user)) {
                throw new ProblemException(409, 'second_person_required', 'Ihr zweiter Faktor ist neuer als die Änderung. Bitte die Administration fragen: Eine andere Person als jene, die die E-Mail geändert hat, bestätigt sie.');
            }
            self::confirm($user, new Actor('user', $user->id));
        });
    }

    /** Als andere Person der Administration; das Konto muss gesperrt sein. */
    public static function confirmFor(User $user, User $by): void
    {
        self::assertOpen($user);
        if ($by->id === $user->id || $by->id === $user->email_changed_by_id || Recovery::hasTouched($user, $by)) {
            throw new ProblemException(409, 'second_person_required', 'Bestätigen muss die Person selbst oder jemand aus der Administration, der die E-Mail nicht geändert und den Zugang in den letzten 7 Tagen nicht zurückgesetzt hat.');
        }
        if (Recovery::isNewAdministrator($by, Recovery::LOCK_DAYS * 24)) {
            throw new ProblemException(409, 'second_person_required', 'Bestätigen kann nur, wer die Rolle «Administration» selbst seit mindestens 7 Tagen hat.');
        }
        self::confirm($user, new Actor('user', $by->id));
    }

    /** Auch vom Server aus, wenn es keine andere Person gibt. */
    public static function confirm(User $user, Actor $actor): void
    {
        $previous = $user->previous_email;
        $user->update(self::CONFIRMED);
        LocalLogin::log('account.email_confirmed', $user->organization_id, $actor, ['user_id' => $user->id]);
        MailDelivery::notify($user, 'email_confirmed', address: $previous);
    }

    private static function assertOpen(User $user): void
    {
        if ($user->previous_email === null) {
            throw new ProblemException(409, 'already_confirmed', 'Für dieses Konto ist keine E-Mail zu bestätigen.');
        }
    }
}

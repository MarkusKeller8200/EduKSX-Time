<?php

namespace App\Auth;

use App\Enums\RecoveryKind;
use App\Models\AccountRecovery;
use App\Models\User;
use App\Support\MailDelivery;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\RequestCheck;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Zweiten Faktor zurücksetzen mit eduksx/core: Link per Mail an die Person, einmaliger Code persönlich, Meldung an die
 * Funktionsadresse, zweite Person bei Konten mit erhöhten Rechten (ZF1 bis ZF7, PP6). Der Code ersetzt immer das Passwort: Es
 * nützt niemandem, der es schon kennt. Ohne Mailserver bleibt der Link, den die Administration persönlich übergibt.
 */
final class FactorResets
{
    public function __construct(private readonly AccountManagement $management) {}

    public static function byMail(): bool
    {
        $contact = config('eduksx.account_management.contact');

        return MailDelivery::isConfigured() && is_string($contact) && filter_var($contact, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Zählt das Passwort dieses Kontos erst wieder, wenn der neue Faktor eingerichtet ist (PP6)? Massgebend ist das Konto, nicht der
     * Vorgang im Core: Auch ein Befehl auf dem Server setzt zurück.
     */
    public static function mustUseLink(User $user): bool
    {
        return $user->factor_link_required_at !== null;
    }

    /**
     * @param  RequestCheck|null  $check  wie die Anfrage geprüft ist; bei erhöhten Rechten Pflicht (ZF11)
     * @return array{status: 'pending'|'issued', code: string|null}
     */
    public function request(Request $request, User $user, User $by, ?RequestCheck $check): array
    {
        return $this->guarded($user, [$by->id], $by, fn (): array => $this->management->resetFactor($request, $user->id, withCode: true, check: $check));
    }

    /** Als zweite Person bestätigen; der Code erscheint nur hier. */
    public function confirm(Request $request, string $id, User $by): string
    {
        $reset = FactorReset::query()->where('organization_id', $by->organization_id)->findOrFail($id);
        $user = User::query()->inOrganization()->findOrFail($reset->account_id);

        return $this->guarded($user, array_values(array_filter([$by->id, $reset->requested_by_id])), $by, fn (): array => $this->management->confirmReset($request, $reset->id))['code'];
    }

    public function reject(Request $request, string $id, User $by): void
    {
        $reset = FactorReset::query()->where('organization_id', $by->organization_id)->findOrFail($id);
        self::translated(fn () => $this->management->rejectReset($request, $reset->id));
    }

    /** @return list<array{id: string, name: string, requested_by: string, is_own: bool, expires_at: string}> */
    public function pending(Request $request, User $me): array
    {
        if (! self::byMail()) {
            return [];
        }
        $resets = $this->management->pendingResets($request);
        $names = User::query()->inOrganization()->whereIn('id', $resets->pluck('account_id')->merge($resets->pluck('requested_by_id'))->filter())->pluck('name', 'id');

        return array_values($resets->map(fn (FactorReset $reset): array => [
            'id' => $reset->id,
            'name' => (string) ($names[$reset->account_id] ?? ''),
            'requested_by' => (string) ($names[$reset->requested_by_id] ?? ''),
            'is_own' => $reset->requested_by_id === $me->id,
            'expires_at' => $reset->expires_at->toDateString(),
        ])->all());
    }

    /** Wer gesperrt wird, hat danach nichts mehr in Gang: weder einen Antrag noch einen Code, den die Person kennt. */
    public static function withdrawBy(User $user): void
    {
        FactorReset::query()->whereIn('status', FactorReset::OPEN)
            ->where(fn ($query) => $query->where('requested_by_id', $user->id)->orWhere('confirmed_by_id', $user->id)->orWhere('account_id', $user->id))
            ->update(['status' => 'expired', 'token_hash' => null, 'code_hash' => null]);
    }

    /**
     * Die Vier-Augen-Sperre des Moduls gilt auch hier. Der Eingriff steht mit der Zeilensperre fest, bevor der Core handelt;
     * weist er ab, fällt der Eintrag wieder weg. Der Core braucht seine eigene Transaktion.
     *
     * @template T
     *
     * @param  list<string>  $persons
     * @param  \Closure(): T  $step
     * @return T
     */
    private function guarded(User $user, array $persons, User $by, \Closure $step): mixed
    {
        $entries = DB::transaction(function () use ($user, $persons, $by): array {
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            Recovery::assertAllowed($user, $by, RecoveryKind::SecondFactor);
            Recovery::assertAddressSettled($user);

            return array_map(fn (string $person): string => Recovery::insert($user, RecoveryKind::SecondFactor, $person), $persons);
        });
        $done = fn (): int => FactorReset::query()->where('account_id', $user->id)->whereNotNull('reset_at')->count();
        $before = $done();
        try {
            return self::translated($step);
        } catch (\Throwable $e) {
            if ($done() === $before) {   // nach einem erfolgten Zurücksetzen bleibt die Sperre
                AccountRecovery::query()->whereIn('id', $entries)->delete();
            }

            throw $e;
        }
    }

    /**
     * @template T
     *
     * @param  \Closure(): T  $step
     * @return T
     */
    private static function translated(\Closure $step): mixed
    {
        try {
            return $step();
        } catch (ValidationException $e) {
            throw new ProblemException(409, 'reset_refused', $e->validator->errors()->first());
        }
    }
}

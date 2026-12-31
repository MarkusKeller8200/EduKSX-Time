<?php

namespace App\Http\Controllers\Auth;

use App\Auth\FactorResets;
use App\Auth\Recovery;
use App\Auth\SecondFactor;
use App\Auth\Sessions;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\MailDelivery;
use Closure;
use EduKSX\Core\Auth\PasskeyFailed;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\StepUp;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Passkeys der Person (KONZEPT-ANMELDUNG §3a): anmelden, zweiter Faktor, heikle Aktionen bestätigen, einrichten und
 * verwalten. Prüfung, Speicherung und Protokoll übernimmt eduksx/core; hier stehen nur die Regeln des Moduls. Die
 * Antworten sind JSON, weil der Browser die Aufgabe dazwischen dem Gerät übergibt.
 */
class PasskeyController extends Controller
{
    private const RESPONSE = ['required', 'array'];

    public function loginOptions(Request $request): JsonResponse
    {
        return $this->json($this->guarded(fn (): array => Passkeys::loginOptions($request)));
    }

    /** Anmeldung ohne Passwort; dieselbe Meldung für jeden Fehler, damit sie nichts über Konten verrät (PK6). */
    public function login(Request $request): JsonResponse
    {
        $response = $this->credential($request);
        $id = $this->guarded(fn (): string => Passkeys::login($request, $response, fn (string $id): bool => User::query()->find($id)?->isActive() === true));

        return $this->signIn($request, User::query()->findOrFail($id));
    }

    public function secondFactorOptions(Request $request): JsonResponse
    {
        $user = $this->pending($request);

        return $this->json($this->guarded(fn (): array => Passkeys::secondFactorOptions($request, $user->id)));
    }

    public function secondFactor(Request $request): JsonResponse
    {
        $user = $this->pending($request);
        $response = $this->credential($request);
        $this->guarded(fn () => Passkeys::verifySecondFactor($request, $user->id, $response));

        return $this->signIn($request, $user);
    }

    public function stepUpOptions(Request $request): JsonResponse
    {
        return $this->json($this->guarded(fn (): array => Passkeys::stepUpOptions($request, $this->me())));
    }

    public function stepUp(Request $request): JsonResponse
    {
        $response = $this->credential($request);
        $this->guarded(fn () => Passkeys::confirmStepUp($request, $this->me(), $response));

        return $this->noContent();
    }

    /** Darf die Person einen Passkey hinzufügen? Geprüft wird vor der Aufgabe, ohne sie gibt es keinen Passkey. */
    public function registrationOptions(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            $user = $this->enrolling($request);
        } elseif ($user->hasTwoFactor()) {
            $this->requireFresh($request);
        } elseif ($user->needsTwoFactor() || FactorResets::mustUseLink($user)) {
            throw ProblemException::common(403, 'forbidden', 'Dafür braucht es einen Link der Administration.');
        } elseif (! Recovery::mayEnrollWithPassword($user)) {
            throw ProblemException::common(403, 'forbidden', 'Die Administration hat vor Kurzem Ihr Passwort zurückgesetzt oder Ihre E-Mail geändert. Einen Passkey können Sie 7 Tage danach einrichten.');
        } else {
            $request->validate(['current_password' => ['required', 'string', 'current_password']], ['current_password' => 'Das Passwort stimmt nicht.']);
        }

        // an das Gerät geht nur der Anmeldename, nicht der volle Name
        return $this->json($this->guarded(fn (): array => Passkeys::registrationOptions($request, $user->id, $user->email)));
    }

    public function register(Request $request): JsonResponse
    {
        $isSignedIn = $request->user() instanceof User;
        $user = $isSignedIn ? $this->me() : $this->enrolling($request);
        $response = $this->credential($request);
        $label = (string) $request->validate(['label' => ['required', 'string', 'max:'.Passkeys::LABEL_MAX]])['label'];
        $codes = DB::transaction(function () use ($request, $user, $response, $label, $isSignedIn): ?array {
            // mit Zeilensperre nochmals: Seit der Aufgabe kann die Administration gesperrt oder zurückgesetzt haben
            $current = User::query()->lockForUpdate()->find($user->id);
            $isFirst = $current !== null && ! $current->hasTwoFactor();
            if ($current === null || ! $current->isActive() || ($isSignedIn
                ? $isFirst && (FactorResets::mustUseLink($current) || $current->needsTwoFactor() || ! Recovery::mayEnrollWithPassword($current))
                : SecondFactor::enrollingUser($request) === null)) {
                $this->expired();
            }
            $this->guarded(fn (): array => Passkeys::register($request, $user->id, $response, $label));
            $user->forceFill(['passkey_notice_at' => $isSignedIn ? now() : null, 'factor_link_required_at' => null])->save();
            MailDelivery::notify($user, 'factor_added');

            return $isFirst ? SecondFactor::renewRecoveryCodes($user) : null;
        });
        if ($isSignedIn) {
            SecondFactor::confirm($request, $user);
        } else {
            SecondFactor::signIn($request, $user, true);
        }
        if ($codes !== null) {
            $request->session()->flash('recovery_codes', $codes);
        }

        return $this->json(['redirect' => $codes !== null ? route('two-factor.codes') : route('account')], 201);
    }

    public function rename(Request $request, string $id): JsonResponse
    {
        $label = (string) $request->validate(['label' => ['required', 'string', 'max:'.Passkeys::LABEL_MAX]])['label'];
        $this->guarded(fn () => Passkeys::rename($this->me()->id, $id, $label));

        return $this->noContent();
    }

    /** Entfernen meldet alle anderen Sitzungen und Geräte ab: Der Passkey kann auf einem verlorenen Gerät liegen. */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->requireFresh($request);
        $user = $this->me();
        DB::transaction(function () use ($request, $user, $id): void {
            $this->guarded(fn () => Passkeys::remove($user->id, $id, $user->needsTwoFactor(), $user->hasTotp()));
            if (! $user->hasTwoFactor()) {
                $user->forceFill(['two_factor_recovery_codes' => null, 'passkey_notice_at' => null])->save();
                SecondFactor::forget($request);
            }
            Sessions::endEverywhere($user, $user, $request->session()->getId());
        });

        return $this->noContent();
    }

    /** Die Person kennt alle Passkeys in der Liste; der Hinweis verschwindet. */
    public function acknowledge(): JsonResponse
    {
        $this->me()->update(['passkey_notice_at' => null]);

        return $this->noContent();
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        $user = $this->me();
        abort_unless($user->hasTwoFactor(), 404);
        $this->requireFresh($request);
        $request->session()->flash('recovery_codes', SecondFactor::renewRecoveryCodes($user));

        return $this->json(['redirect' => route('two-factor.codes')], 201);
    }

    private function signIn(Request $request, User $user): JsonResponse
    {
        SecondFactor::signIn($request, $user, true, withPasskey: true);

        return $this->json(['redirect' => SecondFactor::destination($user)]);
    }

    private function pending(Request $request): User
    {
        return SecondFactor::pendingUser($request) ?? $this->expired();
    }

    private function enrolling(Request $request): User
    {
        return SecondFactor::enrollingUser($request) ?? $this->expired();
    }

    private function expired(): never
    {
        throw ProblemException::common(403, 'forbidden', 'Die Anmeldung ist abgelaufen. Bitte neu beginnen.');
    }

    private function requireFresh(Request $request): void
    {
        if (! StepUp::isFresh($request)) {
            throw new ProblemException(423, 'step_up_required', 'Bitte kurz bestätigen, dass Sie es sind.');
        }
    }

    /** Antwort des Geräts als JSON für eduksx/core. */
    private function credential(Request $request): string
    {
        return json_encode($request->validate(['credential' => self::RESPONSE])['credential'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Fehler von eduksx/core ohne Einzelheiten weitergeben; nur was die Person selbst beheben kann, steht im Text.
     *
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private function guarded(Closure $step): mixed
    {
        try {
            return $step();
        } catch (PasskeyFailed $e) {
            [$status, $text] = match ($e->reason) {
                'last_factor' => [409, 'Ihre Aufgabe verlangt einen zweiten Faktor. Richten Sie zuerst einen anderen Passkey ein.'],
                'already_registered' => [409, 'Dieses Gerät hat schon einen Passkey für Ihr Konto.'],
                'label' => [422, 'Bitte eine Bezeichnung mit höchstens 40 Zeichen eingeben.'],
                'unavailable' => [503, 'Passkeys sind hier nicht verfügbar.'],
                default => [422, 'Das hat mit diesem Passkey nicht geklappt. Bitte nochmals versuchen oder einen anderen Weg wählen.'],
            };

            throw new ProblemException($status, 'passkey_'.($status === 422 ? 'failed' : $e->reason), $text);
        }
    }
}

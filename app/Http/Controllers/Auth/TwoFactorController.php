<?php

namespace App\Http\Controllers\Auth;

use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Auth\Recovery;
use App\Auth\SecondFactor;
use App\Auth\SetupLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use EduKSX\Core\Federation\EmergencyAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Zweiter Schritt der Anmeldung: Code eingeben bzw. den zweiten Faktor einrichten (auch freiwillig unter «Konto»). */
class TwoFactorController extends Controller
{
    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = SecondFactor::pendingUser($request);

        return $user?->hasTwoFactor()
            ? Inertia::render('auth/code', [
                'account' => $user->email, 'hasPasskey' => $user->hasPasskey(),
                'hasTotp' => $user->hasTotp() && PasskeyDuty::step($user, withCode: true)->opensSession(),
                'mayRecover' => ! PasskeyDuty::covers($user),
                'maySetUp' => PasskeyDuty::lacksPasskey($user),
            ])
            : redirect()->route('login');
    }

    /** Link der Administration: danach mit dem Passwort anmelden, erst dann wird eingerichtet (ZF5). */
    public function link(Request $request, string $user): RedirectResponse
    {
        $account = SetupLink::account($request, $user, 'two-factor.link');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        SetupLink::openSecondFactor($request, $account);

        return redirect()->route('login')->with('status', 'Bitte mit E-Mail und Passwort anmelden. Danach richten Sie den zweiten Faktor ein.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = SecondFactor::pendingUser($request);
        if ($user === null || ! $user->hasTwoFactor()) {
            return redirect()->route('login');
        }
        if (! PasskeyDuty::step($user, withCode: true)->opensSession()) {
            throw ValidationException::withMessages(['code' => 'Dieses Konto meldet sich nur noch mit dem Passkey an.']);
        }
        $this->attempt($user, function () use ($user, $data): bool {
            $isCorrect = SecondFactor::check($user, (string) $data['code'], allowRecovery: ! PasskeyDuty::covers($user));
            if (! $isCorrect) {
                EmergencyAccess::codeFailed($user);   // Passwort eines Notfallkontos bekannt: Meldung an die Funktionsadressen
            }

            return $isCorrect;
        });
        SecondFactor::signIn($request, $user, true);

        return redirect()->to(SecondFactor::destination($user));
    }

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = self::candidate($request);
        if ($user === null) {
            return redirect()->route($request->user() === null ? 'login' : 'account');
        }
        // in einer offenen Sitzung erst nach dem Passwort, siehe start()
        $secret = SecondFactor::startedSecret($request, $user) ?? ($request->user() === null ? SecondFactor::start($request, $user) : null);

        return Inertia::render('auth/einrichten', [
            'account' => $user->email,
            'secret' => $secret !== null ? trim(chunk_split($secret, 4, ' ')) : null,
            'uri' => $secret !== null ? Totp::uri($secret, $user->email) : null,
            'isRequired' => $user->needsTwoFactor(),
            'needsPassword' => $request->user() !== null,
        ]);
    }

    /** In einer offenen Sitzung zuerst das Passwort: sonst richtet ihn jemand anderes am entsperrten Gerät ein. */
    public function start(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'string', 'current_password']]);
        $user = self::candidate($request);
        if ($user !== null) {
            SecondFactor::start($request, $user);
        }

        return redirect()->route('two-factor.setup');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = self::candidate($request);
        if ($user === null) {
            return redirect()->route('login');
        }
        $codes = null;
        $enable = function () use ($request, $data, &$user, &$codes): bool {
            // mit Zeilensperre nochmals: Seither kann die Administration gesperrt oder zurückgesetzt haben
            User::query()->whereKey($user->id)->lockForUpdate()->value('id');
            $request->user()?->refresh();
            $user = self::candidate($request) ?? throw ValidationException::withMessages(['code' => 'Das Einrichten ist abgelaufen. Bitte neu beginnen.']);

            return ($codes = SecondFactor::enable($request, $user, (string) $data['code'])) !== null;
        };
        $this->attempt($user, fn (): bool => DB::transaction($enable));
        if ($request->user() instanceof User) {
            SecondFactor::confirm($request, $user);
        } else {
            SecondFactor::signIn($request, $user, true);
        }

        return redirect()->route('two-factor.codes')->with('recovery_codes', $codes);
    }

    /** Wiederherstellungscodes einmal anzeigen. */
    public function codes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get('recovery_codes');

        return is_array($codes) && $codes !== [] ? Inertia::render('auth/codes', ['codes' => $codes]) : redirect('/stempeln');
    }

    /**
     * Konto, das den ersten zweiten Faktor einrichten darf: nach einem Link der Administration oder angemeldet und
     * freiwillig. Mit Pflicht genügt das Passwort nicht, sonst übernähme das Konto, wer das Passwort kennt (ZF5).
     */
    private static function candidate(Request $request): ?User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return SecondFactor::enrollingUser($request);
        }

        return ! $user->isActive() || $user->hasTwoFactor() || PasskeyDuty::applies($user) || FactorResets::mustUseLink($user) || $user->needsTwoFactor() || ! Recovery::mayEnrollWithPassword($user) ? null : $user;
    }

    /** @param  \Closure(): bool  $check */
    private function attempt(User $user, \Closure $check): void
    {
        $wait = SecondFactor::blockedFor($user);
        if ($wait > 0) {
            throw ValidationException::withMessages(['code' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }
        if (! $check()) {
            SecondFactor::failed($user);

            throw ValidationException::withMessages(['code' => 'Der Code stimmt nicht. Bitte die Uhrzeit des Handys prüfen und den aktuellen Code eingeben.']);
        }
        SecondFactor::clear($user);
    }
}

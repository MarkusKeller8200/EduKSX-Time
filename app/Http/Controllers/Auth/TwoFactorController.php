<?php

namespace App\Http\Controllers\Auth;

use App\Auth\SecondFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Auth\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Zweiter Schritt der Anmeldung: Code eingeben bzw. den zweiten Faktor einrichten (auch freiwillig unter «Konto»). */
class TwoFactorController extends Controller
{
    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = SecondFactor::pendingUser($request);

        return $user?->hasTwoFactor() ? Inertia::render('auth/code', ['account' => $user->email]) : redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = SecondFactor::pendingUser($request);
        if ($user === null || ! $user->hasTwoFactor()) {
            return redirect()->route('login');
        }
        $this->attempt($user, fn (): bool => SecondFactor::check($user, (string) $data['code']));
        SecondFactor::signIn($request, $user, true);

        return redirect()->intended('/stempeln');
    }

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->candidate($request);
        if ($user === null || $user->hasTwoFactor()) {
            return redirect()->route($user === null ? 'login' : 'account');
        }
        $secret = $user->two_factor_secret ?? SecondFactor::start($user);

        return Inertia::render('auth/einrichten', [
            'account' => $user->email,
            'secret' => trim(chunk_split($secret, 4, ' ')),
            'uri' => Totp::uri($secret, $user->email),
            'isRequired' => $user->needsTwoFactor(),
            'needsPassword' => $request->user() !== null,
        ]);
    }

    public function confirm(Request $request): RedirectResponse
    {
        // In einer offenen Sitzung zuerst das Passwort: sonst richtet ihn jemand anderes am entsperrten Gerät ein
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
            'current_password' => [Rule::requiredIf($request->user() !== null), Rule::when($request->user() !== null, 'current_password')],
        ]);
        $user = $this->candidate($request);
        if ($user === null || $user->hasTwoFactor()) {
            return redirect()->route('login');
        }
        $codes = null;
        $this->attempt($user, function () use ($user, $data, &$codes): bool {
            return ($codes = SecondFactor::enable($user, (string) $data['code'])) !== null;
        });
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

    /** Konto aus dem ersten Schritt der Anmeldung oder die angemeldete Person. */
    private function candidate(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : SecondFactor::pendingUser($request);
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

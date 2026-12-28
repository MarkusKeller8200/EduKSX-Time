<?php

namespace App\Http\Controllers\Auth;

use App\Auth\FactorResets;
use App\Auth\SecondFactor;
use App\Auth\SetupLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\LoginThrottle;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lokale Anmeldung (KONZEPT-ANMELDUNG §3): Passwort, danach der zweite Faktor, wenn eingerichtet.
 * Die Anmeldung mit Passkey steht im PasskeyController.
 * Versuche begrenzt, Texte generisch, Ereignisse im Sicherheitsprotokoll nur mit Kennungen.
 */
class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        Inertia::clearHistory();
        // nur eigene Pfade, z. B. zurück zum Verbinden des Geräts
        $target = $request->query('ziel');
        if (is_string($target) && preg_match('#^/[a-z][a-z0-9/-]*$#', $target) === 1) {
            $request->session()->put('url.intended', url($target));
        }

        return Inertia::render('auth/login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:'.PasswordRules::MAX],
        ]);
        $email = Str::lower(trim((string) $data['email']));
        $wait = LoginThrottle::blockedFor($email, $request->ip());
        if ($wait > 0) {
            LocalLogin::log('login.locked', null, null, ['wait_seconds' => $wait]);

            throw ValidationException::withMessages(['email' => "Zu viele Versuche. Bitte in {$wait} Sekunden nochmals."]);
        }
        $user = User::query()->where('email', $email)->first();
        // auch ohne Konto ein Vergleich, damit die Antwortzeit nichts über Konten verrät
        $isCorrect = Hash::check((string) $data['password'], $user->password ?? self::dummyHash());
        if ($user === null || ! $isCorrect || ! $user->isActive() || ($user->isEmergency() && ! $user->hasTwoFactor())) {
            LoginThrottle::hit($email, $request->ip());
            LocalLogin::log('login.failed', $user?->organization_id, $user !== null ? new Actor('user', $user->id) : null, ['step' => 'password']);

            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        LoginThrottle::clear($email, $request->ip());

        $hasLink = SetupLink::takeSecondFactor($request, $user);
        if ($user->hasTwoFactor() || $hasLink) {
            $request->session()->regenerate();
            SecondFactor::begin($request, $user, mayEnroll: $hasLink);

            return redirect()->route($user->hasTwoFactor() ? 'login.code' : 'two-factor.setup');
        }
        if (FactorResets::mustUseLink($user)) {
            LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'factor_link']);

            throw ValidationException::withMessages(['email' => 'Ihr zweiter Faktor wurde zurückgesetzt. Bitte zuerst den Link der Administration öffnen; ist er abgelaufen, melden Sie sich dort.']);
        }
        // ohne zweiten Faktor nur die eigenen Zeiten (User::roleNames)
        SecondFactor::signIn($request, $user, false);

        return $user->needsTwoFactor()
            ? redirect()->route('account')->with('status', 'Sie sehen nur Ihre eigenen Zeiten, bis Sie den zweiten Faktor eingerichtet haben.')
            : redirect()->to(SecondFactor::destination($user));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Inertia::clearHistory();
        if ($user instanceof User) {
            LocalLogin::log('session.logout', $user->organization_id, new Actor('user', $user->id));
        }

        return redirect()->route('login')->with('status', 'Sie sind abgemeldet.');
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}

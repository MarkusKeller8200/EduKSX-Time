<?php

namespace App\Http\Controllers\Auth;

use App\Auth\FactorResets;
use App\Auth\PasskeyDuty;
use App\Auth\SecondFactor;
use App\Auth\SetupLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Accounts\PasskeySetup;
use EduKSX\Core\Accounts\PasskeyStep;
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
        $user = User::findByEmail($email);
        $email = $user->email ?? $email;   // mit der bisherigen Adresse zählen die Versuche für dasselbe Konto
        $wait = LoginThrottle::blockedFor($email, $request->ip());
        if ($wait > 0) {
            LocalLogin::log('login.locked', null, null, ['wait_seconds' => $wait]);

            throw ValidationException::withMessages(['email' => 'Zu viele Versuche. Bitte in '.($wait > 60 ? (int) ceil($wait / 60).' Minuten' : $wait.' Sekunden').' nochmals. Mit einem Passkey geht es sofort.']);
        }
        // auch ohne Konto ein Vergleich, damit die Antwortzeit nichts über Konten verrät
        $isCorrect = Hash::check((string) $data['password'], $user->password ?? self::dummyHash());
        if ($user === null || ! $isCorrect || ! $user->isActive() || ($user->isEmergency() && ! $user->hasTwoFactor())) {
            LoginThrottle::hit($email, $request->ip(), $user?->id);
            LocalLogin::log('login.failed', $user?->organization_id, $user !== null ? new Actor('user', $user->id) : null, ['step' => 'password']);

            throw ValidationException::withMessages(['email' => 'E-Mail oder Passwort stimmt nicht.']);
        }
        LoginThrottle::clear($email, $request->ip());

        // unter der Passkey-Pflicht öffnet der Link der Administration nichts: Der erste Passkey entsteht nur über den Core (PP10)
        if (SetupLink::takeSecondFactor($request, $user) && ! $user->hasTwoFactor() && ! PasskeyDuty::applies($user)) {
            $request->session()->regenerate();
            SecondFactor::begin($request, $user, mayEnroll: true);

            return redirect()->route('two-factor.setup');
        }
        $step = PasskeyDuty::step($user, withCode: $user->hasTwoFactor());
        if ($step === PasskeyStep::Setup) {
            return $this->setUpPasskey($request, $user, (string) $data['password']);
        }
        if ($step !== PasskeyStep::Link && $user->hasTwoFactor()) {
            $request->session()->regenerate();
            SecondFactor::begin($request, $user);

            return redirect()->route('login.code');
        }
        if ($step === PasskeyStep::Link || FactorResets::mustUseLink($user)) {
            LocalLogin::log('login.failed', $user->organization_id, new Actor('user', $user->id), ['step' => 'factor_link']);

            throw ValidationException::withMessages(['email' => 'Ihr Passwort allein genügt nicht mehr. Bitte den Link aus der Mail oder von der Administration öffnen. Fehlt er oder ist er abgelaufen, melden Sie sich dort.']);
        }
        // ohne zweiten Faktor nur die eigenen Zeiten (User::roleNames)
        SecondFactor::signIn($request, $user, false);

        return $user->needsTwoFactor() && PasskeyDuty::promptUntil($user) === null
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

    /** Keine Sitzung, nur das Einrichten: mit dem Code der Authenticator-App oder, wo keiner besteht, mit einem Link per Mail. */
    private function setUpPasskey(Request $request, User $user, #[\SensitiveParameter] string $password): RedirectResponse
    {
        if (PasskeyDuty::codeProves($user)) {
            $request->session()->regenerate();
            SecondFactor::begin($request, $user);

            return redirect()->route('passkey-setup.start');
        }
        try {
            app(PasskeySetup::class)->requestLink($request, $user->id, $password);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['email' => $e->validator->errors()->first()]);
        }

        return redirect()->route('login')->with('status', PasskeySetupController::sent());
    }

    private static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= Hash::make(bin2hex(random_bytes(16)));
    }
}

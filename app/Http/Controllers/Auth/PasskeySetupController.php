<?php

namespace App\Http\Controllers\Auth;

use App\Auth\PasskeyDuty;
use App\Auth\SecondFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use EduKSX\Core\Accounts\PasskeySetup;
use EduKSX\Core\Auth\Passkeys;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ersten Passkey unter der Passkey-Pflicht einrichten und einen verlorenen ersetzen (KONZEPT-ANMELDUNG §3d PP3, PP6, PP10). Jeder Weg
 * verlangt zwei Dinge; geprüft wird im Core ({@see PasskeySetup}). Danach meldet sich die Person mit dem neuen Passkey an.
 */
class PasskeySetupController extends Controller
{
    use HandlesPasskeys;

    private const CODES = 'passkey_codes';

    public function __construct(private readonly PasskeySetup $setup) {}

    /** Erster Passkey: Passwort und, wenn schon vor der Pflicht eingerichtet, der Code der Authenticator-App. */
    public function start(Request $request): Response|RedirectResponse
    {
        $user = $this->candidate($request);
        if ($user === null) {
            return redirect()->route($request->user() === null ? 'login' : 'account');
        }

        return Inertia::render('auth/passkey-start', ['account' => $user->email, 'needsCode' => PasskeyDuty::codeProves($user)])->toResponse($request);
    }

    public function begin(Request $request): RedirectResponse
    {
        $user = $this->candidate($request);
        if ($user === null) {
            return redirect()->route('login');
        }
        $needsCode = PasskeyDuty::codeProves($user);
        $data = $request->validate(['password' => ['required', 'string', 'max:'.PasswordRules::MAX], ...($needsCode ? ['code' => ['required', 'string', 'max:20']] : [])]);
        if ($needsCode) {
            $this->setup->startWithCode($request, $user->id, (string) $data['password'], (string) $data['code']);
            $this->leave($request);

            return redirect()->route('passkey-setup.form');
        }
        $this->setup->requestLink($request, $user->id, (string) $data['password']);

        return $request->user() !== null ? redirect()->route('account')->with('status', self::sent()) : redirect()->route('login')->with('status', self::sent());
    }

    /** Seite hinter dem Link aus der Mail; nennt nie das Konto. */
    public function link(Request $request, string $token): Response
    {
        $link = $this->setup->inspect($token);
        abort_if($link === null, 403, 'Der Link ist abgelaufen oder wurde schon benutzt.');
        $response = Inertia::render('auth/passkey-link', ['action' => '/konto/passkey-einrichten/'.$token, 'needs' => $link['needs']])->toResponse($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function openLink(Request $request, string $token): RedirectResponse
    {
        $secret = (string) $request->validate(['secret' => ['required', 'string', 'max:'.PasswordRules::MAX]])['secret'];
        try {
            $this->setup->openLink($request, $token, $secret);
        } catch (ValidationException $e) {
            return back()->withErrors(['secret' => $e->validator->errors()->first()]);
        }
        $this->leave($request);

        return redirect()->route('passkey-setup.form');
    }

    public function lost(Request $request): Response
    {
        return Inertia::render('auth/passkey-verloren')->toResponse($request);
    }

    /** Immer dieselbe Antwort: Sie verrät nicht, ob es das Konto gibt. */
    public function requestRecovery(Request $request): RedirectResponse
    {
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'string', 'email', 'max:254']])['email']));
        $this->setup->requestRecovery(self::personId($email));

        return redirect()->route('login')->with('status', 'Gibt es das Konto und noch Wiederherstellungscodes dazu, erhalten Sie in Kürze eine Mail mit einem Link. Kommt keine, melden Sie sich bitte bei der Administration.');
    }

    /** Nach dem Nachweis: Passkey anlegen, höchstens 15 Minuten lang. */
    public function form(Request $request): Response|RedirectResponse
    {
        $pending = $this->setup->pending($request);

        return $pending === null
            ? redirect()->route('login')->with('status', 'Die Einrichtung ist abgelaufen. Bitte neu beginnen.')
            : Inertia::render('auth/passkey-neu', ['needsNewPassword' => $pending['new_password'], 'minimum' => PasswordRules::MIN_WITHOUT_SECOND_FACTOR])->toResponse($request);
    }

    public function options(Request $request): JsonResponse
    {
        return $this->json($this->explained(fn (): array => $this->setup->options($request)));
    }

    public function complete(Request $request): JsonResponse
    {
        $response = $this->credential($request);
        $label = (string) $request->validate(['label' => ['required', 'string', 'max:'.Passkeys::LABEL_MAX]])['label'];
        $needsPassword = $this->setup->pending($request)['new_password'] ?? false;
        $password = $needsPassword ? (string) $request->validate(['password' => ['required', 'string', PasswordRules::rule()]])['password'] : null;
        $done = $this->explained(fn (): array => $this->setup->complete($request, $response, $label, $password));
        User::query()->findOrFail($done['account_id'])->forceFill(['passkey_notice_at' => $done['passkeys'] > 1 ? now() : null])->save();   // andere Passkeys: bei der nächsten Anmeldung prüfen
        $request->session()->flash(self::CODES, $done['recovery_codes']);

        return $this->json(['redirect' => route('passkey-setup.codes')], 201);
    }

    /** Wiederherstellungscodes einmal anzeigen; die Anmeldung folgt danach. */
    public function codes(Request $request): Response|RedirectResponse
    {
        $codes = $request->session()->get(self::CODES);

        return is_array($codes) && $codes !== [] ? Inertia::render('auth/codes', ['codes' => $codes, 'isSignInNext' => true])->toResponse($request) : redirect()->route('login');
    }

    public static function sent(): string
    {
        return 'Wir haben Ihnen einen Link zum Einrichten des Passkeys geschickt. Er gilt 60 Minuten und nur zusammen mit Ihrem Passwort.';
    }

    /** Angemeldete Person während der Frist oder das Konto, dessen Passwort eben stimmte. */
    private function candidate(Request $request): ?User
    {
        $user = $request->user() instanceof User ? $this->me() : SecondFactor::pendingUser($request);

        return $user !== null && PasskeyDuty::lacksPasskey($user) ? $user : null;
    }

    /** Eine offene Sitzung endet: Nach dem Einrichten gilt nur noch die Anmeldung mit dem Passkey. */
    private function leave(Request $request): void
    {
        SecondFactor::forget($request);
        SecondFactor::abandon($request);
        Auth::guard('web')->logout();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $step
     * @return T
     */
    private function explained(Closure $step): mixed
    {
        try {
            return $this->guarded($step);
        } catch (ValidationException $e) {
            throw new ProblemException(409, 'setup_refused', $e->validator->errors()->first());
        }
    }

    private static function personId(string $email): ?string
    {
        $user = User::findByEmail($email);

        return $user?->isEmergency() === false ? $user->id : null;
    }
}

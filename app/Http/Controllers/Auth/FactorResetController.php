<?php

namespace App\Http\Controllers\Auth;

use App\Auth\PasskeyDuty;
use App\Auth\SecondFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use EduKSX\Core\Accounts\AccountManagement;
use EduKSX\Core\Accounts\FactorReset;
use EduKSX\Core\Accounts\PasskeySetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** Seite hinter dem Link aus der Mail: Mit dem persönlich übergebenen Code richtet die Person ihren neuen Faktor ein (PP6). */
class FactorResetController extends Controller
{
    public function show(Request $request, AccountManagement $management, string $token): Response
    {
        abort_if($management->inspect($token) === null, 403, 'Der Link ist abgelaufen oder wurde schon benutzt.');
        $response = Inertia::render('auth/zuruecksetzen', ['action' => '/konto/zweiter-faktor/'.$token])->toResponse($request);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    public function store(Request $request, AccountManagement $management, string $token): RedirectResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $reset = FactorReset::query()->where('token_hash', hash('sha256', $token))->first();
        $user = $reset !== null ? User::query()->find($reset->account_id) : null;
        if ($user !== null && PasskeyDuty::applies($user)) {
            // unter der Pflicht nur ein Passkey, nie ein Code; der Core schliesst den Vorgang erst mit ihm ab
            try {
                app(PasskeySetup::class)->openReset($request, $token, $code);
            } catch (ValidationException) {
                return back()->withErrors(['code' => 'Der Code stimmt nicht, oder der Link ist abgelaufen.']);
            }
            SecondFactor::forget($request);
            Auth::guard('web')->logout();

            return redirect()->route('passkey-setup.form');
        }
        $account = null;
        try {
            // Bis der neue Faktor steht, öffnet das Passwort weiterhin nichts (users.factor_link_required_at)
            $management->completeReset($token, $code, function (string $id) use (&$account): void {
                $account = $id;
            });
        } catch (ValidationException) {
            return back()->withErrors(['code' => 'Der Code stimmt nicht, oder der Link ist abgelaufen.']);
        }
        $user = User::query()->findOrFail((string) $account);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        SecondFactor::begin($request, $user, mayEnroll: true);

        return redirect()->route('two-factor.setup');
    }
}

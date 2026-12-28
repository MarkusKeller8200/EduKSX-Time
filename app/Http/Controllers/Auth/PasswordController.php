<?php

namespace App\Http\Controllers\Auth;

use App\Auth\FactorResets;
use App\Auth\Recovery;
use App\Auth\SecondFactor;
use App\Auth\Sessions;
use App\Auth\SetupLink;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\MailDelivery;
use EduKSX\Core\Auth\LocalLogin;
use EduKSX\Core\Auth\PasswordRules;
use EduKSX\Core\Data\Actor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Passwort setzen über den Einrichtungslink der Administration bzw. ändern unter «Konto». */
class PasswordController extends Controller
{
    public function show(Request $request, string $user): Response
    {
        $account = SetupLink::account($request, $user);

        return Inertia::render('auth/passwort', ['account' => $account->email, 'action' => $request->fullUrl(), 'minimum' => $this->minimum($account)]);
    }

    public function store(Request $request, string $user): RedirectResponse
    {
        [$account, $isNew] = DB::transaction(function () use ($request, $user): array {
            User::query()->whereKey($user)->lockForUpdate()->value('id');   // zuerst sperren: Der Link gilt nur einmal, auch bei zwei gleichzeitigen Anfragen
            $account = SetupLink::account($request, $user);
            $isNew = $account->last_login_on === null;
            $this->change($account, $request->validate(['password' => ['required', 'string', 'confirmed', PasswordRules::rule($account->needsTwoFactor())]])['password']);
            Recovery::passwordSet($account);

            return [$account, $isNew];
        });

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (! $isNew || $account->hasTwoFactor() || FactorResets::mustUseLink($account)) {
            // ein Link allein genügt nie für Passwort und Passkey eines bestehenden Kontos
            return redirect()->route('login')->with('status', 'Passwort gesetzt. Bitte melden Sie sich an.');
        }
        // neues Konto: gleich den Passkey einrichten (KONZEPT-ANMELDUNG PP11)
        SecondFactor::begin($request, $account, mayEnroll: true);

        return redirect()->route('two-factor.setup')->with('status', 'Passwort gesetzt.');
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $this->me();
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:'.PasswordRules::MAX],
            'password' => ['required', 'string', 'confirmed', PasswordRules::rule($user->needsTwoFactor())],
        ]);
        if (! Hash::check((string) $data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Das bisherige Passwort stimmt nicht.']);
        }
        $this->change($user, $data['password'], $request->session()->getId());

        return back()->with('status', 'Passwort geändert. Andere Sitzungen und verbundene Geräte sind abgemeldet.'.($user->hasPasskey() ? ' Passkeys gelten weiter: Bitte prüfen Sie die Liste unten.' : ''));
    }

    /** Ein neues Passwort beendet alle anderen Sitzungen und verbundenen Geräte. */
    private function change(User $user, string $password, ?string $keepSession = null): void
    {
        $user->update(['password' => $password, 'passkey_notice_at' => $user->hasPasskey() ? now() : null]);
        Sessions::endEverywhere($user, $user, $keepSession);
        MailDelivery::notify($user, 'password_changed');
        LocalLogin::log('password.reset', $user->organization_id, new Actor('user', $user->id));
    }

    private function minimum(User $user): int
    {
        return $user->needsTwoFactor() ? PasswordRules::MIN_WITH_SECOND_FACTOR : PasswordRules::MIN_WITHOUT_SECOND_FACTOR;
    }
}

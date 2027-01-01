<?php

namespace App\Http\Controllers\Pages;

use App\Auth\AddressChange;
use App\Auth\PasskeyDuty;
use App\Auth\Recovery;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Absence;
use App\Models\AbsenceType;
use App\Models\AnnualPlan;
use App\Models\AnnualWorkEntry;
use App\Models\BookingCorrection;
use App\Models\BookingType;
use App\Models\DeviceSession;
use App\Models\MonthClosing;
use App\Time\AnnualAccount;
use App\Time\History;
use App\Time\LocalTime;
use App\Time\TimeAccount;
use EduKSX\Core\Auth\Passkeys;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Seiten zu den eigenen Zeiten; ändern lässt sich alles nur über die API. */
class OwnPages extends Controller
{
    public function history(): Response
    {
        return Inertia::render('verlauf', ['history' => History::for($this->me()), 'bookingTypes' => $this->bookingTypes()]);
    }

    public function absences(): Response
    {
        $user = $this->me();
        $year = (int) substr(LocalTime::today(), 0, 4);

        return Inertia::render('abwesenheiten', [
            'absences' => Absence::query()->with('absenceType')->where('user_id', $user->id)->where('valid_until', '>=', ($year - 1).'-01-01')->orderByDesc('valid_from')->limit(200)->get()->map(Present::absence(...))->all(),
            'types' => AbsenceType::query()->where('is_active', true)->orderBy('sort_order')->get()->map(Present::absenceType(...))->all(),
            'vacation' => (new TimeAccount($user))->vacation($year)->toArray(),
        ]);
    }

    public function corrections(Request $request): Response
    {
        $user = $this->me();
        $date = (string) $request->query('tag', LocalTime::today());
        $date = LocalTime::isDate($date) && $date <= LocalTime::today() ? $date : LocalTime::today();

        return Inertia::render('korrekturen', [
            'date' => $date,
            'today' => LocalTime::today(),
            'day' => Present::day((new TimeAccount($user))->day($date)),
            'corrections' => BookingCorrection::query()->where('user_id', $user->id)->orderByDesc('created_at')->limit(50)->get()->map(Present::correction(...))->all(),
            'bookingTypes' => $this->bookingTypes(),
        ]);
    }

    public function month(?string $month = null): Response
    {
        $month ??= substr(LocalTime::today(), 0, 7);

        return Inertia::render('monat', [
            'month' => Present::month((new TimeAccount($this->me()))->month($month.'-01')),
            'currentMonth' => substr(LocalTime::today(), 0, 7),
            'closings' => MonthClosing::query()->where('user_id', $this->me()->id)->orderByDesc('month_on')->limit(24)->get()->map(Present::closing(...))->all(),
            'bookingTypes' => $this->bookingTypes(),
        ]);
    }

    public function annual(Request $request): Response
    {
        $plans = AnnualPlan::query()->where('user_id', $this->me()->id)->orderByDesc('starts_on')->get();
        $plan = $plans->firstWhere('id', $request->query('plan')) ?? $plans->first(fn (AnnualPlan $plan): bool => $plan->starts_on <= LocalTime::today()) ?? $plans->first();

        return Inertia::render('jahr', [
            'plans' => $plans->map(Present::annualPlan(...))->all(),
            'summary' => $plan !== null ? Present::annualSummary(AnnualAccount::summary($plan)) : null,
            'entries' => $plan !== null ? AnnualWorkEntry::query()->where('user_id', $this->me()->id)->whereBetween('worked_on', [$plan->starts_on, $plan->ends_on])->orderByDesc('worked_on')->limit(400)->get()->map(Present::annualEntry(...))->all() : [],
            'today' => LocalTime::today(),
        ]);
    }

    public function account(): Response
    {
        $user = $this->me();
        $schedule = (new TimeAccount($user))->schedule(LocalTime::today());

        return Inertia::render('konto', [
            'account' => Present::user($user),
            'mayConfirmEmail' => AddressChange::mayConfirm($user),
            'needsTwoFactor' => $user->needsTwoFactor(),
            'passkeyDueOn' => PasskeyDuty::promptUntil($user)?->setTimezone(LocalTime::zone())->toDateString(),
            'hasTotp' => $user->hasTotp(),
            'isEnrollmentPaused' => PasskeyDuty::promptUntil($user) === null && ! $user->hasTwoFactor() && ! Recovery::mayEnrollWithPassword($user),
            'passkeys' => Passkeys::forOwner($user->id),
            'isPasskeyNotice' => $user->passkey_notice_at !== null,
            'recoveryCodesLeft' => count($user->two_factor_recovery_codes ?? []),
            'schedule' => $schedule !== null ? Present::schedule($schedule) : null,
            'devices' => DeviceSession::query()->where('user_id', $user->id)->whereNull('revoked_at')->where('expires_at', '>', now())->orderByDesc('created_at')->get()->map(Present::device(...))->all(),
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function bookingTypes(): array
    {
        return BookingType::query()->orderBy('sort_order')->get()->map(Present::bookingType(...))->all();
    }
}

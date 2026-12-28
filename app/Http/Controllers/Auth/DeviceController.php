<?php

namespace App\Http\Controllers\Auth;

use App\Auth\DeviceSessions;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Dieses Gerät fürs Stempeln verbinden (TI4), nach einer normalen Anmeldung. */
class DeviceController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('geraete/verbinden', ['days' => (int) config('time.device.lifetime_days'), 'months' => (int) config('time.device.max_months')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'installation_id' => ['required', 'uuid'],
            'label' => ['required', 'string', 'max:40'],
        ]);
        $cookie = DeviceSessions::connect($this->me(), (string) $data['installation_id'], (string) $data['label']);

        return redirect('/stempeln')->withCookie($cookie);
    }
}

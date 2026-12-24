<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\CurrentUser;
use Closure;
use EduKSX\Core\OrganizationContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Mandant aus dem angemeldeten Konto; ein gesperrtes Konto verliert die Sitzung sofort. */
final class SetOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        CurrentUser::forget();
        $user = $request->user();
        if ($user instanceof User && ! $user->isActive()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $user = null;
        }
        OrganizationContext::set($user instanceof User ? $user->organization_id : null);

        return $next($request);
    }
}

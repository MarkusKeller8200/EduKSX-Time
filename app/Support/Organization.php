<?php

namespace App\Support;

use EduKSX\Core\OrganizationContext;

/**
 * Organisation der laufenden Anfrage: aus dem angemeldeten Konto (Middleware SetOrganization), sonst die Organisation
 * der Instanz (Befehle, Zeitplan). EduKSX-Time läuft je Schule isoliert; die Filterung gilt trotzdem immer (DB B1).
 */
final class Organization
{
    public static function id(): string
    {
        return OrganizationContext::current() ?? self::instanceId();
    }

    public static function instanceId(): string
    {
        return strtolower((string) config('time.organization_id'));
    }
}

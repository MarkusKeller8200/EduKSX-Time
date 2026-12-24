<?php

namespace App\Console\Commands;

use App\Models\AbsenceType;
use App\Models\BookingType;
use App\Models\CalendarDay;
use App\Models\Organization;
use App\Models\WorkingTimeRule;
use App\Push\VapidKeys;
use App\Support\AppVersion;
use App\Support\Organization as CurrentOrganization;
use App\Time\LocalTime;
use App\Time\PublicHolidays;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Grunddaten anlegen; läuft bei jedem Start des Containers und ändert Bestehendes nie. */
class SetUp extends Command
{
    protected $signature = 'time:einrichten';

    protected $description = 'Schule, erste Regel, Buchungs- und Abwesenheitsarten und Feiertage anlegen (wiederholbar)';

    public function handle(): int
    {
        DB::transaction(function (): void {
            $organization = Organization::query()->find(CurrentOrganization::instanceId());
            $organization ??= Organization::query()->create(['id' => CurrentOrganization::instanceId(), 'name' => (string) config('time.organization_name')]);
            $this->components->twoColumnDetail('Schule', $organization->name);

            if (! WorkingTimeRule::query()->exists()) {
                $defaults = (array) config('time.defaults');
                WorkingTimeRule::query()->create(['valid_from' => '2020-01-01', ...array_intersect_key($defaults, array_flip(['daily_target_minutes', 'break_steps', 'undo_seconds', 'max_backdate_days']))]);
            }
            if (! BookingType::query()->exists()) {
                foreach ([['arbeitszeit', 'Arbeitszeit', 'work'], ['homeoffice', 'Homeoffice', 'home']] as $i => [$key, $name, $symbol]) {
                    BookingType::query()->create(['type_key' => $key, 'name' => $name, 'symbol' => $symbol, 'sort_order' => ($i + 1) * 10]);
                }
            }
            if (! AbsenceType::query()->exists()) {
                // Schlüssel, Name, bezieht Ferien, braucht Bewilligung, besonders schützenswert
                $types = [['ferien', 'Ferien', true, true, false], ['krankheit', 'Krankheit', false, false, true], ['unfall', 'Unfall', false, false, true], ['weiterbildung', 'Weiterbildung', false, true, false], ['militaer', 'Militär, Zivildienst, Zivilschutz', false, true, false], ['urlaub', 'Bezahlter Urlaub', false, true, false]];
                foreach ($types as $i => [$key, $name, $reducesVacation, $needsApproval, $isSensitive]) {
                    AbsenceType::query()->create(['type_key' => $key, 'name' => $name, 'counts_as_target' => true, 'reduces_vacation' => $reducesVacation, 'needs_approval' => $needsApproval, 'is_sensitive' => $isSensitive, 'sort_order' => ($i + 1) * 10]);
                }
            }
            $year = (int) substr(LocalTime::today(), 0, 4);
            foreach ([$year, $year + 1] as $target) {
                // nur ein leeres Jahr füllen, sonst käme ein bewusst gelöschter Feiertag zurück
                if (! CalendarDay::query()->whereBetween('starts_on', ["{$target}-01-01", "{$target}-12-31"])->exists()) {
                    PublicHolidays::store($target);
                }
            }
        });
        VapidKeys::ensure();
        // Ausgerollte Version für den Hinweis «Neue Version verfügbar» (resources/js/new-version.tsx)
        File::put(public_path('version.json'), json_encode(AppVersion::current(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n");
        $this->components->info('Eingerichtet.');

        return self::SUCCESS;
    }
}

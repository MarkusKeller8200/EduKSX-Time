<?php

namespace App\Time;

use App\Enums\AdjustmentKind;
use App\Models\BalanceAdjustment;
use App\Models\User;
use App\Models\VacationEntitlement;
use Carbon\CarbonImmutable;
use EduKSX\Core\Problem\ProblemException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Saldo und Ferien zum Stichtag aus der bisherigen Zeiterfassung übernehmen (TI6, Entscheid vom 24.12.2026): eine Zeile
 * je Person, keine alten Buchungen. Zuerst die Vorschau, gespeichert wird nur eine Datei ohne Fehler und dann ganz.
 * Die Datei selbst wird nicht aufbewahrt.
 */
final class OpeningImport
{
    public const COLUMNS = ['E-Mail', 'Stichtag', 'Saldo', 'Ferienanspruch', 'Ferienvortrag'];

    public const MAX_ROWS = 1000;

    private const REASON = 'Übernahme aus der bisherigen Zeiterfassung';

    /**
     * @return list<array{line: int, email: string, user_id: string|null, name: string|null, effective_on: string|null, minutes: int|null, entitlement_days: float|null, carried_over_days: float|null, replaces_entitlement: bool, errors: list<string>}>
     */
    public static function preview(string $csv): array
    {
        $records = self::records($csv);
        $users = User::query()->inOrganization()->whereNull('disabled_at')->whereIn('email', array_map(fn (array $record): string => $record['cells'][0], $records))->get()->keyBy('email');
        $openings = BalanceAdjustment::query()->whereIn('user_id', $users->pluck('id'))->where('adjustment_kind', AdjustmentKind::Opening)->pluck('user_id')->flip();
        $entitlements = VacationEntitlement::query()->whereIn('user_id', $users->pluck('id'))->get(['user_id', 'entitlement_year'])->mapWithKeys(fn (VacationEntitlement $e): array => [$e->user_id.'|'.$e->entitlement_year => true]);
        $seen = [];
        $rows = [];
        foreach ($records as ['line' => $line, 'cells' => [$email, $date, $balance, $entitlement, $carried]]) {
            $user = $users->get($email);
            $on = self::date($date);
            $minutes = self::minutes($balance);
            $days = self::days($entitlement, 0);
            $carriedDays = $carried === '' ? 0.0 : self::days($carried, -100);
            $errors = array_values(array_filter([
                $user === null ? 'Kein aktives Konto mit dieser E-Mail.' : null,
                isset($seen[$email]) ? 'Diese Person steht schon weiter oben.' : null,
                $on === null ? 'Stichtag fehlt oder ist kein Datum, z. B. 01.01.2027.' : null,
                $minutes === null ? 'Saldo ist keine Zeit, z. B. 12:30 oder -3.5.' : null,
                $days === null ? 'Ferienanspruch ist keine Zahl in halben Tagen von 0 bis 100.' : null,
                $carriedDays === null ? 'Ferienvortrag ist keine Zahl in halben Tagen.' : null,
                $user !== null && $openings->has($user->id) ? 'Es gibt schon einen Saldovortrag.' : null,
                $user !== null && $on !== null && MonthLock::isLocked($user->id, $on, '9999-12-31') ? 'Ein Monat ab dem Stichtag ist schon eingereicht oder visiert.' : null,
            ]));
            $seen[$email] = true;
            $rows[] = [
                'line' => $line,
                'email' => $email,
                'user_id' => $user?->id,
                'name' => $user?->name,
                'effective_on' => $on,
                'minutes' => $minutes,
                'entitlement_days' => $days,
                'carried_over_days' => $carriedDays,
                'replaces_entitlement' => $user !== null && $on !== null && $entitlements->has($user->id.'|'.(int) $on),
                'errors' => $errors,
            ];
        }

        return $rows;
    }

    /** @return int Anzahl übernommener Personen */
    public static function save(string $csv): int
    {
        return DB::transaction(function () use ($csv): int {
            $rows = self::preview($csv);
            if (collect($rows)->contains(fn (array $row): bool => $row['errors'] !== [])) {
                throw new ProblemException(409, 'import_has_errors', 'Die Datei enthält Fehler. Es wurde nichts gespeichert.');
            }
            foreach ($rows as $row) {
                BalanceAdjustment::query()->create(['user_id' => $row['user_id'], 'effective_on' => $row['effective_on'], 'adjustment_kind' => AdjustmentKind::Opening, 'minutes' => $row['minutes'], 'reason' => self::REASON]);
                VacationEntitlement::query()->updateOrCreate(
                    ['user_id' => $row['user_id'], 'entitlement_year' => (int) $row['effective_on']],
                    ['entitlement_tenths' => (int) round($row['entitlement_days'] * 10), 'carried_over_tenths' => (int) round($row['carried_over_days'] * 10)],
                );
            }

            return count($rows);
        });
    }

    /** @return list<array{line: int, cells: array{string, string, string, string, string}}> */
    private static function records(string $csv): array
    {
        $lines = preg_split('/\r\n|\r|\n/', (string) preg_replace('/^\x{FEFF}/u', '', $csv)) ?: [];
        $separator = substr_count($lines[0], ';') > 0 ? ';' : ',';
        $read = fn (string $line): array => array_map(fn (?string $cell): string => trim((string) $cell), str_getcsv($line, $separator, '"', ''));
        if (array_slice($read($lines[0]), 0, count(self::COLUMNS)) !== self::COLUMNS) {
            throw self::invalid('Die erste Zeile muss heissen: '.implode(';', self::COLUMNS));
        }
        $records = [];
        foreach (array_slice($lines, 1, null, true) as $index => $line) {
            $cells = $read($line);
            if (implode('', $cells) === '') {
                continue;
            }
            [$email, $date, $balance, $entitlement, $carried] = array_pad($cells, 5, '');
            $records[] = ['line' => $index + 1, 'cells' => [Str::lower($email), $date, $balance, $entitlement, $carried]];
        }
        if ($records === []) {
            throw self::invalid('Die Datei enthält keine Personen.');
        }
        if (count($records) > self::MAX_ROWS) {
            throw self::invalid('Die Datei hat mehr als '.self::MAX_ROWS.' Zeilen. Bitte aufteilen.');
        }

        return $records;
    }

    private static function invalid(string $text): ProblemException
    {
        return ProblemException::common(422, 'validation_failed', $text, [], ['csv' => [$text]]);
    }

    private static function date(string $text): ?string
    {
        foreach (['!Y-m-d' => 'Y-m-d', '!d.m.Y' => 'd.m.Y', '!j.n.Y' => 'j.n.Y'] as $format => $check) {
            $date = CarbonImmutable::canBeCreatedFromFormat($text, $check) ? CarbonImmutable::createFromFormat($format, $text) : null;
            if ($date instanceof CarbonImmutable && $date->format($check) === $text && $date->year >= 2000 && $date->year <= 2100) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** «12:30», «-3:15» oder Stunden mit Punkt bzw. Komma, höchstens 10 000 Stunden. */
    private static function minutes(string $text): ?int
    {
        $text = str_replace(['−', '+', '’', "'", ' '], ['-', '', '', '', ''], $text);
        if (preg_match('/^(-?)(\d{1,5}):([0-5]\d)$/', $text, $match) === 1) {
            $minutes = ((int) $match[2] * 60 + (int) $match[3]) * ($match[1] === '-' ? -1 : 1);
        } elseif (preg_match('/^-?\d{1,5}([.,]\d{1,4})?$/', $text) === 1) {
            $minutes = (int) round((float) str_replace(',', '.', $text) * 60);
        } else {
            return null;
        }

        return abs($minutes) <= 600000 ? $minutes : null;
    }

    private static function days(string $text, int $minimum): ?float
    {
        $text = str_replace([',', '−'], ['.', '-'], $text);
        if (preg_match('/^-?\d{1,3}(\.\d+)?$/', $text) !== 1) {
            return null;
        }
        $days = (float) $text;

        return $days >= $minimum && $days <= 100 && fmod($days * 2, 1.0) === 0.0 ? $days : null;
    }
}

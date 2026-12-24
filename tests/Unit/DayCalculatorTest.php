<?php

namespace Tests\Unit;

use App\Enums\BookingKind;
use App\Time\BookingPoint;
use App\Time\DayCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Dieselben Fälle prüft tests/js/calculate.test.ts für die App. */
final class DayCalculatorTest extends TestCase
{
    /** @return iterable<string, array{0: array<string, mixed>}> */
    public static function cases(): iterable
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/../fixtures/day-calculation.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($fixture['cases'] as $case) {
            yield $case['name'] => [$case];
        }
    }

    /** @param  array<string, mixed>  $case */
    #[DataProvider('cases')]
    public function test_tag(array $case): void
    {
        $points = array_map(fn (array $point): BookingPoint => new BookingPoint(BookingKind::from($point['kind']), (int) strtotime($point['at'])), $case['points']);
        $now = $case['now'] !== null ? (int) strtotime($case['now']) : null;

        $result = DayCalculator::calculate($points, $case['break_steps'], $now);

        $this->assertSame($case['expected'], [
            'present_minutes' => $result->presentMinutes(),
            'stamped_break_minutes' => $result->stampedBreakMinutes(),
            'legal_break_minutes' => $result->legalBreakMinutes(),
            'actual_minutes' => $result->workMinutes(),
            'is_open' => $result->isOpen,
        ]);
        if (isset($case['target'])) {
            $reached = DayCalculator::targetReachedAt($points, $case['break_steps'], $case['target']['minutes'], (int) $now);
            $this->assertSame($case['target']['reached_at'], gmdate('Y-m-d\TH:i:s\Z', (int) $reached));
        }
    }

    public function test_reihenfolge(): void
    {
        $sequence = fn (string ...$kinds): array => array_map(fn (string $kind, int $i): BookingPoint => new BookingPoint(BookingKind::from($kind), $i * 60), $kinds, array_keys($kinds));

        $this->assertTrue(DayCalculator::isValidSequence($sequence('clock_in', 'break_start', 'break_end', 'clock_out', 'clock_in')));
        $this->assertFalse(DayCalculator::isValidSequence($sequence('clock_in', 'clock_in')));
        $this->assertFalse(DayCalculator::isValidSequence($sequence('break_start')));
        $this->assertFalse(DayCalculator::isValidSequence($sequence('clock_in', 'break_end')));
    }
}

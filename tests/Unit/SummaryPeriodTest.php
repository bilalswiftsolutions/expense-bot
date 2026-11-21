<?php

declare(strict_types=1);

use App\Enums\SummaryPeriod;
use Carbon\CarbonImmutable;

/**
 * @return array{0: string, 1: string}
 */
function dates(array $range): array
{
    return [$range[0]->toDateString(), $range[1]->toDateString()];
}

it('covers the period up to today', function (SummaryPeriod $period, array $expected): void {
    $today = CarbonImmutable::parse('2026-11-18');

    expect(dates($period->range($today)))->toBe($expected);
})->with([
    'today' => [SummaryPeriod::Today, ['2026-11-18', '2026-11-18']],
    'this week' => [SummaryPeriod::ThisWeek, ['2026-11-16', '2026-11-18']],
    'this month' => [SummaryPeriod::ThisMonth, ['2026-11-01', '2026-11-18']],
]);

it('compares with the same number of days in the period before', function (SummaryPeriod $period, array $expected): void {
    $today = CarbonImmutable::parse('2026-11-18');

    expect(dates($period->previousRange($today)))->toBe($expected);
})->with([
    'today' => [SummaryPeriod::Today, ['2026-11-17', '2026-11-17']],
    'this week' => [SummaryPeriod::ThisWeek, ['2026-11-09', '2026-11-11']],
    'this month' => [SummaryPeriod::ThisMonth, ['2026-10-01', '2026-10-18']],
]);

it('does not overflow into the next month when the previous month is shorter', function (): void {
    $today = CarbonImmutable::parse('2026-03-31');

    expect(dates(SummaryPeriod::ThisMonth->previousRange($today)))->toBe(['2026-02-01', '2026-02-28']);
});

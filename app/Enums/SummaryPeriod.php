<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;

enum SummaryPeriod: string
{
    case Today = 'today';
    case ThisWeek = 'this_week';
    case ThisMonth = 'this_month';

    public function label(): string
    {
        return match ($this) {
            self::Today => 'Today',
            self::ThisWeek => 'This week',
            self::ThisMonth => 'This month',
        };
    }

    public function previousLabel(): string
    {
        return match ($this) {
            self::Today => 'yesterday',
            self::ThisWeek => 'last week',
            self::ThisMonth => 'last month',
        };
    }

    /**
     * The first and last day of this period, relative to the given local day.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function range(CarbonImmutable $today): array
    {
        return match ($this) {
            self::Today => [$today->startOfDay(), $today->startOfDay()],
            self::ThisWeek => [$today->startOfWeek(), $today->startOfDay()],
            self::ThisMonth => [$today->startOfMonth(), $today->startOfDay()],
        };
    }

    /**
     * The same number of days in the period just before this one, so a
     * half-finished week is compared with the first half of last week.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function previousRange(CarbonImmutable $today): array
    {
        [$start, $end] = $this->range($today);

        return match ($this) {
            self::Today => [$start->subDay(), $end->subDay()],
            self::ThisWeek => [$start->subWeek(), $end->subWeek()],
            self::ThisMonth => [$start->subMonthNoOverflow(), $end->subMonthNoOverflow()],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

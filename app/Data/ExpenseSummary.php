<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\SummaryPeriod;
use Carbon\CarbonImmutable;

/**
 * Spending for one period, compared with the period before it.
 */
final readonly class ExpenseSummary
{
    /**
     * @param  list<CategoryTotal>  $categories  Largest first.
     */
    public function __construct(
        public SummaryPeriod $period,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $currency,
        public float $total,
        public int $count,
        public float $previousTotal,
        public array $categories,
        public ?string $largestDescription = null,
        public ?float $largestAmount = null,
    ) {}

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }

    /**
     * Percentage change against the previous period, or null when there is
     * nothing to compare with.
     */
    public function changePercent(): ?float
    {
        if ($this->previousTotal <= 0.0) {
            return null;
        }

        return round(($this->total - $this->previousTotal) / $this->previousTotal * 100, 1);
    }
}

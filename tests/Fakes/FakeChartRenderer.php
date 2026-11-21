<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\ChartRenderer;
use App\Data\ExpenseSummary;

final class FakeChartRenderer implements ChartRenderer
{
    /** @var list<ExpenseSummary> */
    public array $rendered = [];

    public function __construct(private readonly ?string $png) {}

    public function categoryBreakdown(ExpenseSummary $summary): ?string
    {
        $this->rendered[] = $summary;

        return $summary->isEmpty() ? null : $this->png;
    }
}

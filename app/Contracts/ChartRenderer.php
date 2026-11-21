<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\ExpenseSummary;

interface ChartRenderer
{
    /**
     * Draw spending by category as a PNG image, or return null when the
     * chart could not be produced. A missing chart must never stop a reply.
     */
    public function categoryBreakdown(ExpenseSummary $summary): ?string;
}

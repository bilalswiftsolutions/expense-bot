<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ExpenseCategory;
use Carbon\CarbonImmutable;

/**
 * One expense the AI found in a message, after it has been validated.
 */
final readonly class ParsedExpense
{
    public function __construct(
        public string $description,
        public string $amount,
        public ExpenseCategory $category,
        public CarbonImmutable $spentOn,
    ) {}
}

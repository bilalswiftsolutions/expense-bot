<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\ExpenseCategory;

final readonly class CategoryTotal
{
    public function __construct(
        public ExpenseCategory $category,
        public float $total,
        public int $count,
    ) {}
}

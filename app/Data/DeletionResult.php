<?php

declare(strict_types=1);

namespace App\Data;

/**
 * How many expenses a deletion removes (or would remove) and their total.
 */
final readonly class DeletionResult
{
    public function __construct(
        public int $count,
        public float $total,
    ) {}

    public function isEmpty(): bool
    {
        return $this->count === 0;
    }
}

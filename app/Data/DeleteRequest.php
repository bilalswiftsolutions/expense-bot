<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DeleteScope;
use Carbon\CarbonImmutable;

/**
 * A validated request to delete expenses. For an item, the words and the
 * optional amount identify it; for a month, the first day of that month.
 */
final readonly class DeleteRequest
{
    public function __construct(
        public DeleteScope $scope,
        public ?string $description = null,
        public ?string $amount = null,
        public ?CarbonImmutable $month = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\MessageIntent;
use App\Enums\SummaryPeriod;

/**
 * The validated result of one AI call: what the user wants and the data
 * needed to do it, plus how many tokens the call used.
 *
 * statedTotal is the overall total the user wrote in the message, if any,
 * so the code can check it against the items. truncated means the message
 * or the list of items was longer than the safety limits and was cut.
 */
final readonly class InterpretedMessage
{
    /**
     * @param  list<ParsedExpense>  $expenses
     */
    public function __construct(
        public MessageIntent $intent,
        public array $expenses = [],
        public ?SummaryPeriod $period = null,
        public ?string $clarification = null,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public ?DeleteRequest $delete = null,
        public ?string $statedTotal = null,
        public bool $truncated = false,
    ) {}
}

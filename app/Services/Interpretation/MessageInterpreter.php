<?php

declare(strict_types=1);

namespace App\Services\Interpretation;

use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Data\DeleteRequest;
use App\Data\InterpretedMessage;
use App\Data\ParsedExpense;
use App\Enums\DeleteScope;
use App\Enums\ExpenseCategory;
use App\Enums\MessageIntent;
use App\Enums\SummaryPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Str;
use Throwable;

/**
 * The only place the application talks to the AI model.
 *
 * It sends the user's message to the interpreter agent, then checks every
 * value that comes back before the rest of the app is allowed to use it.
 * AI output is untrusted input: the schema makes the shape reliable, but the
 * values still need the same validation a web form would get.
 */
final readonly class MessageInterpreter
{
    /**
     * @param  array{provider: ?string, model: ?string, timeout: int}  $settings
     * @param  array{message_characters: int, expenses_per_message: int, max_amount: int, max_days_in_past: int}  $limits
     */
    public function __construct(
        #[Config('expenses.interpreter')] private array $settings,
        #[Config('expenses.limits')] private array $limits,
    ) {}

    public function interpret(User $user, string $text): InterpretedMessage
    {
        $today = $user->localToday();

        $text = trim($text);
        $tooLong = mb_strlen($text) > $this->limits['message_characters'];

        $response = ExpenseMessageInterpreter::make()->prompt(
            $this->buildPrompt($user, $today, $text),
            provider: $this->settings['provider'] ?: null,
            model: $this->settings['model'] ?: null,
            timeout: $this->settings['timeout'],
        );

        $intent = MessageIntent::tryFrom((string) ($response['intent'] ?? '')) ?? MessageIntent::Unknown;
        $items = $intent === MessageIntent::LogExpenses && is_array($response['expenses'] ?? null) ? $response['expenses'] : [];

        return new InterpretedMessage(
            intent: $intent,
            expenses: $this->validExpenses($items, $today),
            period: $intent === MessageIntent::ShowSummary
                ? SummaryPeriod::tryFrom((string) ($response['period'] ?? '')) ?? SummaryPeriod::ThisMonth
                : null,
            clarification: $this->cleanText($response['clarification'] ?? null, 300),
            inputTokens: $response->usage->inputTokens,
            outputTokens: $response->usage->outputTokens,
            delete: $intent === MessageIntent::DeleteExpenses
                ? $this->validDeleteRequest(
                    $response['delete_scope'] ?? null,
                    $response['delete_description'] ?? null,
                    $response['delete_amount'] ?? null,
                    $response['delete_month'] ?? null,
                    $today,
                )
                : null,
            statedTotal: $intent === MessageIntent::LogExpenses ? $this->validAmount($response['stated_total'] ?? null) : null,
            truncated: $intent === MessageIntent::LogExpenses
                && ($tooLong || count($items) > $this->limits['expenses_per_message']),
        );
    }

    /**
     * The date and currency change per request, so they go in the prompt and
     * not in the agent's instructions. The instructions then stay identical
     * for every call.
     */
    private function buildPrompt(User $user, CarbonImmutable $today, string $text): string
    {
        $message = Str::limit($text, $this->limits['message_characters'], '');

        return <<<PROMPT
        Today is {$today->format('l')} {$today->toDateString()} in the user's timezone ({$user->timezone}).
        The user's currency is {$user->currency}.

        Message:
        <message>
        {$message}
        </message>
        PROMPT;
    }

    /**
     * @param  array<mixed>  $items
     * @return list<ParsedExpense>
     */
    private function validExpenses(array $items, CarbonImmutable $today): array
    {
        $expenses = [];

        foreach (array_slice($items, 0, $this->limits['expenses_per_message']) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $description = $this->cleanText($item['description'] ?? null, 120);
            $amount = $this->validAmount($item['amount'] ?? null);

            if ($description === null || $amount === null) {
                continue;
            }

            $expenses[] = new ParsedExpense(
                description: $description,
                amount: $amount,
                category: ExpenseCategory::tryFrom((string) ($item['category'] ?? '')) ?? ExpenseCategory::Other,
                spentOn: $this->validDate($item['date'] ?? null, $today),
            );
        }

        return $expenses;
    }

    /**
     * A delete request without a usable target becomes null, and the reply
     * asks the user to say what to delete. A month that is missing, invalid
     * or in the future means the current month; the user still has to
     * confirm before anything is removed, and the confirmation names it.
     */
    private function validDeleteRequest(mixed $scope, mixed $description, mixed $amount, mixed $month, CarbonImmutable $today): ?DeleteRequest
    {
        $scope = DeleteScope::tryFrom((string) $scope);
        $words = $this->cleanText($description, 120);

        return match ($scope) {
            DeleteScope::Item => $words === null
                ? null
                : new DeleteRequest($scope, description: $words, amount: $this->validAmount($amount)),
            DeleteScope::Month => new DeleteRequest($scope, month: $this->validMonth($month, $today)),
            DeleteScope::All => new DeleteRequest($scope),
            null => null,
        };
    }

    private function validMonth(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        $current = $today->startOfMonth();

        if (! is_string($value) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value)) {
            return $current;
        }

        $month = CarbonImmutable::createFromFormat('!Y-m-d', $value.'-01', $today->getTimezone());

        return $month === null || $month->greaterThan($current) ? $current : $month;
    }

    private function validAmount(mixed $value): ?string
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $amount = round((float) $value, 2);

        if ($amount <= 0 || $amount > $this->limits['max_amount']) {
            return null;
        }

        return number_format($amount, 2, '.', '');
    }

    /**
     * A date the model returns is only accepted when it is a real calendar
     * day, not in the future and not unreasonably old. Anything else falls
     * back to today.
     */
    private function validDate(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $today;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
        } catch (Throwable) {
            return $today;
        }

        if ($date === null || $date->toDateString() !== $value) {
            return $today;
        }

        if ($date->greaterThan($today) || $date->lessThan($today->subDays($this->limits['max_days_in_past']))) {
            return $today;
        }

        return $date;
    }

    private function cleanText(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $text = Str::limit(Str::squish($value), $limit, '…', preserveWords: true);

        return $text === '' ? null : $text;
    }
}

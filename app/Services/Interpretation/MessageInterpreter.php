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
use Closure;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Concurrency;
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
     * @param  array{provider: ?string, model: ?string, timeout: int, chunk_lines: int, parallel: int}  $settings
     * @param  array{message_characters: int, expenses_per_message: int, max_amount: int, max_days_in_past: int}  $limits
     */
    public function __construct(
        #[Config('expenses.interpreter')] private array $settings,
        #[Config('expenses.limits')] private array $limits,
    ) {}

    /**
     * A short message is one AI call. A long list is split into blocks of
     * lines that are read at the same time, and the answers are merged: one
     * model call writing 1,000 items would take minutes, while blocks of 40
     * lines take seconds each.
     */
    public function interpret(User $user, string $text): InterpretedMessage
    {
        $today = $user->localToday();

        $text = trim($text);
        $tooLong = mb_strlen($text) > $this->limits['message_characters'];

        $parts = $this->split(Str::limit($text, $this->limits['message_characters'], ''));
        $isList = count($parts) > 1;

        $answers = $this->ask(array_map(
            fn (int $index): string => $this->buildPrompt($user, $today, $parts[$index], $isList ? [$index + 1, count($parts)] : null),
            array_keys($parts),
        ));

        $logged = $isList ? $answers : array_values(array_filter(
            $answers,
            fn (array $answer): bool => ($answer['data']['intent'] ?? null) === MessageIntent::LogExpenses->value,
        ));

        $response = $answers[0]['data'];
        $intent = $isList
            ? MessageIntent::LogExpenses
            : MessageIntent::tryFrom((string) ($response['intent'] ?? '')) ?? MessageIntent::Unknown;

        $items = $intent === MessageIntent::LogExpenses
            ? array_merge(...array_map(
                fn (array $answer): array => is_array($answer['data']['expenses'] ?? null) ? array_values($answer['data']['expenses']) : [],
                $logged,
            ))
            : [];

        return new InterpretedMessage(
            intent: $intent,
            expenses: $this->validExpenses($items, $today),
            period: $intent === MessageIntent::ShowSummary
                ? SummaryPeriod::tryFrom((string) ($response['period'] ?? '')) ?? SummaryPeriod::ThisMonth
                : null,
            clarification: $this->mergedClarification($intent === MessageIntent::LogExpenses ? $logged : [$answers[0]]),
            inputTokens: array_sum(array_column($answers, 'input')),
            outputTokens: array_sum(array_column($answers, 'output')),
            delete: $intent === MessageIntent::DeleteExpenses
                ? $this->validDeleteRequest(
                    $response['delete_scope'] ?? null,
                    $response['delete_description'] ?? null,
                    $response['delete_amount'] ?? null,
                    $response['delete_month'] ?? null,
                    $today,
                )
                : null,
            statedTotal: $intent === MessageIntent::LogExpenses ? $this->statedTotal($logged) : null,
            truncated: $intent === MessageIntent::LogExpenses
                && ($tooLong || count($items) > $this->limits['expenses_per_message']),
        );
    }

    /**
     * One call to the model. Static and given only plain values, so it can
     * also run in a separate process when blocks are read at the same time.
     *
     * @param  array{provider: ?string, model: ?string, timeout: int}  $settings
     * @return array{data: array<string, mixed>, input: int, output: int}
     */
    public static function request(string $prompt, array $settings): array
    {
        $response = ExpenseMessageInterpreter::make()->prompt(
            $prompt,
            provider: $settings['provider'] ?: null,
            model: $settings['model'] ?: null,
            timeout: $settings['timeout'],
        );

        return [
            'data' => $response->toArray(),
            'input' => $response->usage->inputTokens,
            'output' => $response->usage->outputTokens,
        ];
    }

    /**
     * One model call wrapped for a separate process. The closure is sent to
     * that process as source code, so it must be a plain static closure with
     * explicit "use" values: a nested arrow function is not rebuilt correctly.
     *
     * @param  array{provider: ?string, model: ?string, timeout: int}  $settings
     */
    public static function task(string $prompt, array $settings): Closure
    {
        return static function () use ($prompt, $settings): array {
            return MessageInterpreter::request($prompt, $settings);
        };
    }

    /**
     * Runs the prompts, several at a time, and returns the answers in the
     * same order as the prompts.
     *
     * @param  list<string>  $prompts
     * @return non-empty-list<array{data: array<string, mixed>, input: int, output: int}>
     */
    private function ask(array $prompts): array
    {
        $settings = $this->settings;

        if (count($prompts) === 1) {
            return [self::request($prompts[0], $settings)];
        }

        $answers = [];

        foreach (array_chunk($prompts, max(1, $settings['parallel']), preserve_keys: true) as $batch) {
            $answers += Concurrency::run(
                array_map(fn (string $prompt): Closure => self::task($prompt, $settings), $batch),
                $settings['timeout'] + 15,
            );
        }

        ksort($answers);

        /** @var non-empty-list<array{data: array<string, mixed>, input: int, output: int}> */
        return array_values($answers);
    }

    /**
     * Splits a long message into blocks of whole lines, each with at most
     * chunk_lines non-empty lines. A message up to that size stays in one piece.
     *
     * @return non-empty-list<string>
     */
    private function split(string $text): array
    {
        $size = max(1, $this->settings['chunk_lines']);
        $blocks = [];
        $current = [];
        $filled = 0;

        foreach (preg_split('/\R/u', $text) ?: [$text] as $line) {
            $current[] = $line;

            if (trim($line) !== '' && ++$filled === $size) {
                $blocks[] = implode("\n", $current);
                $current = [];
                $filled = 0;
            }
        }

        if ($filled > 0 || $blocks === []) {
            $blocks[] = implode("\n", $current);
        }

        return $blocks;
    }

    /**
     * The total the user wrote usually sits on the last line, so the last
     * block that reports one wins.
     *
     * @param  list<array{data: array<string, mixed>, input: int, output: int}>  $answers
     */
    private function statedTotal(array $answers): ?string
    {
        $limit = $this->limits['max_amount'] * $this->limits['expenses_per_message'];

        $totals = array_values(array_filter(array_map(
            fn (array $answer): ?string => $this->validAmount($answer['data']['stated_total'] ?? null, $limit),
            $answers,
        )));

        return $totals === [] ? null : $totals[count($totals) - 1];
    }

    /**
     * @param  list<array{data: array<string, mixed>, input: int, output: int}>  $answers
     */
    private function mergedClarification(array $answers): ?string
    {
        $notes = array_unique(array_filter(array_map(
            fn (array $answer): ?string => $this->cleanText($answer['data']['clarification'] ?? null, 300),
            $answers,
        )));

        return $this->cleanText(implode(' ', $notes), 300);
    }

    /**
     * The date and currency change per request, so they go in the prompt and
     * not in the agent's instructions. The instructions then stay identical
     * for every call.
     */
    /**
     * @param  ?array{0: int, 1: int}  $part  which block of a long list this is, and how many there are
     */
    private function buildPrompt(User $user, CarbonImmutable $today, string $text, ?array $part = null): string
    {
        $context = $part === null ? '' : <<<CONTEXT

        This is part {$part[0]} of {$part[1]} of one long list of expenses the user sent. The intent is log_expenses. Return every priced line in this part. In clarification, mention only lines without a price, otherwise use null.

        CONTEXT;

        return <<<PROMPT
        Today is {$today->format('l')} {$today->toDateString()} in the user's timezone ({$user->timezone}).
        The user's currency is {$user->currency}.
        {$context}
        Message:
        <message>
        {$text}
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

    /**
     * A positive amount up to the limit for one expense, or up to $max when
     * given (the total of a whole list may be far above one item's limit).
     */
    private function validAmount(mixed $value, ?int $max = null): ?string
    {
        if (! is_int($value) && ! is_float($value) && ! (is_string($value) && is_numeric($value))) {
            return null;
        }

        $amount = round((float) $value, 2);

        if ($amount <= 0 || $amount > ($max ?? $this->limits['max_amount'])) {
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

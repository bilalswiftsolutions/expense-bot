<?php

declare(strict_types=1);

use App\Actions\HandleIncomingMessage;
use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Models\IncomingMessage;
use App\Models\User;
use App\Services\Interpretation\MessageInterpreter;
use Carbon\CarbonImmutable;
use Laravel\SerializableClosure\SerializableClosure;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Karachi'));

    fakeCharts();

    $this->user = User::factory()->create(['currency' => 'PKR', 'timezone' => 'Asia/Karachi']);
});

/**
 * Stands in for the model: reads "name price" lines and a "Total N" line
 * from whatever block of the message it is given.
 */
function fakeLineReader(): Closure
{
    return function (string $prompt): array {
        preg_match('/<message>(.*)<\/message>/s', $prompt, $match);

        $expenses = [];
        $total = null;

        foreach (preg_split('/\R/', trim($match[1] ?? '')) as $line) {
            if (preg_match('/^Total ([\d,]+)$/', trim($line), $found)) {
                $total = (int) str_replace(',', '', $found[1]);
            } elseif (preg_match('/^(.+) (\d+)$/', trim($line), $found)) {
                $expenses[] = ['description' => $found[1], 'amount' => (int) $found[2], 'category' => 'groceries', 'date' => null];
            }
        }

        return interpretation(['expenses' => $expenses, 'stated_total' => $total]);
    };
}

/**
 * @return array{0: string, 1: int}
 */
function longList(int $items): array
{
    $lines = ['November', ''];
    $sum = 0;

    foreach (range(1, $items) as $i) {
        $price = 50 + ($i * 7) % 950;
        $sum += $price;
        $lines[] = "Sabzi item {$i} {$price}";

        if ($i % 5 === 0) {
            $lines[] = '';
        }
    }

    $lines[] = 'Total '.number_format($sum);

    return [implode("\n", $lines), $sum];
}

it('reads a list of more than 1,000 items in blocks and saves every one', function (): void {
    [$text, $sum] = longList(1_050);

    ExpenseMessageInterpreter::fake(fakeLineReader());

    $reply = app(HandleIncomingMessage::class)
        ->handle(IncomingMessage::factory()->for($this->user)->create(['body' => $text]))
        ->text;

    expect($this->user->expenses()->count())->toBe(1_050)
        ->and((float) $this->user->expenses()->sum('amount'))->toBe((float) $sum)
        ->and($this->user->expenses()->orderBy('id')->first()->description)->toBe('Sabzi item 1')
        ->and($this->user->expenses()->orderByDesc('id')->first()->description)->toBe('Sabzi item 1050');

    expect($reply)
        ->toContain('Saved 1050 expenses')
        ->toContain('✅ Matches your total of '.number_format($sum, 2).' PKR')
        ->toContain('Too many to list one by one. By category:')
        ->toContain('🛒 Groceries: '.number_format($sum, 2).' PKR (1050 expenses, 100%)')
        ->not->toContain('• Sabzi item')
        ->not->toContain('not saved')
        ->and(mb_strlen($reply))->toBeLessThan(4096);

    ExpenseMessageInterpreter::assertPromptedTimes(27);
});

it('sends every line to the model exactly once, in blocks of whole lines', function (): void {
    [$text] = longList(85);

    ExpenseMessageInterpreter::fake(fakeLineReader());

    app(HandleIncomingMessage::class)->handle(IncomingMessage::factory()->for($this->user)->create(['body' => $text]));

    ExpenseMessageInterpreter::assertPromptedTimes(3);

    foreach ([1, 40, 41, 80, 81, 85] as $i) {
        ExpenseMessageInterpreter::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, "Sabzi item {$i} "));
    }

    expect($this->user->expenses()->pluck('description')->unique()->count())->toBe(85);
});

it('checks a list total above the one-item limit', function (): void {
    $lines = array_map(fn (int $i): string => "Kiraya {$i} 900000", range(1, 45));
    $lines[] = 'Total 40,500,000';

    ExpenseMessageInterpreter::fake(fakeLineReader());

    $reply = app(HandleIncomingMessage::class)
        ->handle(IncomingMessage::factory()->for($this->user)->create(['body' => implode("\n", $lines)]))
        ->text;

    expect($reply)->toContain('✅ Matches your total of 40,500,000.00 PKR');
});

it('tells each block it is part of one long list, and keeps its items whatever intent it reports', function (): void {
    [$text] = longList(85);

    ExpenseMessageInterpreter::fake(function (string $prompt): array {
        $answer = fakeLineReader()($prompt);

        return str_contains($prompt, 'part 2 of 3')
            ? [...$answer, 'intent' => 'delete_expenses', 'clarification' => 'I have deleted all expenses for November.']
            : $answer;
    });

    $reply = app(HandleIncomingMessage::class)
        ->handle(IncomingMessage::factory()->for($this->user)->create(['body' => $text]))
        ->text;

    foreach ([1, 2, 3] as $part) {
        ExpenseMessageInterpreter::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, "This is part {$part} of 3 of one long list of expenses"));
    }

    expect($this->user->expenses()->count())->toBe(85)
        ->and($reply)->toContain('Saved 85 expenses');
});

it('builds tasks that still work after being sent to another process', function (): void {
    ExpenseMessageInterpreter::fake([interpretation(['expenses' => [['description' => 'chai', 'amount' => 50, 'category' => 'food', 'date' => null]]])]);

    $task = MessageInterpreter::task('<message>chai 50</message>', ['provider' => null, 'model' => null, 'timeout' => 30]);
    $rebuilt = unserialize(serialize(new SerializableClosure($task)))->getClosure();

    $answer = $rebuilt();

    expect($answer['data']['expenses'][0]['description'])->toBe('chai')
        ->and($answer['input'])->toBeInt()
        ->and($answer['output'])->toBeInt();

    ExpenseMessageInterpreter::assertPrompted(fn ($prompt): bool => str_contains($prompt->prompt, 'chai 50'));
});

it('keeps a message of up to 40 lines, heading and total included, in one AI call', function (): void {
    [$text] = longList(38);

    ExpenseMessageInterpreter::fake(fakeLineReader());

    app(HandleIncomingMessage::class)->handle(IncomingMessage::factory()->for($this->user)->create(['body' => $text]));

    ExpenseMessageInterpreter::assertPromptedTimes(1);

    expect($this->user->expenses()->count())->toBe(38);
});

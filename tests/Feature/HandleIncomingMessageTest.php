<?php

declare(strict_types=1);

use App\Actions\HandleIncomingMessage;
use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Enums\ExpenseCategory;
use App\Enums\IncomingMessageStatus;
use App\Enums\MessageIntent;
use App\Models\Expense;
use App\Models\IncomingMessage;
use App\Models\User;
use App\Support\ReplyFormatter;
use Carbon\CarbonImmutable;
use Laravel\Ai\Prompts\AgentPrompt;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Riyadh'));

    fakeCharts();

    $this->user = User::factory()->create();
});

function incoming(User $user, string $body = 'coffee 15'): IncomingMessage
{
    return IncomingMessage::factory()->for($user)->create(['body' => $body]);
}

it('saves every expense the AI finds and replies with running totals', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [
            ['description' => 'coffee', 'amount' => 15, 'category' => 'food', 'date' => null],
            ['description' => 'taxi', 'amount' => 25.5, 'category' => 'transport', 'date' => '2026-11-17'],
        ],
    ])]);

    $message = incoming($this->user, 'cofee 15, taxi 25.5 yesterday');

    $reply = app(HandleIncomingMessage::class)->handle($message);

    $expenses = $this->user->expenses()->orderBy('id')->get();

    expect($expenses)->toHaveCount(2)
        ->and($expenses[0]->description)->toBe('coffee')
        ->and($expenses[0]->amount)->toBe('15.00')
        ->and($expenses[0]->category)->toBe(ExpenseCategory::Food)
        ->and($expenses[0]->spent_on->toDateString())->toBe('2026-11-18')
        ->and($expenses[0]->incoming_message_id)->toBe($message->id)
        ->and($expenses[1]->amount)->toBe('25.50')
        ->and($expenses[1]->spent_on->toDateString())->toBe('2026-11-17');

    expect($reply->text)
        ->toContain('Saved 2 expenses')
        ->toContain('coffee — 15.00 SAR')
        ->toContain('*Today:* 15.00 SAR')
        ->toContain('*This month:* 40.50 SAR')
        ->and($reply->hasImage())->toBeFalse();

    expect($message->refresh())
        ->status->toBe(IncomingMessageStatus::Processed)
        ->intent->toBe(MessageIntent::LogExpenses)
        ->processed_at->not->toBeNull();
});

it('lists the rest of the current month by day after saving, without repeating the new items', function (): void {
    Expense::factory()->for($this->user)->create(['description' => 'rent', 'amount' => 900, 'spent_on' => '2026-11-03']);
    Expense::factory()->for($this->user)->create(['description' => 'groceries', 'amount' => 120, 'spent_on' => '2026-11-17']);
    Expense::factory()->for($this->user)->create(['description' => 'old fuel', 'amount' => 80, 'spent_on' => '2026-10-31']);

    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [['description' => 'coffee', 'amount' => 15, 'category' => 'food', 'date' => null]],
    ])]);

    $text = app(HandleIncomingMessage::class)->handle(incoming($this->user))->text;

    expect($text)
        ->toContain('*Earlier this month* (2 expenses, 1,020.00 SAR)')
        ->toContain("_Tue 3 Nov_\n• rent — 900.00 SAR")
        ->toContain("_Tue 17 Nov_\n• groceries — 120.00 SAR")
        ->toContain('*This month:* 1,035.00 SAR')
        ->not->toContain('old fuel')
        ->not->toContain('not shown')
        ->and(substr_count($text, 'coffee'))->toBe(1)
        ->and(strpos($text, 'rent'))->toBeLessThan(strpos($text, 'groceries'));
});

it('shows only the newest earlier expenses of a long month and says how many are hidden', function (): void {
    Expense::factory()->count(ReplyFormatter::MONTH_LIST_LIMIT + 4)->for($this->user)
        ->sequence(fn ($sequence): array => ['description' => 'item '.($sequence->index + 1), 'spent_on' => '2026-11-10'])
        ->create();

    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [['description' => 'coffee', 'amount' => 15, 'category' => 'food', 'date' => null]],
    ])]);

    $text = app(HandleIncomingMessage::class)->handle(incoming($this->user))->text;

    expect($text)
        ->toContain('(34 expenses,')
        ->toContain('…5 older not shown')
        ->not->toContain('• item 5 —')
        ->toContain('• item 6 —')
        ->toContain('• item 34 —')
        ->and(mb_strlen($text))->toBeLessThan(4096);
});

it('saves every item of a long list and confirms it matches the total the user wrote', function (): void {
    $items = array_map(
        fn (int $i): array => ['description' => "item {$i}", 'amount' => 100 * $i, 'category' => 'groceries', 'date' => null],
        range(1, 63),
    );

    ExpenseMessageInterpreter::fake([interpretation(['expenses' => $items, 'stated_total' => 201_600])]);

    $text = app(HandleIncomingMessage::class)->handle(incoming($this->user))->text;

    expect($this->user->expenses()->count())->toBe(63)
        ->and($text)->toContain('Saved 63 expenses')
        ->toContain('*Saved now:* 201,600.00 SAR')
        ->toContain('✅ Matches your total of 201,600.00 SAR')
        ->not->toContain('longer than I can read');
});

it('warns when the items do not add up to the total the user wrote', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [
            ['description' => 'sabzi', 'amount' => 500, 'category' => 'groceries', 'date' => null],
            ['description' => 'petrol', 'amount' => 1000, 'category' => 'transport', 'date' => null],
        ],
        'stated_total' => 2000,
    ])]);

    $text = app(HandleIncomingMessage::class)->handle(incoming($this->user))->text;

    expect($text)->toContain('⚠️ Your total is 2,000.00 SAR, but the items add up to 1,500.00 SAR (500.00 SAR less)');
});

it('says so instead of silently dropping items beyond the per-message limit', function (): void {
    $items = array_map(
        fn (int $i): array => ['description' => "item {$i}", 'amount' => 10, 'category' => 'other', 'date' => null],
        range(1, 2_001),
    );

    ExpenseMessageInterpreter::fake([interpretation(['expenses' => $items])]);

    $text = app(HandleIncomingMessage::class)->handle(incoming($this->user))->text;

    expect($this->user->expenses()->count())->toBe(2_000)
        ->and($text)->toContain('the last items were not saved');
});

it('tells the model the date, timezone and currency of the user', function (): void {
    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'help'])]);

    app(HandleIncomingMessage::class)->handle(incoming($this->user, 'hello'));

    ExpenseMessageInterpreter::assertPrompted(
        fn (AgentPrompt $prompt): bool => $prompt->contains('Today is Wednesday 2026-11-18')
            && $prompt->contains('Asia/Riyadh')
            && $prompt->contains('SAR')
            && $prompt->contains('hello')
    );
});

it('rejects values from the AI that fail validation', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [
            ['description' => 'refund', 'amount' => -20, 'category' => 'food', 'date' => null],
            ['description' => 'yacht', 'amount' => 99_000_000, 'category' => 'travel', 'date' => null],
            ['description' => '   ', 'amount' => 10, 'category' => 'food', 'date' => null],
            ['description' => 'not a number', 'amount' => 'ten', 'category' => 'food', 'date' => null],
            ['description' => 'gift', 'amount' => 80, 'category' => 'made_up', 'date' => '2031-01-01'],
            ['description' => 'book', 'amount' => 45, 'category' => 'education', 'date' => '2026-02-31'],
        ],
    ])]);

    app(HandleIncomingMessage::class)->handle(incoming($this->user));

    $expenses = $this->user->expenses()->orderBy('id')->get();

    expect($expenses)->toHaveCount(2)
        ->and($expenses[0]->description)->toBe('gift')
        ->and($expenses[0]->category)->toBe(ExpenseCategory::Other)
        ->and($expenses[0]->spent_on->toDateString())->toBe('2026-11-18')
        ->and($expenses[1]->description)->toBe('book')
        ->and($expenses[1]->spent_on->toDateString())->toBe('2026-11-18');
});

it('asks for a price when the AI finds no usable expense', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'clarification' => 'I could not find a price for milk.',
    ])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'bought milk'));

    expect(Expense::query()->count())->toBe(0)
        ->and($reply->text)->toContain('I could not find a price for milk.');
});

it('replies with a summary and a chart', function (): void {
    Expense::factory()->for($this->user)->create([
        'amount' => 120, 'category' => ExpenseCategory::Food, 'spent_on' => '2026-11-17',
    ]);

    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'show_summary', 'period' => 'this_week'])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'how much this week?'));

    expect($reply->text)
        ->toContain('*This week*')
        ->toContain('*Total:* 120.00 SAR (1 expense)')
        ->and($reply->imagePng)->toBe("\x89PNG-fake")
        ->and($reply->imageCaption)->toBe('This week by category');
});

it('defaults a summary to this month when the AI gives no period', function (): void {
    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'show_summary', 'period' => null])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'summary'));

    expect($reply->text)
        ->toContain('*This month*')
        ->toContain('No expenses recorded yet')
        ->and($reply->hasImage())->toBeFalse();
});

it('undoes the whole previous message, not a single line', function (): void {
    $earlier = incoming($this->user);
    $latest = incoming($this->user);

    Expense::factory()->for($this->user)->create(['incoming_message_id' => $earlier->id, 'description' => 'rent']);
    Expense::factory()->for($this->user)->count(2)->create(['incoming_message_id' => $latest->id]);

    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'undo_last'])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'undo'));

    expect($this->user->expenses()->pluck('description')->all())->toBe(['rent'])
        ->and($reply->text)->toContain('Removed 2 expenses');
});

it('says so when there is nothing to undo', function (): void {
    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'undo_last'])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'undo'));

    expect($reply->text)->toBe('There is nothing to undo yet.');
});

it('never writes expenses for an intent other than logging', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'intent' => 'unknown',
        'expenses' => [['description' => 'sneaky', 'amount' => 10, 'category' => 'food', 'date' => null]],
    ])]);

    $reply = app(HandleIncomingMessage::class)->handle(incoming($this->user, 'what is the weather?'));

    expect(Expense::query()->count())->toBe(0)
        ->and($reply->text)->toContain('I can only help with expenses');
});

it('does not call the AI for messages that are not text', function (): void {
    ExpenseMessageInterpreter::fake();

    $message = IncomingMessage::factory()->for($this->user)->ofType('audio')->create();

    $reply = app(HandleIncomingMessage::class)->handle($message);

    ExpenseMessageInterpreter::assertNeverPrompted();

    expect($reply->text)->toContain('only read text messages')
        ->and($message->refresh()->status)->toBe(IncomingMessageStatus::Ignored);
});

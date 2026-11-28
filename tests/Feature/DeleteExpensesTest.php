<?php

declare(strict_types=1);

use App\Actions\HandleIncomingMessage;
use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Enums\MessageIntent;
use App\Models\Expense;
use App\Models\IncomingMessage;
use App\Models\User;
use App\Services\PendingDeletions;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Riyadh'));

    fakeCharts();

    $this->user = User::factory()->create();
});

function send(User $user, string $body): string
{
    $message = IncomingMessage::factory()->for($user)->create(['body' => $body]);

    return app(HandleIncomingMessage::class)->handle($message)->text;
}

function deleteRequest(array $fields): array
{
    return interpretation(['intent' => 'delete_expenses', ...$fields]);
}

it('deletes the most recent expense matching the words', function (): void {
    $older = Expense::factory()->for($this->user)->create(['description' => 'Petrol', 'amount' => 1000, 'spent_on' => '2026-11-02']);
    $newer = Expense::factory()->for($this->user)->create(['description' => 'petrol pump', 'amount' => 1200, 'spent_on' => '2026-11-15']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'item', 'delete_description' => 'petrol'])]);

    $text = send($this->user, 'delete petrol');

    expect(Expense::find($newer->id))->toBeNull()
        ->and(Expense::find($older->id))->not->toBeNull()
        ->and($text)->toContain('Deleted 1 expense')
        ->toContain('petrol pump — 1,200.00 SAR')
        ->toContain('1 more expense has a similar name');
});

it('uses the amount to pick between expenses with the same name', function (): void {
    $small = Expense::factory()->for($this->user)->create(['description' => 'sabzi', 'amount' => 500, 'spent_on' => '2026-11-02']);
    $large = Expense::factory()->for($this->user)->create(['description' => 'sabzi', 'amount' => 800, 'spent_on' => '2026-11-15']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'item', 'delete_description' => 'sabzi', 'delete_amount' => 500])]);

    $text = send($this->user, 'delete sabzi 500');

    expect(Expense::find($small->id))->toBeNull()
        ->and(Expense::find($large->id))->not->toBeNull()
        ->and($text)->not->toContain('similar name');
});

it('falls back to single words when the whole phrase matches nothing', function (): void {
    $petrol = Expense::factory()->for($this->user)->create(['description' => 'Petrol', 'amount' => 1500]);
    Expense::factory()->for($this->user)->create(['description' => 'sabzi']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'item', 'delete_description' => 'petrol wala'])]);

    expect(send($this->user, 'petrol wala hata do'))->toContain('Petrol — 1,500.00 SAR')
        ->and(Expense::find($petrol->id))->toBeNull()
        ->and($this->user->expenses()->count())->toBe(1);
});

it('says so when no expense matches the words', function (): void {
    Expense::factory()->for($this->user)->create(['description' => 'rent']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'item', 'delete_description' => 'gym'])]);

    expect(send($this->user, 'delete gym'))->toContain('couldn\'t find an expense called "gym"')
        ->and($this->user->expenses()->count())->toBe(1);
});

it('asks for confirmation before deleting a month, then deletes only that month on yes without calling the AI', function (): void {
    Expense::factory()->count(3)->for($this->user)->create(['amount' => 100, 'spent_on' => '2026-10-12']);
    $november = Expense::factory()->for($this->user)->create(['amount' => 50, 'spent_on' => '2026-11-05']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'month', 'delete_month' => '2026-10'])]);

    $question = send($this->user, 'delete October');

    expect($question)->toContain('This will delete *3 expenses* (300.00 SAR) from October 2026')
        ->toContain('Reply *YES*')
        ->and($this->user->expenses()->count())->toBe(4);

    $done = send($this->user, 'Yes!');

    expect($done)->toContain('Deleted 3 expenses* (300.00 SAR) from October 2026')
        ->and($this->user->expenses()->pluck('id')->all())->toBe([$november->id])
        ->and(IncomingMessage::query()->latest('id')->first()->intent)->toBe(MessageIntent::DeleteExpenses);

    ExpenseMessageInterpreter::assertPromptedTimes(1);
});

it('cancels a waiting deletion when the next message is not a confirmation', function (): void {
    Expense::factory()->count(2)->for($this->user)->create(['spent_on' => '2026-11-05']);

    ExpenseMessageInterpreter::fake([
        deleteRequest(['delete_scope' => 'all']),
        interpretation(['expenses' => [['description' => 'tea', 'amount' => 5, 'category' => 'food', 'date' => null]]]),
    ]);

    expect(send($this->user, 'delete all'))->toContain('from all your records');

    expect(send($this->user, 'tea 5'))->toContain('Saved 1 expense')
        ->and($this->user->expenses()->count())->toBe(3)
        ->and(app(PendingDeletions::class)->pull($this->user))->toBeNull();
});

it('ends a waiting deletion on a clear no without reading the message as anything else', function (string $reply): void {
    Expense::factory()->count(2)->for($this->user)->create(['spent_on' => '2026-11-05']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'month', 'delete_month' => '2026-11'])]);

    send($this->user, 'delete November');

    expect(send($this->user, $reply))->toBe('👍 OK, nothing was deleted.')
        ->and($this->user->expenses()->count())->toBe(2)
        ->and(app(PendingDeletions::class)->pull($this->user))->toBeNull();

    ExpenseMessageInterpreter::assertPromptedTimes(1);
})->with(['no wait', 'No!', 'nahi', 'cancel it']);

it('deletes everything after confirmation', function (): void {
    Expense::factory()->count(2)->for($this->user)->create(['amount' => 10, 'spent_on' => '2026-11-05']);
    Expense::factory()->for($this->user)->create(['amount' => 10, 'spent_on' => '2026-01-05']);
    $someoneElse = Expense::factory()->create();

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'all'])]);

    send($this->user, 'delete all my expenses');

    expect(send($this->user, 'haan'))->toContain('Deleted 3 expenses* (30.00 SAR) from all your records')
        ->and($this->user->expenses()->count())->toBe(0)
        ->and(Expense::find($someoneElse->id))->not->toBeNull();
});

it('does not ask for confirmation when the month has nothing to delete', function (): void {
    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'month', 'delete_month' => '2026-09'])]);

    expect(send($this->user, 'delete September'))->toBe('There are no expenses in September 2026 to delete.')
        ->and(app(PendingDeletions::class)->pull($this->user))->toBeNull();
});

it('treats a missing or future month as the current month', function (string $month): void {
    Expense::factory()->for($this->user)->create(['spent_on' => '2026-11-05']);

    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'month', 'delete_month' => $month])]);

    expect(send($this->user, 'delete this month'))->toContain('from November 2026');
})->with(['2027-01', 'soon', '2026-13']);

it('asks what to delete when the request names nothing usable', function (): void {
    ExpenseMessageInterpreter::fake([deleteRequest(['delete_scope' => 'item', 'delete_description' => '  '])]);

    expect(send($this->user, 'delete'))->toContain('What should I delete?');
});

it('recognises confirmation words only', function (string $text, bool $expected): void {
    expect(app(PendingDeletions::class)->isConfirmation($text))->toBe($expected);
})->with([
    ['YES', true],
    ['yes.', true],
    ['Haan', true],
    ['ji', true],
    ['نعم', true],
    ['no', false],
    ['yes but only petrol', false],
    ['tea 5', false],
]);

<?php

declare(strict_types=1);

use App\Enums\ExpenseCategory;
use App\Enums\SummaryPeriod;
use App\Models\Expense;
use App\Models\User;
use App\Services\Reports\ExpenseReport;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Riyadh'));

    $this->user = User::factory()->create();
});

function spend(User $user, float $amount, string $date, ExpenseCategory $category = ExpenseCategory::Food): Expense
{
    return Expense::factory()->for($user)->create([
        'amount' => $amount,
        'category' => $category,
        'spent_on' => $date,
    ]);
}

it('totals a week and compares it with the same days of last week', function (): void {
    spend($this->user, 100, '2026-11-16');
    spend($this->user, 50.25, '2026-11-18', ExpenseCategory::Transport);
    spend($this->user, 80, '2026-11-10');
    spend($this->user, 999, '2026-11-13');
    spend($this->user, 40, '2026-11-15');

    $summary = app(ExpenseReport::class)->summary($this->user, SummaryPeriod::ThisWeek);

    expect($summary->from->toDateString())->toBe('2026-11-16')
        ->and($summary->to->toDateString())->toBe('2026-11-18')
        ->and($summary->total)->toBe(150.25)
        ->and($summary->count)->toBe(2)
        ->and($summary->previousTotal)->toBe(80.0)
        ->and($summary->changePercent())->toBe(87.8);
});

it('lists categories from largest to smallest', function (): void {
    spend($this->user, 30, '2026-11-02', ExpenseCategory::Transport);
    spend($this->user, 200, '2026-11-05', ExpenseCategory::Bills);
    spend($this->user, 60, '2026-11-09', ExpenseCategory::Food);
    spend($this->user, 40, '2026-11-12', ExpenseCategory::Food);

    $summary = app(ExpenseReport::class)->summary($this->user, SummaryPeriod::ThisMonth);

    expect(array_map(fn ($row): array => [$row->category, $row->total, $row->count], $summary->categories))
        ->toBe([
            [ExpenseCategory::Bills, 200.0, 1],
            [ExpenseCategory::Food, 100.0, 2],
            [ExpenseCategory::Transport, 30.0, 1],
        ])
        ->and($summary->largestAmount)->toBe(200.0);
});

it('has no percentage when the previous period is empty', function (): void {
    spend($this->user, 75, '2026-11-18');

    $summary = app(ExpenseReport::class)->summary($this->user, SummaryPeriod::Today);

    expect($summary->total)->toBe(75.0)
        ->and($summary->previousTotal)->toBe(0.0)
        ->and($summary->changePercent())->toBeNull();
});

it('never mixes in another user\'s spending', function (): void {
    spend($this->user, 10, '2026-11-18');
    spend(User::factory()->create(), 500, '2026-11-18');

    expect(app(ExpenseReport::class)->total($this->user, SummaryPeriod::Today))->toBe(10.0);
});

it('uses the user\'s own calendar day, not the server\'s', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 22:30', 'UTC'));

    spend($this->user, 20, '2026-11-19');

    expect($this->user->localToday()->toDateString())->toBe('2026-11-19')
        ->and(app(ExpenseReport::class)->total($this->user, SummaryPeriod::Today))->toBe(20.0);
});

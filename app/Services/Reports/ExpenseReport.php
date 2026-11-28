<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\CategoryTotal;
use App\Data\ExpenseSummary;
use App\Enums\ExpenseCategory;
use App\Enums\SummaryPeriod;
use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Every number shown to a user is calculated here, by the database.
 * The AI model is never asked to add anything up.
 */
final readonly class ExpenseReport
{
    public function summary(User $user, SummaryPeriod $period): ExpenseSummary
    {
        $today = $user->localToday();
        [$from, $to] = $period->range($today);
        [$previousFrom, $previousTo] = $period->previousRange($today);

        $categories = $this->categoryTotals($user, $from, $to);

        $largest = $user->expenses()
            ->where('currency', $user->currency)
            ->spentBetween($from, $to)
            ->orderByDesc('amount')
            ->orderByDesc('id')
            ->first();

        return new ExpenseSummary(
            period: $period,
            from: $from,
            to: $to,
            currency: $user->currency,
            total: round(array_sum(array_map(fn (CategoryTotal $row): float => $row->total, $categories)), 2),
            count: array_sum(array_map(fn (CategoryTotal $row): int => $row->count, $categories)),
            previousTotal: $this->totalBetween($user, $previousFrom, $previousTo),
            categories: $categories,
            largestDescription: $largest?->description,
            largestAmount: $largest instanceof Expense ? (float) $largest->amount : null,
        );
    }

    public function total(User $user, SummaryPeriod $period): float
    {
        [$from, $to] = $period->range($user->localToday());

        return $this->totalBetween($user, $from, $to);
    }

    /**
     * Every expense in the period, oldest first, so a reply reads like a
     * running ledger that ends with the newest entry.
     *
     * @return Collection<int, Expense>
     */
    public function expenses(User $user, SummaryPeriod $period): Collection
    {
        [$from, $to] = $period->range($user->localToday());

        return $user->expenses()
            ->where('currency', $user->currency)
            ->spentBetween($from, $to)
            ->orderBy('spent_on')
            ->orderBy('id')
            ->get();
    }

    private function totalBetween(User $user, CarbonImmutable $from, CarbonImmutable $to): float
    {
        return round((float) $user->expenses()
            ->where('currency', $user->currency)
            ->spentBetween($from, $to)
            ->sum('amount'), 2);
    }

    /**
     * @return list<CategoryTotal>
     */
    private function categoryTotals(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = $user->expenses()
            ->where('currency', $user->currency)
            ->spentBetween($from, $to)
            ->toBase()
            ->selectRaw('category, SUM(amount) as total, COUNT(*) as entries')
            ->groupBy('category')
            ->orderByDesc('total')
            ->orderBy('category')
            ->get();

        return array_values($rows->map(fn (object $row): CategoryTotal => new CategoryTotal(
            category: ExpenseCategory::tryFrom((string) $row->category) ?? ExpenseCategory::Other,
            total: round((float) $row->total, 2),
            count: (int) $row->entries,
        ))->all());
    }
}

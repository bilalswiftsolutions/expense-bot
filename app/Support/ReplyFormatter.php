<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\CategoryTotal;
use App\Data\DeleteRequest;
use App\Data\DeletionResult;
use App\Data\ExpenseSummary;
use App\Enums\DeleteScope;
use App\Enums\SummaryPeriod;
use App\Models\Expense;
use Illuminate\Support\Collection;

/**
 * Writes every message the bot sends, using WhatsApp's own formatting
 * (*bold*, _italic_). Replies are fixed templates filled with numbers from
 * the database, so the wording and the figures are always predictable.
 */
final readonly class ReplyFormatter
{
    /**
     * How many lines a confirmation lists in total: the items just saved come
     * first, and earlier items of the month fill what is left. This keeps an
     * everyday reply short; a long list the user sent is still shown in full.
     */
    public const int MONTH_LIST_LIMIT = 30;

    /**
     * Above this many items saved at once, the reply shows totals per
     * category instead of every line. 100 lines are about 7,000 characters;
     * a thousand would pass WhatsApp's 65,536-character message limit.
     */
    public const int SAVED_LIST_LIMIT = 100;

    /**
     * @param  Collection<int, Expense>  $expenses  what this message saved
     * @param  Collection<int, Expense>  $earlierThisMonth  the rest of this month, oldest first
     * @param  ?string  $statedTotal  the total the user wrote for the list
     * @param  bool  $truncated  the message was longer than one message may be
     */
    public function expensesRecorded(
        Collection $expenses,
        Collection $earlierThisMonth,
        float $todayTotal,
        float $monthTotal,
        string $currency,
        ?string $clarification = null,
        ?string $statedTotal = null,
        bool $truncated = false,
    ): string {
        $count = $expenses->count();

        $lines = [
            $count === 1 ? '✅ *Saved 1 expense*' : "✅ *Saved {$count} expenses*",
            '',
            ...($count > self::SAVED_LIST_LIMIT
                ? $this->categoryBreakdown($expenses, $currency)
                : $expenses->map(fn (Expense $expense): string => $this->expenseLine($expense))->all()),
        ];

        if ($count > 1) {
            $lines[] = '*Saved now:* '.$this->money($this->sum($expenses), $currency);
        }

        if ($statedTotal !== null) {
            $lines[] = $this->totalCheck($this->sum($expenses), (float) $statedTotal, $currency);
        }

        if ($truncated) {
            $lines[] = '';
            $lines[] = '⚠️ Your message was longer than I can read at once, so the last items were not saved. Please send them in a new message.';
        }

        $lines = [
            ...$lines,
            ...$this->earlierList($earlierThisMonth, max(0, self::MONTH_LIST_LIMIT - $count)),
            '',
            '*Today:* '.$this->money($todayTotal, $currency),
            '*This month:* '.$this->money($monthTotal, $currency),
        ];

        if ($clarification !== null) {
            $lines[] = '';
            $lines[] = "⚠️ {$clarification}";
        }

        $lines[] = '';
        $lines[] = '_Reply "undo" to remove this entry._';

        return implode("\n", $lines);
    }

    public function noExpensesFound(?string $clarification = null): string
    {
        return implode("\n", [
            '🤔 '.($clarification ?? "I couldn't find a price in that message."),
            '',
            'Send each item with its price, for example:',
            '_coffee 15, lunch 40, taxi 25_',
        ]);
    }

    public function summary(ExpenseSummary $summary): string
    {
        $heading = "📊 *{$summary->period->label()}* ({$this->dateRange($summary)})";

        if ($summary->isEmpty()) {
            return implode("\n", [
                $heading,
                '',
                'No expenses recorded yet for this period.',
            ]);
        }

        $lines = [
            $heading,
            '',
            '*Total:* '.$this->money($summary->total, $summary->currency)
                .' ('.$summary->count.' '.($summary->count === 1 ? 'expense' : 'expenses').')',
            $this->comparisonLine($summary),
            '',
            '*By category*',
            ...array_map(
                fn (CategoryTotal $row): string => $this->categoryLine($row, $summary),
                $summary->categories,
            ),
        ];

        if ($summary->largestDescription !== null && $summary->largestAmount !== null) {
            $lines[] = '';
            $lines[] = '*Biggest expense:* '.$summary->largestDescription
                .' — '.$this->money($summary->largestAmount, $summary->currency);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  Collection<int, Expense>  $removed
     */
    public function undone(Collection $removed): string
    {
        $count = $removed->count();

        return implode("\n", [
            $count === 1 ? '↩️ *Removed 1 expense*' : "↩️ *Removed {$count} expenses*",
            '',
            ...$removed->map(fn (Expense $expense): string => $this->expenseLine($expense))->all(),
        ]);
    }

    public function nothingToUndo(): string
    {
        return 'There is nothing to undo yet.';
    }

    public function help(): string
    {
        return implode("\n", [
            '👋 *I track your expenses.*',
            '',
            'Just tell me what you spent, in your own words:',
            '_coffee 15, lunch 40, taxi 25_',
            '_paid 300 for electricity yesterday_',
            '',
            'Then ask me anytime:',
            '• _summary_ — this month so far, with a chart',
            '• _how much did I spend this week?_',
            '• _today_',
            '• _undo_ — remove your last entry',
            '• _delete petrol_ — remove one expense',
            '• _delete November_ or _delete all_ — remove a month or everything',
        ]);
    }

    public function unknown(?string $clarification = null): string
    {
        return implode("\n", [
            '🤔 '.($clarification ?? "I didn't understand that. I can only help with expenses."),
            '',
            'Send _help_ to see what I can do.',
        ]);
    }

    public function unsupportedMessageType(): string
    {
        return 'I can only read text messages for now. Please type your expenses, for example: _coffee 15, lunch 40_';
    }

    public function failed(): string
    {
        return "⚠️ Something went wrong and I couldn't process that message. Please send it again in a moment.";
    }

    public function chartCaption(ExpenseSummary $summary): string
    {
        return "{$summary->period->label()} by category";
    }

    public function money(float $amount, string $currency): string
    {
        return number_format($amount, 2).' '.$currency;
    }

    public function askWhatToDelete(): string
    {
        return implode("\n", [
            '🗑️ What should I delete? For example:',
            '• _delete petrol_ or _delete sabzi 500_ — one expense',
            '• _delete November_ — a whole month',
            '• _delete all_ — everything',
            '• _undo_ — your last entry',
        ]);
    }

    public function itemNotFound(string $words): string
    {
        return "🤔 I couldn't find an expense called \"{$words}\". Check the name as it appears in my replies and send it again.";
    }

    public function itemDeleted(Expense $expense, int $otherMatches): string
    {
        $lines = [
            '🗑️ *Deleted 1 expense*',
            '',
            $this->expenseLine($expense).' · '.$expense->spent_on->format('j M'),
        ];

        if ($otherMatches > 0) {
            $lines[] = '';
            $lines[] = $otherMatches === 1
                ? '_1 more expense has a similar name. Add its price to delete that one too, for example "delete '.$expense->description.' 500"._'
                : "_{$otherMatches} more expenses have a similar name. Add the price to pick the right one._";
        }

        return implode("\n", $lines);
    }

    public function nothingToDelete(DeleteRequest $request): string
    {
        return "There are no expenses in {$this->deletionLabel($request)} to delete.";
    }

    public function confirmDeletion(DeleteRequest $request, DeletionResult $preview, string $currency): string
    {
        return implode("\n", [
            "⚠️ This will delete *{$this->countLabel($preview->count)}* ({$this->money($preview->total, $currency)}) from {$this->deletionLabel($request)}.",
            '',
            'Reply *YES* within 10 minutes to delete them. Anything else cancels.',
        ]);
    }

    public function deletionCancelled(): string
    {
        return '👍 OK, nothing was deleted.';
    }

    public function deleted(DeleteRequest $request, DeletionResult $deleted, string $currency): string
    {
        return "🗑️ *Deleted {$this->countLabel($deleted->count)}* ({$this->money($deleted->total, $currency)}) from {$this->deletionLabel($request)}.";
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     */
    private function sum(Collection $expenses): float
    {
        return round((float) $expenses->sum(fn (Expense $expense): float => (float) $expense->amount), 2);
    }

    /**
     * Compares what was saved with the total the user wrote. A difference
     * usually means a line without a price, or a price read wrongly.
     */
    private function totalCheck(float $saved, float $stated, string $currency): string
    {
        $difference = round($stated - $saved, 2);

        if (abs($difference) < 0.01) {
            return '✅ Matches your total of '.$this->money($stated, $currency);
        }

        return '⚠️ Your total is '.$this->money($stated, $currency)
            .', but the items add up to '.$this->money($saved, $currency)
            .' ('.$this->money(abs($difference), $currency).' '.($difference > 0 ? 'less' : 'more')
            .'). Check the list for a missing or wrong price.';
    }

    /**
     * Totals per category of the given expenses, largest first.
     *
     * @param  Collection<int, Expense>  $expenses
     * @return list<string>
     */
    private function categoryBreakdown(Collection $expenses, string $currency): array
    {
        $total = $this->sum($expenses);

        return [
            '_Too many to list one by one. By category:_',
            ...$expenses
                ->groupBy(fn (Expense $expense): string => $expense->category->value)
                ->map(fn (Collection $group): array => ['expense' => $group->first(), 'count' => $group->count(), 'total' => $this->sum($group)])
                ->sortByDesc('total')
                ->map(function (array $row) use ($total, $currency): string {
                    $category = $row['expense']->category;
                    $share = $total > 0 ? (int) round($row['total'] / $total * 100) : 0;

                    return "{$category->emoji()} {$category->label()}: {$this->money($row['total'], $currency)} ({$this->countLabel($row['count'])}, {$share}%)";
                })
                ->values()
                ->all(),
            '',
            '_Send "summary" for the month, or "delete <item>" to remove one._',
        ];
    }

    private function deletionLabel(DeleteRequest $request): string
    {
        return match ($request->scope) {
            DeleteScope::Month => $request->month?->format('F Y') ?? 'this month',
            DeleteScope::All, DeleteScope::Item => 'all your records',
        };
    }

    private function countLabel(int $count): string
    {
        return $count === 1 ? '1 expense' : "{$count} expenses";
    }

    /**
     * The rest of this month's expenses under a heading per day, newest at
     * the bottom. When there are more than the room left, the oldest are left
     * out and a line says how many.
     *
     * @param  Collection<int, Expense>  $expenses
     * @return list<string>
     */
    private function earlierList(Collection $expenses, int $room): array
    {
        $total = $expenses->count();

        if ($total === 0) {
            return [];
        }

        $lines = ['', '*Earlier this month* ('.$this->countLabel($total).', '.$this->money($this->sum($expenses), (string) $expenses->first()?->currency).')'];
        $hidden = $total - $room;

        if ($hidden > 0) {
            $lines[] = $hidden === $total
                ? '_Send "summary" to see them._'
                : '_…'.$hidden.' older not shown. Send "summary" for the full month._';
        }

        $expenses->slice(max(0, $hidden))
            ->groupBy(fn (Expense $expense): string => $expense->spent_on->toDateString())
            ->each(function (Collection $day) use (&$lines): void {
                $lines[] = '_'.$day->first()?->spent_on->format('D j M').'_';
                array_push($lines, ...$day->map(fn (Expense $expense): string => $this->expenseLine($expense))->all());
            });

        return $lines;
    }

    private function expenseLine(Expense $expense): string
    {
        return "• {$expense->description} — {$this->money((float) $expense->amount, $expense->currency)}"
            ." · {$expense->category->emoji()} {$expense->category->label()}";
    }

    private function categoryLine(CategoryTotal $row, ExpenseSummary $summary): string
    {
        $share = $summary->total > 0 ? (int) round($row->total / $summary->total * 100) : 0;

        return "{$row->category->emoji()} {$row->category->label()}: "
            .$this->money($row->total, $summary->currency)." ({$share}%)";
    }

    private function comparisonLine(ExpenseSummary $summary): string
    {
        $previous = $summary->period->previousLabel();
        $change = $summary->changePercent();

        if ($change === null) {
            return "_Nothing recorded {$previous} to compare with._";
        }

        $previousTotal = $this->money($summary->previousTotal, $summary->currency);

        return match (true) {
            $change > 0 => "🔺 {$change}% more than {$previous} ({$previousTotal})",
            $change < 0 => '🔻 '.abs($change)."% less than {$previous} ({$previousTotal})",
            default => "➖ Same as {$previous} ({$previousTotal})",
        };
    }

    private function dateRange(ExpenseSummary $summary): string
    {
        if ($summary->period === SummaryPeriod::Today) {
            return $summary->from->format('j M');
        }

        return $summary->from->format('j M').' – '.$summary->to->format('j M');
    }
}

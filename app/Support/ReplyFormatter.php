<?php

declare(strict_types=1);

namespace App\Support;

use App\Data\CategoryTotal;
use App\Data\ExpenseSummary;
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
     * The newest expenses listed in a confirmation. A WhatsApp text holds
     * 4,096 characters; 30 lines with day headings stay well below that.
     */
    public const int MONTH_LIST_LIMIT = 30;

    /**
     * @param  Collection<int, Expense>  $expenses  what this message saved
     * @param  Collection<int, Expense>  $monthExpenses  everything this month, oldest first
     */
    public function expensesRecorded(
        Collection $expenses,
        Collection $monthExpenses,
        float $todayTotal,
        float $monthTotal,
        string $currency,
        ?string $clarification = null,
    ): string {
        $count = $expenses->count();

        $lines = [
            $count === 1 ? '✅ *Saved 1 expense*' : "✅ *Saved {$count} expenses*",
            '',
            ...$expenses->map(fn (Expense $expense): string => $this->expenseLine($expense))->all(),
            ...$this->monthList($monthExpenses),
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

    /**
     * This month's expenses under a heading per day. When there are more than
     * the limit, the oldest are left out and a line says how many.
     *
     * @param  Collection<int, Expense>  $expenses
     * @return list<string>
     */
    private function monthList(Collection $expenses): array
    {
        $total = $expenses->count();

        if ($total === 0) {
            return [];
        }

        $lines = ['', '*This month so far* ('.$total.' '.($total === 1 ? 'expense' : 'expenses').')'];
        $hidden = $total - self::MONTH_LIST_LIMIT;

        if ($hidden > 0) {
            $lines[] = '_…'.$hidden.' earlier '.($hidden === 1 ? 'expense' : 'expenses').' not shown. Send "summary" for the full month._';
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

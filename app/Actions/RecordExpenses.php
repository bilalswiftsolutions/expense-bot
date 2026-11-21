<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\ParsedExpense;
use App\Models\Expense;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class RecordExpenses
{
    /**
     * Save every expense found in one message. They are written together, so
     * a failure part-way through never leaves half a message recorded.
     *
     * @param  list<ParsedExpense>  $expenses
     * @return Collection<int, Expense>
     */
    public function handle(User $user, IncomingMessage $message, array $expenses): Collection
    {
        return DB::transaction(fn (): Collection => collect($expenses)->map(
            fn (ParsedExpense $expense): Expense => $user->expenses()->create([
                'incoming_message_id' => $message->id,
                'description' => $expense->description,
                'amount' => $expense->amount,
                'currency' => $user->currency,
                'category' => $expense->category,
                'spent_on' => $expense->spentOn->toDateString(),
            ])
        ));
    }
}

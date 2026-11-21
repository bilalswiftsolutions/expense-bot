<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

final readonly class UndoLastEntry
{
    /**
     * Remove everything the user's most recent expense message recorded and
     * return what was removed. One message can hold several expenses, and
     * "undo" takes back the whole message.
     *
     * @return Collection<int, Expense>
     */
    public function handle(User $user): Collection
    {
        return DB::transaction(function () use ($user): Collection {
            $latest = $user->expenses()->latest('id')->first();

            if (! $latest instanceof Expense) {
                return new Collection;
            }

            $entry = $latest->incoming_message_id === null
                ? new Collection([$latest])
                : $user->expenses()
                    ->where('incoming_message_id', $latest->incoming_message_id)
                    ->orderBy('id')
                    ->get();

            Expense::query()->whereKey($entry->modelKeys())->delete();

            return $entry;
        });
    }
}

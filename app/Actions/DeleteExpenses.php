<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\DeleteRequest;
use App\Data\DeletionResult;
use App\Enums\DeleteScope;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Deletes expenses the user names: one item found by its words (and amount,
 * if given), every expense of one month, or everything.
 *
 * A month or everything is only previewed here; HandleIncomingMessage asks
 * the user to confirm first and calls delete() once they do.
 */
final readonly class DeleteExpenses
{
    /**
     * The most recent expense whose description contains the user's words,
     * plus how many other expenses match as well.
     *
     * When the whole phrase matches nothing ("petrol wala"), each word of
     * three or more letters is tried on its own, longest first.
     *
     * @return array{0: ?Expense, 1: int}
     */
    public function findItem(User $user, DeleteRequest $request): array
    {
        $phrase = mb_strtolower((string) $request->description);

        $words = collect(preg_split('/\s+/u', $phrase) ?: [])
            ->filter(fn (string $word): bool => mb_strlen($word) >= 3 && $word !== $phrase)
            ->sortByDesc(fn (string $word): int => mb_strlen($word))
            ->values();

        foreach ([$phrase, ...$words] as $search) {
            $matches = $user->expenses()
                ->whereRaw('LOWER(description) LIKE ?', ['%'.$search.'%'])
                ->when($request->amount !== null, fn (Builder $query) => $query->where('amount', $request->amount))
                ->orderByDesc('spent_on')
                ->orderByDesc('id')
                ->get();

            if ($matches->isNotEmpty()) {
                return [$matches->first(), $matches->count() - 1];
            }
        }

        return [null, 0];
    }

    public function deleteItem(Expense $expense): void
    {
        $expense->delete();
    }

    public function preview(User $user, DeleteRequest $request): DeletionResult
    {
        return $this->resultFor($this->query($user, $request));
    }

    public function delete(User $user, DeleteRequest $request): DeletionResult
    {
        return DB::transaction(function () use ($user, $request): DeletionResult {
            $result = $this->resultFor($this->query($user, $request));
            $this->query($user, $request)->delete();

            return $result;
        });
    }

    /**
     * @return Builder<Expense>
     */
    private function query(User $user, DeleteRequest $request): Builder
    {
        $query = $user->expenses()->getQuery();

        if ($request->scope === DeleteScope::Month && $request->month !== null) {
            $query->spentBetween($request->month, $request->month->endOfMonth());
        }

        return $query;
    }

    /**
     * @param  Builder<Expense>  $query
     */
    private function resultFor(Builder $query): DeletionResult
    {
        $totals = (clone $query)->toBase()->selectRaw('COUNT(*) as entries, COALESCE(SUM(amount), 0) as total')->first();

        return new DeletionResult(
            count: (int) ($totals->entries ?? 0),
            total: round((float) ($totals->total ?? 0), 2),
        );
    }
}

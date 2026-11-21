<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExpenseCategory;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $incoming_message_id
 * @property string $description
 * @property string $amount
 * @property string $currency
 * @property ExpenseCategory $category
 * @property CarbonImmutable $spent_on
 */
#[Fillable(['user_id', 'incoming_message_id', 'description', 'amount', 'currency', 'category', 'spent_on'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'category' => ExpenseCategory::class,
            'spent_on' => 'immutable_date',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<IncomingMessage, $this>
     */
    public function incomingMessage(): BelongsTo
    {
        return $this->belongsTo(IncomingMessage::class);
    }

    /**
     * Expenses spent from the first day to the last day, both included.
     *
     * The upper bound is written as "before the next day" so the query gives
     * the same answer whether the database stores a pure date (PostgreSQL)
     * or a date with a midnight time (SQLite, used by the tests).
     *
     * @param  Builder<Expense>  $query
     */
    #[Scope]
    protected function spentBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query
            ->where('spent_on', '>=', $from->toDateString())
            ->where('spent_on', '<', $to->toImmutable()->addDay()->toDateString());
    }
}

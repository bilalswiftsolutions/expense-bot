<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\IncomingMessageStatus;
use App\Enums\MessageIntent;
use Carbon\CarbonImmutable;
use Database\Factories\IncomingMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One message a user sent to the bot, kept so a retried webhook is never
 * processed twice and so each AI call can be traced and costed.
 *
 * @property int $id
 * @property int $user_id
 * @property string $whatsapp_message_id
 * @property string $type
 * @property string|null $body
 * @property IncomingMessageStatus $status
 * @property MessageIntent|null $intent
 * @property int|null $ai_input_tokens
 * @property int|null $ai_output_tokens
 * @property string|null $error
 * @property CarbonImmutable|null $processed_at
 * @property-read User $user
 */
#[Fillable([
    'user_id',
    'whatsapp_message_id',
    'type',
    'body',
    'status',
    'intent',
    'ai_input_tokens',
    'ai_output_tokens',
    'error',
    'processed_at',
])]
class IncomingMessage extends Model
{
    /** @use HasFactory<IncomingMessageFactory> */
    use HasFactory;

    public const string TYPE_TEXT = 'text';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => IncomingMessageStatus::class,
            'intent' => MessageIntent::class,
            'processed_at' => 'immutable_datetime',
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
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public function isText(): bool
    {
        return $this->type === self::TYPE_TEXT;
    }

    public function isFinished(): bool
    {
        return $this->status !== IncomingMessageStatus::Received;
    }
}

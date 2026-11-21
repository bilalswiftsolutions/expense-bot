<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * A person who messages the bot. The WhatsApp phone number is the account:
 * there is no sign-up, email or password.
 *
 * @property int $id
 * @property string $phone
 * @property string|null $name
 * @property string $currency
 * @property string $timezone
 */
#[Fillable(['phone', 'name', 'currency', 'timezone'])]
#[Hidden(['remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * @return HasMany<IncomingMessage, $this>
     */
    public function incomingMessages(): HasMany
    {
        return $this->hasMany(IncomingMessage::class);
    }

    /**
     * Today's date where the user lives, so "today" and "this week" follow
     * their calendar and not the server's.
     */
    public function localToday(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone)->startOfDay();
    }
}

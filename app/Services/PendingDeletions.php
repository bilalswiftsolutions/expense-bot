<?php

declare(strict_types=1);

namespace App\Services;

use App\Data\DeleteRequest;
use App\Enums\DeleteScope;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Remembers a bulk deletion the bot has asked the user to confirm.
 *
 * The request waits for ten minutes. The user's next message confirms it
 * ("yes"), refuses it ("no ...", which ends there), or cancels it by being
 * about something else, in which case that message is handled as usual.
 * Confirmation words are checked in code, so confirming never calls the AI.
 */
final readonly class PendingDeletions
{
    private const array CONFIRMATIONS = ['yes', 'y', 'yes delete', 'confirm', 'haan', 'han', 'ha', 'ji', 'jee', 'ji haan', 'نعم', 'ہاں', 'جی'];

    /**
     * A reply that starts with one of these words cancels the deletion and
     * is not read any further, so "no wait" never turns into another action.
     */
    private const array CANCELLATIONS = ['no', 'n', 'nope', 'cancel', 'stop', 'nahi', 'nahin', 'nai', 'mat', 'ruko', 'la', 'لا', 'نہیں'];

    private const int MINUTES = 10;

    public function remember(User $user, DeleteRequest $request): void
    {
        Cache::put($this->key($user), [
            'scope' => $request->scope->value,
            'month' => $request->month?->toDateString(),
        ], now()->addMinutes(self::MINUTES));
    }

    /**
     * Returns the waiting request and forgets it, so it can be used once.
     */
    public function pull(User $user): ?DeleteRequest
    {
        $stored = Cache::pull($this->key($user));

        $scope = is_array($stored) ? DeleteScope::tryFrom((string) ($stored['scope'] ?? '')) : null;

        if (! is_array($stored) || ! $scope instanceof DeleteScope) {
            return null;
        }

        $month = is_string($stored['month'] ?? null)
            ? CarbonImmutable::parse($stored['month'], $user->timezone)
            : null;

        return new DeleteRequest($scope, month: $month);
    }

    public function isConfirmation(?string $text): bool
    {
        return in_array($this->normalise($text), self::CONFIRMATIONS, true);
    }

    public function isCancellation(?string $text): bool
    {
        return in_array(Str::before($this->normalise($text), ' '), self::CANCELLATIONS, true);
    }

    private function normalise(?string $text): string
    {
        return Str::of((string) $text)->lower()->replaceMatches('/[!.?,،۔]+/u', '')->squish()->value();
    }

    private function key(User $user): string
    {
        return "pending-deletion:{$user->id}";
    }
}

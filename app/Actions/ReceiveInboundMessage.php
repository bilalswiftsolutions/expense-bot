<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\InboundMessage;
use App\Jobs\ProcessIncomingMessage;
use App\Models\IncomingMessage;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The single entrance for every incoming message, whichever WhatsApp gateway
 * delivered it. A message is only queued for a reply when it passes all of
 * these checks, each of which keeps the bot's number looking like a normal
 * person's account:
 *
 *  - the sender is allowed (an optional allowlist, for testing);
 *  - it is not the bot's own number;
 *  - it is recent, so a reconnect never triggers a burst of replies to a
 *    backlog of old messages;
 *  - it has not been seen before;
 *  - the sender is not writing faster than a person would.
 */
final readonly class ReceiveInboundMessage
{
    /**
     * @param  list<string>  $allowedPhones
     * @param  array{messages_per_minute: int, messages_per_hour: int, max_message_age_seconds: int}  $limits
     */
    public function __construct(
        private RegisterIncomingMessage $register,
        #[Config('expenses.allowed_phones')] private array $allowedPhones,
        #[Config('expenses.bot_phone')] private ?string $botPhone,
        #[Config('expenses.inbound')] private array $limits,
    ) {}

    public function handle(InboundMessage $inbound): ?IncomingMessage
    {
        $reason = $this->rejectionReason($inbound);

        if ($reason !== null) {
            Log::info('Incoming WhatsApp message ignored', ['reason' => $reason, 'from' => $inbound->from]);

            return null;
        }

        $message = $this->register->handle($inbound);

        if ($message->wasRecentlyCreated) {
            ProcessIncomingMessage::dispatch($message->id);
        }

        return $message;
    }

    private function rejectionReason(InboundMessage $inbound): ?string
    {
        if ($this->allowedPhones !== [] && ! in_array($inbound->from, $this->allowedPhones, true)) {
            return 'not_on_allowlist';
        }

        if ($this->botPhone !== null && $inbound->from === $this->botPhone) {
            return 'own_number';
        }

        if ($inbound->sentAt !== null && $inbound->sentAt < now()->getTimestamp() - $this->limits['max_message_age_seconds']) {
            return 'too_old';
        }

        if (IncomingMessage::query()->where('whatsapp_message_id', $inbound->id)->exists()) {
            return 'duplicate';
        }

        if ($this->exceedsRateLimit($inbound->from)) {
            return 'rate_limited';
        }

        return null;
    }

    private function exceedsRateLimit(string $phone): bool
    {
        $windows = [
            "inbound:{$phone}:minute" => [$this->limits['messages_per_minute'], 60],
            "inbound:{$phone}:hour" => [$this->limits['messages_per_hour'], 3600],
        ];

        foreach ($windows as $key => [$max, $seconds]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return true;
            }
        }

        foreach ($windows as $key => [, $seconds]) {
            RateLimiter::hit($key, $seconds);
        }

        return false;
    }
}

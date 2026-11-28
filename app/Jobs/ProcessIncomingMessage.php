<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\HandleIncomingMessage;
use App\Contracts\WhatsAppClient;
use App\Enums\IncomingMessageStatus;
use App\Models\IncomingMessage;
use App\Services\WhatsApp\HumanPacer;
use App\Services\WhatsApp\ReplySender;
use App\Support\ReplyFormatter;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs in the background so the webhook can answer immediately.
 * Calling an AI model takes seconds; a webhook has to reply in well under one.
 */
class ProcessIncomingMessage implements ShouldQueue
{
    use Queueable;

    /**
     * Real errors (for example the AI provider being down) are retried this
     * many times. Waiting for the reply rate limit does not count.
     */
    public int $maxExceptions = 3;

    /**
     * Long enough for a list of about 2,000 items: blocks of 40 lines, six at
     * a time, each allowed EXPENSES_INTERPRETER_TIMEOUT (90 seconds), plus the
     * typing pause. Must stay below the queue connection's retry_after
     * (REDIS_QUEUE_RETRY_AFTER, 480 seconds), or a second worker could pick
     * the job up while this one is still running.
     */
    public int $timeout = 420;

    public function __construct(public int $incomingMessageId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    /**
     * A cap on replies per minute across all users, so a sudden rush of
     * messages never turns into a burst of sends from one number.
     *
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('whatsapp-replies')];
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(30);
    }

    public function handle(
        HandleIncomingMessage $handler,
        ReplySender $replies,
        WhatsAppClient $whatsApp,
        HumanPacer $pacer,
    ): void {
        $message = IncomingMessage::query()->with('user')->find($this->incomingMessageId);

        if (! $message instanceof IncomingMessage || $message->isFinished()) {
            return;
        }

        $phone = $message->user->phone;

        rescue(fn () => $whatsApp->markAsRead($phone, $message->whatsapp_message_id), report: false);

        $typingSince = $pacer->startTyping($phone);

        try {
            $reply = $handler->handle($message);
        } catch (Throwable $exception) {
            $pacer->stopTyping($phone);

            throw $exception;
        }

        try {
            $pacer->finishTyping($phone, $reply->text, $typingSince);
            $replies->send($phone, $reply);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Called once every attempt has failed, for example when the AI provider
     * is unreachable. The user is told, so a message never disappears silently.
     */
    public function failed(?Throwable $exception): void
    {
        $message = IncomingMessage::query()->with('user')->find($this->incomingMessageId);

        if (! $message instanceof IncomingMessage || $message->isFinished()) {
            return;
        }

        $message->update([
            'status' => IncomingMessageStatus::Failed,
            'error' => Str::limit((string) $exception?->getMessage(), 500),
            'processed_at' => now(),
        ]);

        rescue(fn () => app(WhatsAppClient::class)->sendText(
            $message->user->phone,
            app(ReplyFormatter::class)->failed(),
        ));
    }
}

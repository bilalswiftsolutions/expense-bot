<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\HandleIncomingMessage;
use App\Contracts\WhatsAppClient;
use App\Enums\IncomingMessageStatus;
use App\Models\IncomingMessage;
use App\Services\WhatsApp\ReplySender;
use App\Support\ReplyFormatter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Runs in the background so the webhook can answer Meta immediately.
 * Calling an AI model takes seconds; a webhook has to reply in well under one.
 */
class ProcessIncomingMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Must stay below the queue connection's retry_after (90 seconds), or a
     * second worker could pick the job up while this one is still running.
     */
    public int $timeout = 75;

    public function __construct(public int $incomingMessageId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 30];
    }

    public function handle(HandleIncomingMessage $handler, ReplySender $replies, WhatsAppClient $whatsApp): void
    {
        $message = IncomingMessage::query()->with('user')->find($this->incomingMessageId);

        if (! $message instanceof IncomingMessage || $message->isFinished()) {
            return;
        }

        rescue(fn () => $whatsApp->markAsRead($message->whatsapp_message_id));

        $reply = $handler->handle($message);

        try {
            $replies->send($message->user->phone, $reply);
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

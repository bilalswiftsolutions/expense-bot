<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Stand-in used while developing without a WhatsApp connection.
 * Nothing is sent: messages go to the log and charts are saved to disk.
 */
final readonly class LogWhatsAppClient implements WhatsAppClient
{
    public function sendText(string $to, string $text): void
    {
        Log::info('WhatsApp text (not sent, log driver)', ['to' => $to, 'text' => $text]);
    }

    public function sendImage(string $to, string $png, ?string $caption = null): void
    {
        $path = 'whatsapp-outbox/'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.png';

        Storage::disk('local')->put($path, $png);

        Log::info('WhatsApp image (not sent, log driver)', ['to' => $to, 'caption' => $caption, 'saved_to' => $path]);
    }

    public function markAsRead(string $from, string $messageId): void
    {
        Log::debug('WhatsApp read receipt (not sent, log driver)', ['from' => $from, 'message_id' => $messageId]);
    }

    public function setTyping(string $to, bool $typing): void
    {
        //
    }
}

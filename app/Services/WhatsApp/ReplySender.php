<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use App\Data\BotReply;

final readonly class ReplySender
{
    public function __construct(private WhatsAppClient $whatsApp) {}

    /**
     * The text always goes first. If the chart then fails to send, the user
     * still has their numbers.
     */
    public function send(string $to, BotReply $reply): void
    {
        $this->whatsApp->sendText($to, $reply->text);

        if ($reply->imagePng !== null) {
            $this->whatsApp->sendImage($to, $reply->imagePng, $reply->imageCaption);
        }
    }
}

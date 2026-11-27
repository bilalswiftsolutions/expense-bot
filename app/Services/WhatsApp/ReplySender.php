<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use App\Data\BotReply;

final readonly class ReplySender
{
    /**
     * WhatsApp's limit for an image caption.
     */
    private const int CAPTION_LIMIT = 1024;

    public function __construct(private WhatsAppClient $whatsApp) {}

    /**
     * Send as few messages as possible: a reply with a chart goes out as one
     * image with the text as its caption. Only when the text is too long for
     * a caption does it go first, followed by the chart.
     */
    public function send(string $to, BotReply $reply): void
    {
        if ($reply->imagePng === null) {
            $this->whatsApp->sendText($to, $reply->text);

            return;
        }

        if (mb_strlen($reply->text) <= self::CAPTION_LIMIT) {
            $this->whatsApp->sendImage($to, $reply->imagePng, $reply->text);

            return;
        }

        $this->whatsApp->sendText($to, $reply->text);
        $this->whatsApp->sendImage($to, $reply->imagePng, $reply->imageCaption);
    }
}

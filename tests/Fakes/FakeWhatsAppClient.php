<?php

declare(strict_types=1);

namespace Tests\Fakes;

use App\Contracts\WhatsAppClient;
use RuntimeException;

final class FakeWhatsAppClient implements WhatsAppClient
{
    /** @var list<array{to: string, text: string}> */
    public array $texts = [];

    /** @var list<array{to: string, png: string, caption: ?string}> */
    public array $images = [];

    /** @var list<string> */
    public array $read = [];

    public bool $failOnSend = false;

    public function sendText(string $to, string $text): void
    {
        if ($this->failOnSend) {
            throw new RuntimeException('WhatsApp is unavailable.');
        }

        $this->texts[] = ['to' => $to, 'text' => $text];
    }

    public function sendImage(string $to, string $png, ?string $caption = null): void
    {
        $this->images[] = ['to' => $to, 'png' => $png, 'caption' => $caption];
    }

    public function markAsRead(string $messageId): void
    {
        $this->read[] = $messageId;
    }
}

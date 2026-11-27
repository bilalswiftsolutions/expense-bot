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

    /**
     * Every call in the order it happened, for checking the sequence.
     *
     * @var list<string>
     */
    public array $calls = [];

    public bool $failOnSend = false;

    public bool $failOnTyping = false;

    public function sendText(string $to, string $text): void
    {
        if ($this->failOnSend) {
            throw new RuntimeException('WhatsApp is unavailable.');
        }

        $this->calls[] = 'text';
        $this->texts[] = ['to' => $to, 'text' => $text];
    }

    public function sendImage(string $to, string $png, ?string $caption = null): void
    {
        if ($this->failOnSend) {
            throw new RuntimeException('WhatsApp is unavailable.');
        }

        $this->calls[] = 'image';
        $this->images[] = ['to' => $to, 'png' => $png, 'caption' => $caption];
    }

    public function markAsRead(string $from, string $messageId): void
    {
        $this->calls[] = 'read';
        $this->read[] = $messageId;
    }

    public function setTyping(string $to, bool $typing): void
    {
        if ($this->failOnTyping) {
            throw new RuntimeException('WAHA is busy.');
        }

        $this->calls[] = $typing ? 'typing:on' : 'typing:off';
    }
}

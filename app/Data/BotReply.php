<?php

declare(strict_types=1);

namespace App\Data;

/**
 * What the bot sends back: a text message and, optionally, a chart image.
 */
final readonly class BotReply
{
    public function __construct(
        public string $text,
        public ?string $imagePng = null,
        public ?string $imageCaption = null,
    ) {}

    public function hasImage(): bool
    {
        return $this->imagePng !== null;
    }
}

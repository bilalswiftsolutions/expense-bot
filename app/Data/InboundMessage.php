<?php

declare(strict_types=1);

namespace App\Data;

/**
 * One message taken out of a webhook payload, whichever WhatsApp gateway
 * delivered it.
 */
final readonly class InboundMessage
{
    public function __construct(
        public string $id,
        public string $from,
        public string $type,
        public ?string $text = null,
        public ?string $profileName = null,
        public ?int $sentAt = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Contracts;

interface WhatsAppClient
{
    public function sendText(string $to, string $text): void;

    public function sendImage(string $to, string $png, ?string $caption = null): void;

    public function markAsRead(string $messageId): void;
}

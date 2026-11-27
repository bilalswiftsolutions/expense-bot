<?php

declare(strict_types=1);

namespace App\Contracts;

interface WhatsAppClient
{
    public function sendText(string $to, string $text): void;

    public function sendImage(string $to, string $png, ?string $caption = null): void;

    /**
     * Show the user's message as read (blue ticks).
     */
    public function markAsRead(string $from, string $messageId): void;

    /**
     * Show or hide "typing…" in the user's chat.
     */
    public function setTyping(string $to, bool $typing): void;
}

<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Data\InboundMessage;

/**
 * Reads a WAHA "message" webhook and returns the message only when it is a
 * one-to-one chat from another person.
 *
 * Everything else is dropped here: the bot's own messages (replying to them
 * would loop), groups, channels, broadcasts and Status updates. A bot that
 * talks in groups or to people who did not write to it is the fastest way
 * to get a number blocked.
 */
final readonly class WahaPayloadParser
{
    public function __construct(private WahaWhatsAppClient $waha) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function message(array $payload): ?InboundMessage
    {
        if (($payload['event'] ?? null) !== 'message' || ! is_array($payload['payload'] ?? null)) {
            return null;
        }

        $message = $payload['payload'];

        $id = $message['id'] ?? null;
        $from = $message['from'] ?? null;

        if (! is_string($id) || ! is_string($from) || ($message['fromMe'] ?? false) === true) {
            return null;
        }

        $phone = $this->phoneFrom($from);

        if ($phone === null) {
            return null;
        }

        $body = $message['body'] ?? null;
        $hasMedia = ($message['hasMedia'] ?? false) === true;
        $isText = ! $hasMedia && is_string($body) && trim($body) !== '';
        $timestamp = $message['timestamp'] ?? null;

        return new InboundMessage(
            id: $id,
            from: $phone,
            type: $isText ? 'text' : ($hasMedia ? 'media' : 'unsupported'),
            text: $isText ? $body : null,
            profileName: $this->profileName($message),
            sentAt: is_numeric($timestamp) ? (int) $timestamp : null,
        );
    }

    /**
     * WhatsApp identifies a person as "<number>@c.us" (or "@s.whatsapp.net"),
     * or sometimes only by a hidden id "<id>@lid", which WAHA can translate
     * back to the number. Any other suffix is a group, channel or broadcast.
     */
    private function phoneFrom(string $from): ?string
    {
        [$user, $server] = array_pad(explode('@', $from, 2), 2, '');

        $phone = match ($server) {
            'c.us', 's.whatsapp.net' => $user,
            'lid' => $this->waha->phoneForLid($from),
            default => null,
        };

        return $phone !== null && ctype_digit($phone) ? $phone : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function profileName(array $message): ?string
    {
        $data = is_array($message['_data'] ?? null) ? $message['_data'] : [];

        foreach ([$message['notifyName'] ?? null, $data['notifyName'] ?? null, $data['pushName'] ?? null, $data['PushName'] ?? null] as $name) {
            if (is_string($name) && trim($name) !== '') {
                return trim($name);
            }
        }

        return null;
    }
}

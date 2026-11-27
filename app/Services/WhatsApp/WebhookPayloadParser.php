<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Data\InboundMessage;

/**
 * Reads the nested payload Meta's Cloud API posts to the webhook and returns
 * only the messages users sent. Delivery and read receipts are skipped.
 */
final readonly class WebhookPayloadParser
{
    /**
     * @param  array<string, mixed>  $payload
     * @return list<InboundMessage>
     */
    public function messages(array $payload): array
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return [];
        }

        $messages = [];

        foreach ($this->listOf($payload['entry'] ?? null) as $entry) {
            foreach ($this->listOf($entry['changes'] ?? null) as $change) {
                $value = $change['value'] ?? null;

                if (($change['field'] ?? null) !== 'messages' || ! is_array($value)) {
                    continue;
                }

                $names = $this->profileNames($value);

                foreach ($this->listOf($value['messages'] ?? null) as $message) {
                    $id = $message['id'] ?? null;
                    $from = $message['from'] ?? null;
                    $type = $message['type'] ?? null;

                    if (! is_string($id) || ! is_string($from) || ! is_string($type) || ! ctype_digit($from)) {
                        continue;
                    }

                    $text = $message['text']['body'] ?? null;
                    $timestamp = $message['timestamp'] ?? null;

                    $messages[] = new InboundMessage(
                        id: $id,
                        from: $from,
                        type: $type,
                        text: $type === 'text' && is_string($text) ? $text : null,
                        profileName: $names[$from] ?? null,
                        sentAt: is_numeric($timestamp) ? (int) $timestamp : null,
                    );
                }
            }
        }

        return $messages;
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, string>
     */
    private function profileNames(array $value): array
    {
        $names = [];

        foreach ($this->listOf($value['contacts'] ?? null) as $contact) {
            $waId = $contact['wa_id'] ?? null;
            $name = $contact['profile']['name'] ?? null;

            if (is_string($waId) && is_string($name)) {
                $names[$waId] = $name;
            }
        }

        return $names;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listOf(mixed $value): array
    {
        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }
}

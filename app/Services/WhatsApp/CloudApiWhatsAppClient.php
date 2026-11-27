<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Sends messages through Meta's WhatsApp Cloud API.
 *
 * Requests are not retried here: sending is not idempotent, so a retry after
 * a slow response could deliver the same message twice.
 */
final readonly class CloudApiWhatsAppClient implements WhatsAppClient
{
    public function __construct(
        private string $accessToken,
        private string $phoneNumberId,
        private string $graphVersion,
    ) {}

    public function sendText(string $to, string $text): void
    {
        $this->request()->post('messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $text],
        ])->throw();
    }

    public function sendImage(string $to, string $png, ?string $caption = null): void
    {
        $mediaId = $this->request()
            ->attach('file', $png, 'chart.png', ['Content-Type' => 'image/png'])
            ->post('media', [
                'messaging_product' => 'whatsapp',
                'type' => 'image/png',
            ])
            ->throw()
            ->json('id');

        $this->request()->post('messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'image',
            'image' => array_filter(['id' => $mediaId, 'caption' => $caption]),
        ])->throw();
    }

    public function markAsRead(string $from, string $messageId): void
    {
        $this->request()->post('messages', [
            'messaging_product' => 'whatsapp',
            'status' => 'read',
            'message_id' => $messageId,
        ])->throw();
    }

    /**
     * The Cloud API has no separate typing switch, so this does nothing.
     * The official API is not at risk of being blocked for automation.
     */
    public function setTyping(string $to, bool $typing): void
    {
        //
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl("https://graph.facebook.com/{$this->graphVersion}/{$this->phoneNumberId}")
            ->withToken($this->accessToken)
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(15);
    }
}

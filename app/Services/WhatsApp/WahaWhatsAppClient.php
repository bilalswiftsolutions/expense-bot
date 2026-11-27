<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use GdImage;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Sends messages through WAHA, a self-hosted gateway that is logged in to a
 * normal WhatsApp account the same way WhatsApp Web is.
 *
 * WAHA is unofficial, so WhatsApp can block the linked number. Requests are
 * never retried automatically: a retried send can deliver a message twice,
 * and repeated identical messages are a typical spam signal.
 */
final readonly class WahaWhatsAppClient implements WhatsAppClient
{
    public function __construct(
        private string $baseUrl,
        private string $apiKey,
        private string $session,
    ) {}

    public function sendText(string $to, string $text): void
    {
        $this->request()->post('api/sendText', [
            'session' => $this->session,
            'chatId' => $this->chatId($to),
            'text' => $text,
            'linkPreview' => false,
        ])->throw();
    }

    public function sendImage(string $to, string $png, ?string $caption = null): void
    {
        $this->request()->post('api/sendImage', array_filter([
            'session' => $this->session,
            'chatId' => $this->chatId($to),
            'file' => [
                'mimetype' => 'image/jpeg',
                'filename' => 'chart.jpg',
                'data' => base64_encode($this->toJpeg($png)),
            ],
            'caption' => $caption,
        ], fn (mixed $value): bool => $value !== null))->throw();
    }

    public function markAsRead(string $from, string $messageId): void
    {
        $this->request()->post('api/sendSeen', [
            'session' => $this->session,
            'chatId' => $this->chatId($from),
            'messageIds' => [$messageId],
        ])->throw();
    }

    public function setTyping(string $to, bool $typing): void
    {
        $this->request()->post($typing ? 'api/startTyping' : 'api/stopTyping', [
            'session' => $this->session,
            'chatId' => $this->chatId($to),
        ])->throw();
    }

    /**
     * Look up the phone number behind a hidden WhatsApp id ("…@lid").
     * WhatsApp sometimes identifies a sender this way instead of by number.
     */
    public function phoneForLid(string $lid): ?string
    {
        $response = $this->request()->get('api/'.rawurlencode($this->session).'/lids/'.rawurlencode($lid));

        if (! $response->successful()) {
            return null;
        }

        $phoneNumber = $response->json('pn') ?? $response->json('phoneNumber');

        if (! is_string($phoneNumber)) {
            return null;
        }

        $digits = strstr($phoneNumber, '@', true) ?: $phoneNumber;

        return ctype_digit($digits) ? $digits : null;
    }

    private function chatId(string $phone): string
    {
        return $phone.'@c.us';
    }

    /**
     * WAHA's documentation says WhatsApp handles JPEG images best, and charts
     * are rendered as PNG. Falls back to the PNG if conversion is impossible.
     */
    private function toJpeg(string $png): string
    {
        $image = @imagecreatefromstring($png);

        if (! $image instanceof GdImage) {
            return $png;
        }

        $canvas = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        ob_start();
        imagejpeg($canvas, null, 90);

        return (string) ob_get_clean();
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withHeaders(['X-Api-Key' => $this->apiKey])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(30);
    }
}

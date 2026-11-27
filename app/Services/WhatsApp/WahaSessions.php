<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use Illuminate\Container\Attributes\Config;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Manages the WAHA session: the link between WAHA and one WhatsApp number.
 */
final readonly class WahaSessions
{
    /**
     * @param  array{url: string, api_key: ?string, session: string, webhook_url: string, webhook_secret: ?string}  $waha
     */
    public function __construct(
        #[Config('services.waha')] private array $waha,
    ) {}

    /**
     * Create the session, or update it if it exists, and make sure it runs.
     *
     * The session settings are part of the anti-blocking protection: WAHA is
     * told to drop groups, channels, broadcasts and Status updates before they
     * ever reach the app, and to report itself as an ordinary linked device.
     */
    public function configure(): void
    {
        if ($this->status() === null) {
            $this->request()->post('api/sessions', [
                'name' => $this->waha['session'],
                'start' => true,
                'config' => $this->sessionConfig(),
            ])->throw();
        } else {
            $this->request()->put('api/sessions/'.$this->session(), ['config' => $this->sessionConfig()])->throw();
        }

        $this->ensureRunning();
    }

    /**
     * WAHA can leave a session stopped after creating or updating it, so start
     * it explicitly. A failed session is restarted, as WAHA's docs advise.
     */
    private function ensureRunning(): void
    {
        $endpoint = match ($this->status()['status'] ?? null) {
            'STOPPED' => 'start',
            'FAILED' => 'restart',
            default => null,
        };

        if ($endpoint !== null) {
            $this->request()->post('api/sessions/'.$this->session().'/'.$endpoint)->throw();
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function status(): ?array
    {
        $response = $this->request()->get('api/sessions/'.$this->session());

        if ($response->notFound()) {
            return null;
        }

        /** @var array<string, mixed> */
        return $response->throw()->json();
    }

    public function qrCodePng(): ?string
    {
        $response = $this->request()
            ->accept('image/png')
            ->get('api/'.$this->session().'/auth/qr');

        return $response->successful() && str_starts_with($response->body(), "\x89PNG") ? $response->body() : null;
    }

    /**
     * Ask WhatsApp for an 8-character code to type on the phone, as an
     * alternative to scanning the QR code.
     */
    public function requestLinkCode(string $phone): ?string
    {
        $code = $this->request()
            ->post('api/'.$this->session().'/auth/request-code', ['phoneNumber' => $phone])
            ->throw()
            ->json('code');

        return is_string($code) ? $code : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionConfig(): array
    {
        return [
            'webhooks' => [[
                'url' => $this->waha['webhook_url'],
                'events' => ['message'],
                'hmac' => ['key' => (string) $this->waha['webhook_secret']],
                'retries' => ['policy' => 'exponential', 'delaySeconds' => 2, 'attempts' => 4],
            ]],
            'ignore' => [
                'status' => true,
                'groups' => true,
                'channels' => true,
                'broadcast' => true,
            ],
            'client' => [
                'deviceName' => 'Expense Bot',
                'browserName' => 'Chrome',
            ],
        ];
    }

    private function session(): string
    {
        return rawurlencode($this->waha['session']);
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl($this->waha['url'])
            ->withHeaders(['X-Api-Key' => (string) $this->waha['api_key']])
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(30);
    }
}

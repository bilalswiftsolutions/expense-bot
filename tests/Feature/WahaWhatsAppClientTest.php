<?php

declare(strict_types=1);

use App\Contracts\WhatsAppClient;
use App\Services\WhatsApp\WahaWhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

function wahaClient(): WahaWhatsAppClient
{
    return new WahaWhatsAppClient(baseUrl: 'http://waha.test', apiKey: 'key-123', session: 'default');
}

function tinyPng(): string
{
    $image = imagecreatetruecolor(4, 4);
    ob_start();
    imagepng($image);

    return (string) ob_get_clean();
}

it('sends text with link previews turned off', function (): void {
    Http::fake(['waha.test/*' => Http::response(['id' => 'true_923001112222@c.us_X'], 201)]);

    wahaClient()->sendText('923001112222', 'Saved 1 expense');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://waha.test/api/sendText'
        && $request->hasHeader('X-Api-Key', 'key-123')
        && $request->data() === [
            'session' => 'default',
            'chatId' => '923001112222@c.us',
            'text' => 'Saved 1 expense',
            'linkPreview' => false,
        ]);
});

it('sends a chart as a JPEG image with its caption', function (): void {
    Http::fake(['waha.test/*' => Http::response([], 201)]);

    wahaClient()->sendImage('923001112222', tinyPng(), 'This week');

    Http::assertSent(function (Request $request): bool {
        $jpeg = base64_decode((string) $request['file']['data'], true);

        return $request->url() === 'http://waha.test/api/sendImage'
            && $request['chatId'] === '923001112222@c.us'
            && $request['caption'] === 'This week'
            && $request['file']['mimetype'] === 'image/jpeg'
            && is_string($jpeg)
            && str_starts_with($jpeg, "\xFF\xD8");
    });
});

it('marks the exact message as read and toggles typing', function (): void {
    Http::fake(['waha.test/*' => Http::response([], 201)]);

    wahaClient()->markAsRead('923001112222', 'false_923001112222@c.us_AAA');
    wahaClient()->setTyping('923001112222', true);
    wahaClient()->setTyping('923001112222', false);

    $sent = Http::recorded()->map(fn (array $pair): array => [$pair[0]->url(), $pair[0]->data()])->all();

    expect($sent)->toBe([
        ['http://waha.test/api/sendSeen', ['session' => 'default', 'chatId' => '923001112222@c.us', 'messageIds' => ['false_923001112222@c.us_AAA']]],
        ['http://waha.test/api/startTyping', ['session' => 'default', 'chatId' => '923001112222@c.us']],
        ['http://waha.test/api/stopTyping', ['session' => 'default', 'chatId' => '923001112222@c.us']],
    ]);
});

it('throws instead of retrying when WAHA refuses a message', function (): void {
    Http::fake(['waha.test/*' => Http::response(['message' => 'server returned error 463'], 500)]);

    try {
        wahaClient()->sendText('923001112222', 'hello');
    } finally {
        Http::assertSentCount(1);
    }
})->throws(RequestException::class);

it('looks up the phone number behind a hidden @lid id', function (): void {
    Http::fake(['waha.test/api/default/lids/*' => Http::response(['lid' => '111@lid', 'pn' => '923001112222@c.us'])]);

    expect(wahaClient()->phoneForLid('111@lid'))->toBe('923001112222');
});

it('is used when the waha driver is configured', function (): void {
    config(['services.whatsapp.driver' => 'waha']);
    app()->forgetInstance(WhatsAppClient::class);

    expect(app(WhatsAppClient::class))->toBeInstanceOf(WahaWhatsAppClient::class);
});

it('refuses to start the waha driver without an API key', function (): void {
    config(['services.whatsapp.driver' => 'waha', 'services.waha.api_key' => null]);
    app()->forgetInstance(WhatsAppClient::class);

    app(WhatsAppClient::class);
})->throws(RuntimeException::class, 'WAHA_API_KEY');

<?php

declare(strict_types=1);

use App\Contracts\WhatsAppClient;
use App\Services\WhatsApp\CloudApiWhatsAppClient;
use App\Services\WhatsApp\LogWhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

function cloudClient(): CloudApiWhatsAppClient
{
    return new CloudApiWhatsAppClient(accessToken: 'token-123', phoneNumberId: 'PHONE_ID', graphVersion: 'v24.0');
}

it('sends a text message through the Cloud API', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT']]])]);

    cloudClient()->sendText('966500000001', 'Saved 1 expense');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v24.0/PHONE_ID/messages'
        && $request->hasHeader('Authorization', 'Bearer token-123')
        && $request['to'] === '966500000001'
        && $request['type'] === 'text'
        && $request['text']['body'] === 'Saved 1 expense');
});

it('uploads a chart and then sends it by its media id', function (): void {
    Http::fake([
        'graph.facebook.com/v24.0/PHONE_ID/media' => Http::response(['id' => 'MEDIA_1']),
        'graph.facebook.com/v24.0/PHONE_ID/messages' => Http::response(['messages' => [['id' => 'wamid.OUT']]]),
    ]);

    cloudClient()->sendImage('966500000001', "\x89PNG-bytes", 'This week by category');

    Http::assertSentCount(2);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/messages')
        && $request['type'] === 'image'
        && $request['image'] === ['id' => 'MEDIA_1', 'caption' => 'This week by category']);
});

it('throws when the Cloud API rejects a message', function (): void {
    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid token']], 401)]);

    cloudClient()->sendText('966500000001', 'hello');
})->throws(RequestException::class);

it('uses the log driver unless the cloud driver is configured', function (): void {
    config(['services.whatsapp.driver' => 'log']);
    app()->forgetInstance(WhatsAppClient::class);

    expect(app(WhatsAppClient::class))->toBeInstanceOf(LogWhatsAppClient::class);

    config([
        'services.whatsapp.driver' => 'cloud',
        'services.whatsapp.access_token' => 'token-123',
        'services.whatsapp.phone_number_id' => 'PHONE_ID',
    ]);
    app()->forgetInstance(WhatsAppClient::class);

    expect(app(WhatsAppClient::class))->toBeInstanceOf(CloudApiWhatsAppClient::class);
});

it('refuses to start the cloud driver without credentials', function (): void {
    config([
        'services.whatsapp.driver' => 'cloud',
        'services.whatsapp.access_token' => null,
        'services.whatsapp.phone_number_id' => null,
    ]);
    app()->forgetInstance(WhatsAppClient::class);

    app(WhatsAppClient::class);
})->throws(RuntimeException::class, 'WHATSAPP_ACCESS_TOKEN');

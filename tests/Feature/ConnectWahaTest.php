<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('local');
});

it('creates and starts the session with the anti-blocking settings, then saves the QR code', function (): void {
    Http::fake([
        'waha.test/api/sessions/default' => Http::sequence()
            ->push(['message' => 'Not found'], 404)
            ->push(['name' => 'default', 'status' => 'STOPPED'])
            ->push(['name' => 'default', 'status' => 'SCAN_QR_CODE']),
        'waha.test/api/sessions/default/start' => Http::response(['name' => 'default', 'status' => 'STARTING'], 201),
        'waha.test/api/sessions' => Http::response(['name' => 'default', 'status' => 'STOPPED'], 201),
        'waha.test/api/default/auth/qr' => Http::response("\x89PNG-qr", 200, ['Content-Type' => 'image/png']),
    ]);

    $this->artisan('waha:connect')->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://waha.test/api/sessions/default/start');

    Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
        && $request->url() === 'http://waha.test/api/sessions'
        && $request['name'] === 'default'
        && $request['start'] === true
        && $request['config']['ignore'] === ['status' => true, 'groups' => true, 'channels' => true, 'broadcast' => true]
        && $request['config']['webhooks'][0]['url'] === 'http://app.test/api/webhooks/waha'
        && $request['config']['webhooks'][0]['events'] === ['message']
        && $request['config']['webhooks'][0]['hmac'] === ['key' => 'test-waha-secret']);

    Storage::disk('local')->assertExists('waha-qr.png');
});

it('updates an existing session and confirms the linked number', function (): void {
    config(['expenses.bot_phone' => '923154224504']);

    Http::fake([
        'waha.test/api/sessions/default' => Http::sequence()
            ->push(['name' => 'default', 'status' => 'WORKING'])
            ->push(['name' => 'default', 'status' => 'WORKING'])
            ->push(['name' => 'default', 'status' => 'WORKING'])
            ->push(['name' => 'default', 'status' => 'WORKING', 'me' => ['id' => '923154224504@c.us']]),
    ]);

    $this->artisan('waha:connect')
        ->expectsOutputToContain('WhatsApp is linked as 923154224504.')
        ->doesntExpectOutputToContain('but the linked number is')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->method() === 'PUT'
        && ! isset($request['name'])
        && isset($request['config']['webhooks']));
});

it('can link with a code typed on the phone instead of a QR code', function (): void {
    config(['expenses.bot_phone' => '923154224504']);

    Http::fake([
        'waha.test/api/sessions/default' => Http::sequence()
            ->push(['message' => 'Not found'], 404)
            ->push(['name' => 'default', 'status' => 'SCAN_QR_CODE'])
            ->push(['name' => 'default', 'status' => 'SCAN_QR_CODE']),
        'waha.test/api/sessions' => Http::response(['name' => 'default', 'status' => 'STARTING'], 201),
        'waha.test/api/default/auth/request-code' => Http::response(['code' => 'ABCD-EFGH'], 201),
    ]);

    $this->artisan('waha:connect --code')
        ->expectsOutputToContain('ABCD-EFGH')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/auth/request-code')
        && $request['phoneNumber'] === '923154224504');
});

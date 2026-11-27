<?php

declare(strict_types=1);

use App\Jobs\ProcessIncomingMessage;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    Queue::fake();
});

/**
 * A WAHA "message" webhook, shaped like the example in WAHA's documentation.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function wahaPayload(array $overrides = []): array
{
    return [
        'id' => 'evt_01aaaaaaaaaaaaaaaaaaaaaaaa',
        'timestamp' => now()->getTimestampMs(),
        'event' => 'message',
        'session' => 'default',
        'engine' => 'GOWS',
        'payload' => [
            'id' => 'false_923001112222@c.us_AAAAAAAAAAAAAAAAAAAA',
            'timestamp' => now()->getTimestamp(),
            'from' => '923001112222@c.us',
            'fromMe' => false,
            'to' => '923154224504@c.us',
            'body' => 'coffee 150',
            'hasMedia' => false,
            '_data' => ['PushName' => 'Ali'],
            ...$overrides,
        ],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function postWaha(array $payload, ?string $secret = 'test-waha-secret'): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    return test()->call('POST', '/api/webhooks/waha', server: array_filter([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_WEBHOOK_HMAC' => $secret === null ? null : hash_hmac('sha512', $body, $secret),
        'HTTP_X_WEBHOOK_HMAC_ALGORITHM' => 'sha512',
    ]), content: $body);
}

it('rejects a webhook without a valid signature', function (?string $secret): void {
    postWaha(wahaPayload(), $secret)->assertForbidden();

    expect(IncomingMessage::query()->count())->toBe(0);

    Queue::assertNothingPushed();
})->with([
    'missing signature' => [null],
    'signed with another secret' => ['someone-elses-secret'],
]);

it('stores a direct message and queues the reply', function (): void {
    postWaha(wahaPayload())->assertOk();

    $user = User::query()->sole();

    expect($user)
        ->phone->toBe('923001112222')
        ->name->toBe('Ali')
        ->currency->toBe('PKR')
        ->timezone->toBe('Asia/Karachi');

    expect(IncomingMessage::query()->sole())
        ->whatsapp_message_id->toBe('false_923001112222@c.us_AAAAAAAAAAAAAAAAAAAA')
        ->type->toBe('text')
        ->body->toBe('coffee 150');

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('never answers chats that are not one-to-one with another person', function (array $overrides): void {
    postWaha(wahaPayload($overrides))->assertOk();

    expect(IncomingMessage::query()->count())->toBe(0);

    Queue::assertNothingPushed();
})->with([
    'the bot\'s own message' => [['fromMe' => true]],
    'a group' => [['from' => '120363000000000000@g.us']],
    'a Status update' => [['from' => 'status@broadcast']],
    'a channel' => [['from' => '120363000000000001@newsletter']],
]);

it('ignores events other than new messages', function (): void {
    postWaha([...wahaPayload(), 'event' => 'message.ack'])->assertOk();

    Queue::assertNothingPushed();
});

it('finds the phone number behind a hidden @lid sender', function (): void {
    Http::fake([
        'waha.test/api/default/lids/*' => Http::response(['lid' => '111222333@lid', 'pn' => '923001112222@c.us']),
    ]);

    postWaha(wahaPayload(['from' => '111222333@lid']))->assertOk();

    expect(User::query()->sole()->phone)->toBe('923001112222');

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('drops a hidden @lid sender whose number cannot be found', function (): void {
    Http::fake(['waha.test/*' => Http::response(['message' => 'Not found'], 404)]);

    postWaha(wahaPayload(['from' => '111222333@lid']))->assertOk();

    Queue::assertNothingPushed();
});

it('stores photos and voice notes so the user gets the "text only" reply', function (): void {
    postWaha(wahaPayload(['body' => '', 'hasMedia' => true]))->assertOk();

    expect(IncomingMessage::query()->sole())
        ->type->toBe('media')
        ->body->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

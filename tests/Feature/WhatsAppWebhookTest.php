<?php

declare(strict_types=1);

use App\Enums\IncomingMessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config([
        'services.whatsapp.app_secret' => 'test-app-secret',
        'services.whatsapp.verify_token' => 'test-verify-token',
    ]);

    Queue::fake();
});

/**
 * @return array<string, mixed>
 */
function webhookPayload(string $messageId = 'wamid.ABC', string $type = 'text', ?string $body = 'coffee 15'): array
{
    $message = ['from' => '966500000001', 'id' => $messageId, 'timestamp' => (string) now()->getTimestamp(), 'type' => $type];

    if ($body !== null) {
        $message['text'] = ['body' => $body];
    }

    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => 'WABA_ID',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '15550001111', 'phone_number_id' => 'PHONE_ID'],
                    'contacts' => [['profile' => ['name' => 'Sara'], 'wa_id' => '966500000001']],
                    'messages' => [$message],
                ],
            ]],
        ]],
    ];
}

/**
 * @param  array<string, mixed>  $payload
 */
function postSigned(array $payload, ?string $secret = 'test-app-secret'): TestResponse
{
    $body = json_encode($payload, JSON_THROW_ON_ERROR);

    return test()->call('POST', '/api/webhooks/whatsapp', server: array_filter([
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_HUB_SIGNATURE_256' => $secret === null ? null : 'sha256='.hash_hmac('sha256', $body, $secret),
    ]), content: $body);
}

it('answers the verification handshake from Meta', function (): void {
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=1158201444')
        ->assertOk()
        ->assertContent('1158201444');
});

it('refuses the handshake when the verify token is wrong', function (): void {
    $this->get('/api/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1')
        ->assertForbidden();
});

it('rejects a webhook without a valid signature', function (?string $secret): void {
    postSigned(webhookPayload(), $secret)->assertForbidden();

    expect(IncomingMessage::query()->count())->toBe(0);

    Queue::assertNothingPushed();
})->with([
    'missing signature' => [null],
    'signed with another secret' => ['someone-elses-secret'],
]);

it('stores the message, creates the user and queues processing', function (): void {
    postSigned(webhookPayload())->assertOk();

    $user = User::query()->sole();
    $message = IncomingMessage::query()->sole();

    expect($user)
        ->phone->toBe('966500000001')
        ->name->toBe('Sara')
        ->currency->toBe('SAR')
        ->timezone->toBe('Asia/Riyadh');

    expect($message)
        ->user_id->toBe($user->id)
        ->whatsapp_message_id->toBe('wamid.ABC')
        ->body->toBe('coffee 15')
        ->status->toBe(IncomingMessageStatus::Received);

    Queue::assertPushed(
        ProcessIncomingMessage::class,
        fn (ProcessIncomingMessage $job): bool => $job->incomingMessageId === $message->id,
    );
});

it('processes a message only once when Meta retries the webhook', function (): void {
    postSigned(webhookPayload())->assertOk();
    postSigned(webhookPayload())->assertOk();

    expect(IncomingMessage::query()->count())->toBe(1)
        ->and(User::query()->count())->toBe(1);

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('keeps non-text messages so the user can be told they are unsupported', function (): void {
    postSigned(webhookPayload(type: 'audio', body: null))->assertOk();

    expect(IncomingMessage::query()->sole())
        ->type->toBe('audio')
        ->body->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('ignores delivery receipts and unrelated payloads', function (array $payload): void {
    postSigned($payload)->assertOk();

    expect(IncomingMessage::query()->count())->toBe(0);

    Queue::assertNothingPushed();
})->with([
    'status update' => [[
        'object' => 'whatsapp_business_account',
        'entry' => [['changes' => [['field' => 'messages', 'value' => ['statuses' => [['id' => 'wamid.X', 'status' => 'read']]]]]]],
    ]],
    'another product' => [['object' => 'page', 'entry' => []]],
    'empty body' => [[]],
]);

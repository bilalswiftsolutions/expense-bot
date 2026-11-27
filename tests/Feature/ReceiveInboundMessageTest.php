<?php

declare(strict_types=1);

use App\Actions\ReceiveInboundMessage;
use App\Data\InboundMessage;
use App\Jobs\ProcessIncomingMessage;
use App\Models\IncomingMessage;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake();
});

function inbound(string $from = '923001112222', ?int $sentAt = null): InboundMessage
{
    return new InboundMessage(
        id: 'msg-'.Str::uuid()->toString(),
        from: $from,
        type: 'text',
        text: 'coffee 150',
        sentAt: $sentAt ?? now()->getTimestamp(),
    );
}

function receive(InboundMessage $message): ?IncomingMessage
{
    return app(ReceiveInboundMessage::class)->handle($message);
}

it('accepts a normal message and queues a reply', function (): void {
    expect(receive(inbound()))->toBeInstanceOf(IncomingMessage::class);

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('only answers numbers on the allowlist when one is set', function (): void {
    config(['expenses.allowed_phones' => ['923001112222']]);

    expect(receive(inbound('923001112222')))->not->toBeNull()
        ->and(receive(inbound('923009998888')))->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('answers nobody when the allowlist is "none"', function (): void {
    config(['expenses.allowed_phones' => ['none']]);

    expect(receive(inbound()))->toBeNull();

    Queue::assertNothingPushed();
});

it('never answers the bot\'s own number', function (): void {
    config(['expenses.bot_phone' => '923154224504']);

    expect(receive(inbound('923154224504')))->toBeNull();

    Queue::assertNothingPushed();
});

it('never answers old messages, for example a backlog after reconnecting', function (): void {
    expect(receive(inbound(sentAt: now()->subMinutes(6)->getTimestamp())))->toBeNull()
        ->and(receive(inbound(sentAt: now()->subMinutes(4)->getTimestamp())))->not->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 1);
});

it('ignores a sender who writes faster than a person would', function (): void {
    foreach (range(1, 6) as $i) {
        expect(receive(inbound()))->not->toBeNull();
    }

    expect(receive(inbound()))->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 6);

    $this->travel(61)->seconds();

    expect(receive(inbound()))->not->toBeNull();
});

it('caps each sender per hour as well as per minute', function (): void {
    config(['expenses.inbound.messages_per_minute' => 100, 'expenses.inbound.messages_per_hour' => 3]);

    foreach (range(1, 3) as $i) {
        receive(inbound());
    }

    expect(receive(inbound()))->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 3);
});

it('limits each sender separately', function (): void {
    foreach (range(1, 6) as $i) {
        receive(inbound('923001112222'));
    }

    expect(receive(inbound('923003334444')))->not->toBeNull();
});

it('does not count a re-delivered message against the sender\'s limit', function (): void {
    $message = inbound();

    receive($message);

    foreach (range(1, 10) as $i) {
        expect(receive($message))->toBeNull();
    }

    expect(receive(inbound()))->not->toBeNull();

    Queue::assertPushed(ProcessIncomingMessage::class, 2);
});

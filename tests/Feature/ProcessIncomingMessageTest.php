<?php

declare(strict_types=1);

use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Enums\IncomingMessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Expense;
use App\Models\IncomingMessage;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval as Duration;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Riyadh'));

    fakeCharts();

    $this->whatsApp = fakeWhatsApp();
    $this->user = User::factory()->create(['phone' => '966500000001']);
});

it('reads, types, waits, then sends a summary as one image with the text as caption', function (): void {
    Expense::factory()->for($this->user)->create(['amount' => 60]);

    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'show_summary', 'period' => 'this_month'])]);

    $message = IncomingMessage::factory()->for($this->user)->create(['body' => 'summary']);

    ProcessIncomingMessage::dispatchSync($message->id);

    expect($this->whatsApp->calls)->toBe(['read', 'typing:on', 'typing:off', 'image'])
        ->and($this->whatsApp->read)->toBe([$message->whatsapp_message_id])
        ->and($this->whatsApp->texts)->toBeEmpty()
        ->and($this->whatsApp->images)->toHaveCount(1)
        ->and($this->whatsApp->images[0]['to'])->toBe('966500000001')
        ->and($this->whatsApp->images[0]['caption'])->toContain('*This month*');

    Sleep::assertSleptTimes(1);
});

it('waits a human typing time before a text reply', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [['description' => 'coffee', 'amount' => 15, 'category' => 'food', 'date' => null]],
    ])]);

    $message = IncomingMessage::factory()->for($this->user)->create();

    ProcessIncomingMessage::dispatchSync($message->id);

    expect($this->whatsApp->calls)->toBe(['read', 'typing:on', 'typing:off', 'text']);

    Sleep::assertSlept(fn (Duration $duration): bool => $duration->totalMilliseconds >= 2000
        && $duration->totalMilliseconds <= 9500);
});

it('stops typing when the AI call fails, so the job can be retried', function (): void {
    ExpenseMessageInterpreter::fake(fn () => throw new RuntimeException('Ollama is down'));

    $message = IncomingMessage::factory()->for($this->user)->create();

    expect(fn () => app()->call([new ProcessIncomingMessage($message->id), 'handle']))
        ->toThrow(RuntimeException::class, 'Ollama is down');

    expect($this->whatsApp->calls)->toBe(['read', 'typing:on', 'typing:off'])
        ->and($message->refresh()->status)->toBe(IncomingMessageStatus::Received);
});

it('limits replies per minute across all users', function (): void {
    expect((new ProcessIncomingMessage(1))->middleware())
        ->sequence(fn ($middleware) => $middleware->toBeInstanceOf(RateLimited::class));
});

it('does nothing for a message that was already handled', function (): void {
    ExpenseMessageInterpreter::fake();

    $message = IncomingMessage::factory()->for($this->user)->create([
        'status' => IncomingMessageStatus::Processed,
    ]);

    ProcessIncomingMessage::dispatchSync($message->id);

    ExpenseMessageInterpreter::assertNeverPrompted();

    expect($this->whatsApp->texts)->toBeEmpty();
});

it('keeps the saved expenses when the reply cannot be delivered', function (): void {
    ExpenseMessageInterpreter::fake([interpretation([
        'expenses' => [['description' => 'coffee', 'amount' => 15, 'category' => 'food', 'date' => null]],
    ])]);

    $this->whatsApp->failOnSend = true;

    $message = IncomingMessage::factory()->for($this->user)->create();

    ProcessIncomingMessage::dispatchSync($message->id);

    expect(Expense::query()->count())->toBe(1)
        ->and($message->refresh()->status)->toBe(IncomingMessageStatus::Processed);
});

it('marks the message failed and tells the user after the last attempt', function (): void {
    $message = IncomingMessage::factory()->for($this->user)->create();

    (new ProcessIncomingMessage($message->id))->failed(new RuntimeException('AI provider is down'));

    expect($message->refresh())
        ->status->toBe(IncomingMessageStatus::Failed)
        ->error->toBe('AI provider is down');

    expect($this->whatsApp->texts)->toHaveCount(1)
        ->and($this->whatsApp->texts[0]['text'])->toContain('Something went wrong');
});

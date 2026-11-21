<?php

declare(strict_types=1);

use App\Ai\Agents\ExpenseMessageInterpreter;
use App\Enums\IncomingMessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Expense;
use App\Models\IncomingMessage;
use App\Models\User;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-18 12:00', 'Asia/Riyadh'));

    fakeCharts();

    $this->whatsApp = fakeWhatsApp();
    $this->user = User::factory()->create(['phone' => '966500000001']);
});

it('replies on WhatsApp with the text first and the chart second', function (): void {
    Expense::factory()->for($this->user)->create(['amount' => 60]);

    ExpenseMessageInterpreter::fake([interpretation(['intent' => 'show_summary', 'period' => 'this_month'])]);

    $message = IncomingMessage::factory()->for($this->user)->create(['body' => 'summary']);

    ProcessIncomingMessage::dispatchSync($message->id);

    expect($this->whatsApp->read)->toBe([$message->whatsapp_message_id])
        ->and($this->whatsApp->texts)->toHaveCount(1)
        ->and($this->whatsApp->texts[0]['to'])->toBe('966500000001')
        ->and($this->whatsApp->texts[0]['text'])->toContain('*This month*')
        ->and($this->whatsApp->images)->toHaveCount(1)
        ->and($this->whatsApp->images[0]['caption'])->toBe('This month by category');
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

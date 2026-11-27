<?php

declare(strict_types=1);

use App\Data\BotReply;
use App\Services\WhatsApp\HumanPacer;
use App\Services\WhatsApp\ReplySender;
use Carbon\CarbonInterval;
use Illuminate\Support\Sleep;

beforeEach(function (): void {
    $this->whatsApp = fakeWhatsApp();
});

it('sends a reply with a chart as a single image message', function (): void {
    app(ReplySender::class)->send('923001112222', new BotReply('Summary', "\x89PNG", 'This week by category'));

    expect($this->whatsApp->calls)->toBe(['image'])
        ->and($this->whatsApp->images[0]['caption'])->toBe('Summary');
});

it('splits text and chart only when the text is too long for a caption', function (): void {
    $long = str_repeat('a', 1025);

    app(ReplySender::class)->send('923001112222', new BotReply($long, "\x89PNG", 'This week by category'));

    expect($this->whatsApp->calls)->toBe(['text', 'image'])
        ->and($this->whatsApp->images[0]['caption'])->toBe('This week by category');
});

it('types for longer before longer replies, within the limits', function (): void {
    config(['expenses.pacing' => ['min_ms' => 2000, 'max_ms' => 8000, 'ms_per_character' => 25, 'jitter_ms' => 0]]);

    $pacer = app(HumanPacer::class);

    expect($pacer->typingTimeMs('ok'))->toBe(2050)
        ->and($pacer->typingTimeMs(str_repeat('a', 200)))->toBe(7000)
        ->and($pacer->typingTimeMs(str_repeat('a', 5000)))->toBe(8000);
});

it('adds random variation so no two replies take exactly the same time', function (): void {
    config(['expenses.pacing' => ['min_ms' => 2000, 'max_ms' => 8000, 'ms_per_character' => 0, 'jitter_ms' => 1500]]);

    $times = collect(range(1, 30))->map(fn (): int => app(HumanPacer::class)->typingTimeMs('hi'));

    expect($times->min())->toBeGreaterThanOrEqual(2000)
        ->and($times->max())->toBeLessThanOrEqual(3500)
        ->and($times->unique()->count())->toBeGreaterThan(1);
});

it('does not wait again for time already spent preparing the reply', function (): void {
    config(['expenses.pacing' => ['min_ms' => 2000, 'max_ms' => 8000, 'ms_per_character' => 0, 'jitter_ms' => 0]]);

    $pacer = app(HumanPacer::class);
    $startedTenSecondsAgo = hrtime(true) / 1_000_000 - 10_000;

    $pacer->finishTyping('923001112222', 'hi', $startedTenSecondsAgo);

    Sleep::assertNeverSlept();

    expect($this->whatsApp->calls)->toBe(['typing:off']);
});

it('keeps going when the typing indicator cannot be shown', function (): void {
    $this->whatsApp->failOnTyping = true;

    $pacer = app(HumanPacer::class);
    $pacer->finishTyping('923001112222', 'hi', $pacer->startTyping('923001112222'));

    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalMilliseconds > 0);
});

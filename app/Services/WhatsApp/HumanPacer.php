<?php

declare(strict_types=1);

namespace App\Services\WhatsApp;

use App\Contracts\WhatsAppClient;
use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Sleep;

/**
 * Makes replies arrive at the pace of a person typing, not a program.
 *
 * Instant answers with no "typing…" before them are one of the signals
 * WhatsApp uses to spot automated accounts. The pacer shows "typing…" while
 * the reply is prepared, then waits a random time that grows with the length
 * of the reply before it is sent.
 */
final readonly class HumanPacer
{
    /**
     * @param  array{min_ms: int, max_ms: int, ms_per_character: int, jitter_ms: int}  $pacing
     */
    public function __construct(
        private WhatsAppClient $whatsApp,
        #[Config('expenses.pacing')] private array $pacing,
    ) {}

    /**
     * Show "typing…" and return when it started, in milliseconds.
     */
    public function startTyping(string $to): float
    {
        rescue(fn () => $this->whatsApp->setTyping($to, true), report: false);

        return $this->nowMs();
    }

    /**
     * Wait out the rest of a natural typing time for this reply, counting the
     * time already spent preparing it, then hide "typing…".
     */
    public function finishTyping(string $to, string $reply, float $startedAtMs): void
    {
        $remaining = $this->typingTimeMs($reply) - ($this->nowMs() - $startedAtMs);

        if ($remaining > 0) {
            Sleep::for((int) $remaining)->milliseconds();
        }

        $this->stopTyping($to);
    }

    public function stopTyping(string $to): void
    {
        rescue(fn () => $this->whatsApp->setTyping($to, false), report: false);
    }

    public function typingTimeMs(string $reply): int
    {
        $base = $this->pacing['min_ms'] + mb_strlen($reply) * $this->pacing['ms_per_character'];

        return min($this->pacing['max_ms'], $base) + random_int(0, max(0, $this->pacing['jitter_ms']));
    }

    private function nowMs(): float
    {
        return hrtime(true) / 1_000_000;
    }
}

<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\InboundMessage;
use App\Enums\IncomingMessageStatus;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Container\Attributes\Config;

final readonly class RegisterIncomingMessage
{
    /**
     * @param  array<string, array{currency: string, timezone: string}>  $countryDefaults
     */
    public function __construct(
        #[Config('expenses.default_currency')] private string $defaultCurrency,
        #[Config('expenses.default_timezone')] private string $defaultTimezone,
        #[Config('expenses.country_defaults')] private array $countryDefaults,
    ) {}

    /**
     * Store a message and create its sender on first contact.
     *
     * A gateway can deliver the same message more than once, so the unique
     * WhatsApp message id makes the second arrival a no-op: check
     * wasRecentlyCreated before queueing.
     */
    public function handle(InboundMessage $inbound): IncomingMessage
    {
        $user = User::query()->firstOrCreate(
            ['phone' => $inbound->from],
            ['name' => $inbound->profileName, ...$this->defaultsFor($inbound->from)],
        );

        return IncomingMessage::query()->firstOrCreate(
            ['whatsapp_message_id' => $inbound->id],
            [
                'user_id' => $user->id,
                'type' => $inbound->type,
                'body' => $inbound->text,
                'status' => IncomingMessageStatus::Received,
            ],
        );
    }

    /**
     * Currency and timezone for a new user, from the country code at the start
     * of their number. The longest matching code wins.
     *
     * @return array{currency: string, timezone: string}
     */
    private function defaultsFor(string $phone): array
    {
        $codes = array_keys($this->countryDefaults);
        usort($codes, fn (int|string $a, int|string $b): int => strlen((string) $b) <=> strlen((string) $a));

        foreach ($codes as $code) {
            if (str_starts_with($phone, (string) $code)) {
                return $this->countryDefaults[$code];
            }
        }

        return ['currency' => $this->defaultCurrency, 'timezone' => $this->defaultTimezone];
    }
}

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
    public function __construct(
        #[Config('expenses.default_currency')] private string $defaultCurrency,
        #[Config('expenses.default_timezone')] private string $defaultTimezone,
    ) {}

    /**
     * Store a message and create its sender on first contact.
     *
     * Meta re-sends a webhook when it does not get a fast answer, so the same
     * message can arrive more than once. The unique WhatsApp message id makes
     * the second arrival a no-op: check wasRecentlyCreated before queueing.
     */
    public function handle(InboundMessage $inbound): IncomingMessage
    {
        $user = User::query()->firstOrCreate(
            ['phone' => $inbound->from],
            [
                'name' => $inbound->profileName,
                'currency' => $this->defaultCurrency,
                'timezone' => $this->defaultTimezone,
            ],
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
}

<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\IncomingMessageStatus;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IncomingMessage>
 */
class IncomingMessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'whatsapp_message_id' => 'wamid.'.fake()->unique()->regexify('[A-Za-z0-9]{32}'),
            'type' => IncomingMessage::TYPE_TEXT,
            'body' => 'coffee 15',
            'status' => IncomingMessageStatus::Received,
        ];
    }

    public function ofType(string $type): static
    {
        return $this->state(fn (): array => ['type' => $type, 'body' => null]);
    }
}

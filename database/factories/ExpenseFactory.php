<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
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
            'incoming_message_id' => null,
            'description' => fake()->words(2, true),
            'amount' => fake()->randomFloat(2, 5, 500),
            'currency' => 'SAR',
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'spent_on' => now()->toDateString(),
        ];
    }
}

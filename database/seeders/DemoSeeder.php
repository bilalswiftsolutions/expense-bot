<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ExpenseCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Two weeks of sample spending for one user, for trying summaries and
 * charts locally: php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public const string PHONE = '966500000001';

    public function run(): void
    {
        $user = User::query()->firstOrCreate(
            ['phone' => self::PHONE],
            [
                'name' => 'Demo',
                'currency' => (string) config('expenses.default_currency'),
                'timezone' => (string) config('expenses.default_timezone'),
            ],
        );

        $today = $user->localToday();

        $samples = [
            ['Coffee', 15, ExpenseCategory::Food, 0],
            ['Lunch', 40, ExpenseCategory::Food, 0],
            ['Petrol', 100, ExpenseCategory::Transport, 1],
            ['Electricity bill', 300, ExpenseCategory::Bills, 2],
            ['Groceries', 185.5, ExpenseCategory::Groceries, 3],
            ['Pharmacy', 62, ExpenseCategory::Health, 4],
            ['Cinema', 55, ExpenseCategory::Entertainment, 6],
            ['Dinner', 90, ExpenseCategory::Food, 9],
            ['Taxi', 35, ExpenseCategory::Transport, 10],
            ['Groceries', 140, ExpenseCategory::Groceries, 11],
        ];

        foreach ($samples as [$description, $amount, $category, $daysAgo]) {
            $user->expenses()->create([
                'description' => $description,
                'amount' => $amount,
                'currency' => $user->currency,
                'category' => $category,
                'spent_on' => $today->subDays($daysAgo)->toDateString(),
            ]);
        }
    }
}

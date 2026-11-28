<?php

declare(strict_types=1);

namespace App\Enums;

enum ExpenseCategory: string
{
    case Food = 'food';
    case Groceries = 'groceries';
    case Transport = 'transport';
    case Housing = 'housing';
    case Bills = 'bills';
    case Health = 'health';
    case Shopping = 'shopping';
    case Entertainment = 'entertainment';
    case Education = 'education';
    case Travel = 'travel';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Food => 'Food & dining',
            self::Groceries => 'Groceries',
            self::Transport => 'Transport',
            self::Housing => 'Housing',
            self::Bills => 'Bills & utilities',
            self::Health => 'Health',
            self::Shopping => 'Shopping',
            self::Entertainment => 'Entertainment',
            self::Education => 'Education',
            self::Travel => 'Travel',
            self::Other => 'Other',
        };
    }

    /**
     * Typical things that belong in this category. Shown to the AI model so
     * it files items consistently.
     */
    public function examples(): string
    {
        return match ($this) {
            self::Food => 'restaurants, cafes, coffee, lunch, dinner, snacks, burgers, food delivery, chai',
            self::Groceries => 'supermarket, milk (doodh), bread, vegetables (sabzi), meat, chicken, atta, oil, eggs, baby milk and diapers, cleaning and household supplies',
            self::Transport => 'petrol, fuel, taxi, ride apps, bus, metro, parking, car wash, car repair',
            self::Housing => 'rent (kiraya), furniture, home repairs, maintenance, house help (kaam wali), cleaning services',
            self::Bills => 'electricity, water, internet, mobile plan, subscriptions',
            self::Health => 'pharmacy, medicine (dawai), doctor and hospital fees, gym',
            self::Shopping => 'clothes (suit, kapray), tailoring (silai), shoes, bags, cosmetics, crockery, electronics, gifts',
            self::Entertainment => 'cinema, games, streaming, outings',
            self::Education => 'school fees, courses, books, stationery',
            self::Travel => 'flights, hotels, visas, trips',
            self::Other => 'charity (sadqa), money given to people, loan repayments, anything that fits nowhere else',
        };
    }

    public function emoji(): string
    {
        return match ($this) {
            self::Food => '🍽️',
            self::Groceries => '🛒',
            self::Transport => '🚗',
            self::Housing => '🏠',
            self::Bills => '💡',
            self::Health => '💊',
            self::Shopping => '🛍️',
            self::Entertainment => '🎬',
            self::Education => '📚',
            self::Travel => '✈️',
            self::Other => '📦',
        };
    }

    public function chartColor(): string
    {
        return match ($this) {
            self::Food => '#F59E0B',
            self::Groceries => '#10B981',
            self::Transport => '#3B82F6',
            self::Housing => '#8B5CF6',
            self::Bills => '#EF4444',
            self::Health => '#EC4899',
            self::Shopping => '#14B8A6',
            self::Entertainment => '#F97316',
            self::Education => '#6366F1',
            self::Travel => '#06B6D4',
            self::Other => '#9CA3AF',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

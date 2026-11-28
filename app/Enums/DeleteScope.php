<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a "delete" message asks to remove. Removing the last entry stays a
 * separate intent (undo_last) because it needs no details at all.
 */
enum DeleteScope: string
{
    case Item = 'item';
    case Month = 'month';
    case All = 'all';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

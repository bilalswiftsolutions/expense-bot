<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageIntent: string
{
    case LogExpenses = 'log_expenses';
    case ShowSummary = 'show_summary';
    case UndoLast = 'undo_last';
    case DeleteExpenses = 'delete_expenses';
    case Help = 'help';
    case Unknown = 'unknown';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}

<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | New User Defaults
    |--------------------------------------------------------------------------
    |
    | A user is created the first time a phone number messages the bot. These
    | values are copied onto that user and decide which currency amounts are
    | recorded in and which calendar "today" and "this week" follow.
    |
    */

    'default_currency' => env('EXPENSES_DEFAULT_CURRENCY', 'SAR'),

    'default_timezone' => env('EXPENSES_DEFAULT_TIMEZONE', 'Asia/Riyadh'),

    /*
    |--------------------------------------------------------------------------
    | Message Interpreter
    |--------------------------------------------------------------------------
    |
    | The AI provider and model that turn a free-text message into structured
    | data. Every incoming message costs one call, so this should be a small,
    | fast model. Leave both empty to use the defaults from config/ai.php.
    |
    */

    'interpreter' => [
        'provider' => env('EXPENSES_INTERPRETER_PROVIDER', 'anthropic'),
        'model' => env('EXPENSES_INTERPRETER_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('EXPENSES_INTERPRETER_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Safety Limits
    |--------------------------------------------------------------------------
    |
    | AI output is treated like any other untrusted input. These limits cap
    | what one message can cost and what it is allowed to write.
    |
    */

    'limits' => [
        'message_characters' => 2000,
        'expenses_per_message' => 50,
        'max_amount' => 1_000_000,
        'max_days_in_past' => 366,
    ],

];

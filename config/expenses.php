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
    | Defaults by the country calling code at the start of the phone number.
    | The longest matching code wins; anything unlisted uses the two values
    | above.
    */

    'country_defaults' => [
        '92' => ['currency' => 'PKR', 'timezone' => 'Asia/Karachi'],
        '966' => ['currency' => 'SAR', 'timezone' => 'Asia/Riyadh'],
        '971' => ['currency' => 'AED', 'timezone' => 'Asia/Dubai'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Who The Bot Answers
    |--------------------------------------------------------------------------
    |
    | bot_phone is the number the bot itself runs on; messages from it are
    | never answered. allowed_phones, when not empty, is the only list of
    | numbers the bot replies to: keep it filled while testing so the linked
    | number only ever talks to people you know.
    |
    */

    'bot_phone' => env('EXPENSES_BOT_PHONE') ?: null,

    'allowed_phones' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('EXPENSES_ALLOWED_PHONES', '')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Anti-Blocking Protection
    |--------------------------------------------------------------------------
    |
    | WhatsApp blocks numbers that behave like bots. These settings keep the
    | linked number's behaviour close to a person's: no bursts, no replies to
    | old backlogs, and a natural typing delay before every reply.
    |
    */

    'inbound' => [
        'messages_per_minute' => (int) env('EXPENSES_MESSAGES_PER_MINUTE', 6),
        'messages_per_hour' => (int) env('EXPENSES_MESSAGES_PER_HOUR', 40),
        'max_message_age_seconds' => (int) env('EXPENSES_MAX_MESSAGE_AGE_SECONDS', 300),
    ],

    'replies_per_minute' => (int) env('EXPENSES_REPLIES_PER_MINUTE', 15),

    'pacing' => [
        'min_ms' => (int) env('EXPENSES_TYPING_MIN_MS', 2000),
        'max_ms' => (int) env('EXPENSES_TYPING_MAX_MS', 8000),
        'ms_per_character' => (int) env('EXPENSES_TYPING_MS_PER_CHARACTER', 25),
        'jitter_ms' => (int) env('EXPENSES_TYPING_JITTER_MS', 1500),
    ],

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

        // A message with more non-empty lines than this is split into blocks of
        // this many lines, and up to "parallel" blocks are read at the same time.
        'chunk_lines' => (int) env('EXPENSES_INTERPRETER_CHUNK_LINES', 40),
        'parallel' => (int) env('EXPENSES_INTERPRETER_PARALLEL', 6),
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
        'message_characters' => 60_000,
        'expenses_per_message' => 2_000,
        'max_amount' => 1_000_000,
        'max_days_in_past' => 366,
    ],

];

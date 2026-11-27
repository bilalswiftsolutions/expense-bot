<?php

declare(strict_types=1);

use App\Ai\Agents\ExpenseMessageInterpreter;
use Laravel\Ai\Enums\Lab;

it('asks OpenRouter for deterministic, schema-honouring answers without reasoning', function (): void {
    expect((new ExpenseMessageInterpreter)->providerOptions(Lab::OpenRouter))->toBe([
        'temperature' => 0,
        'reasoning' => ['enabled' => false],
        'provider' => ['require_parameters' => true],
    ]);
});

it('accepts the provider as a plain string', function (): void {
    expect((new ExpenseMessageInterpreter)->providerOptions('openrouter'))
        ->toHaveKey('provider.require_parameters', true);
});

it('sends no extra options to providers it has no settings for', function (): void {
    expect((new ExpenseMessageInterpreter)->providerOptions(Lab::Groq))->toBe([]);
});

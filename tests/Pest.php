<?php

declare(strict_types=1);

use App\Contracts\ChartRenderer;
use App\Contracts\WhatsAppClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeChartRenderer;
use Tests\Fakes\FakeWhatsAppClient;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Http::preventStrayRequests())
    ->in('Feature');

function fakeWhatsApp(): FakeWhatsAppClient
{
    $fake = new FakeWhatsAppClient;

    app()->instance(WhatsAppClient::class, $fake);

    return $fake;
}

function fakeCharts(?string $png = "\x89PNG-fake"): FakeChartRenderer
{
    $fake = new FakeChartRenderer($png);

    app()->instance(ChartRenderer::class, $fake);

    return $fake;
}

/**
 * The structured answer the interpreter agent would return, with sensible
 * defaults so each test only states what it cares about.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function interpretation(array $overrides = []): array
{
    return [
        'intent' => 'log_expenses',
        'expenses' => [],
        'period' => null,
        'clarification' => null,
        ...$overrides,
    ];
}

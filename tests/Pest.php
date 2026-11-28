<?php

declare(strict_types=1);

use App\Contracts\ChartRenderer;
use App\Contracts\WhatsAppClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Fakes\FakeChartRenderer;
use Tests\Fakes\FakeWhatsAppClient;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        Http::preventStrayRequests();
        Sleep::fake();
    })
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
        'stated_total' => null,
        'delete_scope' => null,
        'delete_description' => null,
        'delete_amount' => null,
        'delete_month' => null,
        'clarification' => null,
        ...$overrides,
    ];
}

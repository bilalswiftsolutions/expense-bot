<?php

declare(strict_types=1);

use App\Data\CategoryTotal;
use App\Data\ExpenseSummary;
use App\Enums\ExpenseCategory;
use App\Enums\SummaryPeriod;
use App\Services\Charts\QuickChartRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * @param  list<CategoryTotal>  $categories
 */
function summaryOf(array $categories): ExpenseSummary
{
    return new ExpenseSummary(
        period: SummaryPeriod::ThisWeek,
        from: CarbonImmutable::parse('2026-11-16'),
        to: CarbonImmutable::parse('2026-11-18'),
        currency: 'SAR',
        total: array_sum(array_map(fn (CategoryTotal $row): float => $row->total, $categories)),
        count: array_sum(array_map(fn (CategoryTotal $row): int => $row->count, $categories)),
        previousTotal: 0.0,
        categories: $categories,
    );
}

it('asks QuickChart for a doughnut of the category totals', function (): void {
    Http::fake(['quickchart.test/chart' => Http::response("\x89PNG-image", 200, ['Content-Type' => 'image/png'])]);

    $png = (new QuickChartRenderer('http://quickchart.test'))->categoryBreakdown(summaryOf([
        new CategoryTotal(ExpenseCategory::Bills, 200.0, 1),
        new CategoryTotal(ExpenseCategory::Food, 100.0, 2),
    ]));

    expect($png)->toBe("\x89PNG-image");

    Http::assertSent(fn (Request $request): bool => $request['chart']['type'] === 'doughnut'
        && $request['chart']['data']['labels'] === ['Bills & utilities', 'Food & dining']
        && $request['chart']['data']['datasets'][0]['data'] == [200.0, 100.0]
        && $request['chart']['options']['title']['text'] === 'This week: 300.00 SAR');
});

it('returns no chart instead of failing when QuickChart is down', function (): void {
    Http::fake(['quickchart.test/*' => Http::failedConnection()]);

    $png = (new QuickChartRenderer('http://quickchart.test'))->categoryBreakdown(summaryOf([
        new CategoryTotal(ExpenseCategory::Food, 100.0, 1),
    ]));

    expect($png)->toBeNull();
});

it('returns no chart when the response is not an image', function (): void {
    Http::fake(['quickchart.test/*' => Http::response('Bad chart', 400)]);

    $png = (new QuickChartRenderer('http://quickchart.test'))->categoryBreakdown(summaryOf([
        new CategoryTotal(ExpenseCategory::Food, 100.0, 1),
    ]));

    expect($png)->toBeNull();
});

it('does not call QuickChart when there is nothing to draw', function (): void {
    Http::fake();

    expect((new QuickChartRenderer('http://quickchart.test'))->categoryBreakdown(summaryOf([])))->toBeNull();

    Http::assertNothingSent();
});

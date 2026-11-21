<?php

declare(strict_types=1);

namespace App\Services\Charts;

use App\Contracts\ChartRenderer;
use App\Data\CategoryTotal;
use App\Data\ExpenseSummary;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders charts with QuickChart, a small service that turns a Chart.js
 * configuration into a PNG image.
 */
final readonly class QuickChartRenderer implements ChartRenderer
{
    public function __construct(private string $baseUrl) {}

    public function categoryBreakdown(ExpenseSummary $summary): ?string
    {
        if ($summary->isEmpty()) {
            return null;
        }

        try {
            $response = Http::baseUrl($this->baseUrl)
                ->connectTimeout(3)
                ->timeout(10)
                ->post('chart', [
                    'width' => 600,
                    'height' => 420,
                    'devicePixelRatio' => 2,
                    'format' => 'png',
                    'backgroundColor' => 'white',
                    'chart' => $this->doughnut($summary),
                ]);

            if ($response->failed() || ! str_starts_with($response->body(), "\x89PNG")) {
                Log::warning('Chart rendering failed', ['status' => $response->status()]);

                return null;
            }

            return $response->body();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function doughnut(ExpenseSummary $summary): array
    {
        return [
            'type' => 'doughnut',
            'data' => [
                'labels' => array_map(
                    fn (CategoryTotal $row): string => $row->category->label(),
                    $summary->categories,
                ),
                'datasets' => [[
                    'data' => array_map(fn (CategoryTotal $row): float => $row->total, $summary->categories),
                    'backgroundColor' => array_map(
                        fn (CategoryTotal $row): string => $row->category->chartColor(),
                        $summary->categories,
                    ),
                    'borderWidth' => 2,
                ]],
            ],
            'options' => [
                'title' => [
                    'display' => true,
                    'fontSize' => 18,
                    'text' => $summary->period->label().': '.number_format($summary->total, 2).' '.$summary->currency,
                ],
                'legend' => ['position' => 'right', 'labels' => ['fontSize' => 13]],
                'plugins' => [
                    'datalabels' => ['display' => false],
                    'doughnutlabel' => [
                        'labels' => [
                            ['text' => (string) $summary->count, 'font' => ['size' => 26, 'weight' => 'bold']],
                            ['text' => $summary->count === 1 ? 'expense' : 'expenses'],
                        ],
                    ],
                ],
            ],
        ];
    }
}

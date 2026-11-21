<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Contracts\ChartRenderer;
use App\Enums\SummaryPeriod;
use App\Models\User;
use App\Services\Reports\ExpenseReport;
use App\Support\ReplyFormatter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

#[Signature('bot:summary
    {period=this_month : today, this_week or this_month}
    {--phone=966500000001 : The user\'s phone number, digits only}')]
#[Description('Print a user\'s summary and save its chart, without calling the AI model')]
class PreviewSummary extends Command
{
    public function handle(ExpenseReport $report, ChartRenderer $charts, ReplyFormatter $format): int
    {
        $period = SummaryPeriod::tryFrom((string) $this->argument('period'));

        if (! $period instanceof SummaryPeriod) {
            $this->error('The period must be one of: '.implode(', ', SummaryPeriod::values()));

            return self::FAILURE;
        }

        $user = User::query()->where('phone', (string) $this->option('phone'))->first();

        if (! $user instanceof User) {
            $this->error('No user has that phone number yet.');

            return self::FAILURE;
        }

        $summary = $report->summary($user, $period);

        $this->newLine();
        $this->line($format->summary($summary));
        $this->newLine();

        $png = $charts->categoryBreakdown($summary);

        if ($png === null) {
            $this->comment('No chart was produced.');

            return self::SUCCESS;
        }

        $path = 'charts/'.now()->format('Ymd-His').'.png';
        Storage::disk('local')->put($path, $png);

        $this->info('Chart saved to '.Storage::disk('local')->path($path));

        return self::SUCCESS;
    }
}

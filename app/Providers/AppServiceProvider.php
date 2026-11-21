<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ChartRenderer;
use App\Contracts\WhatsAppClient;
use App\Services\Charts\QuickChartRenderer;
use App\Services\WhatsApp\CloudApiWhatsAppClient;
use App\Services\WhatsApp\LogWhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WhatsAppClient::class, function (): WhatsAppClient {
            /** @var array{driver: string, access_token: ?string, phone_number_id: ?string, graph_version: string} $config */
            $config = config('services.whatsapp');

            if ($config['driver'] !== 'cloud') {
                return new LogWhatsAppClient;
            }

            if (blank($config['access_token']) || blank($config['phone_number_id'])) {
                throw new RuntimeException(
                    'WHATSAPP_DRIVER is "cloud" but WHATSAPP_ACCESS_TOKEN or WHATSAPP_PHONE_NUMBER_ID is missing.'
                );
            }

            return new CloudApiWhatsAppClient(
                accessToken: (string) $config['access_token'],
                phoneNumberId: (string) $config['phone_number_id'],
                graphVersion: $config['graph_version'],
            );
        });

        $this->app->singleton(ChartRenderer::class, fn (): ChartRenderer => new QuickChartRenderer(
            baseUrl: (string) config('services.quickchart.url'),
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        Model::shouldBeStrict(! $this->app->isProduction());
    }
}

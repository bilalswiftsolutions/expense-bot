<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\ChartRenderer;
use App\Contracts\WhatsAppClient;
use App\Services\Charts\QuickChartRenderer;
use App\Services\WhatsApp\CloudApiWhatsAppClient;
use App\Services\WhatsApp\LogWhatsAppClient;
use App\Services\WhatsApp\WahaWhatsAppClient;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(WahaWhatsAppClient::class, function (): WahaWhatsAppClient {
            /** @var array{url: string, api_key: ?string, session: string} $config */
            $config = config('services.waha');

            return new WahaWhatsAppClient(
                baseUrl: $config['url'],
                apiKey: (string) $config['api_key'],
                session: $config['session'],
            );
        });

        $this->app->singleton(WhatsAppClient::class, function (): WhatsAppClient {
            /** @var array{driver: string, access_token: ?string, phone_number_id: ?string, graph_version: string} $config */
            $config = config('services.whatsapp');

            return match ($config['driver']) {
                'cloud' => $this->cloudClient($config),
                'waha' => $this->wahaClient(),
                default => new LogWhatsAppClient,
            };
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

        RateLimiter::for('whatsapp-replies', fn (): Limit => Limit::perMinute(
            max(1, (int) config('expenses.replies_per_minute')),
        ));
    }

    /**
     * @param  array{access_token: ?string, phone_number_id: ?string, graph_version: string}  $config
     */
    private function cloudClient(array $config): CloudApiWhatsAppClient
    {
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
    }

    private function wahaClient(): WahaWhatsAppClient
    {
        if (blank(config('services.waha.api_key'))) {
            throw new RuntimeException('WHATSAPP_DRIVER is "waha" but WAHA_API_KEY is missing.');
        }

        return $this->app->make(WahaWhatsAppClient::class);
    }
}

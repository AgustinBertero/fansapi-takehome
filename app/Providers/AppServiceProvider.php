<?php

namespace App\Providers;

use App\Services\OnlyFans\HttpOnlyFansClient;
use App\Services\OnlyFans\OnlyFansClient;
use App\Services\OnlyFans\SimulatedOnlyFansClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OnlyFansClient::class, function () {
            $config = config('services.onlyfans');

            return ($config['driver'] ?? 'simulator') === 'http'
                ? new HttpOnlyFansClient(
                    (string) $config['base_url'],
                    (int) $config['timeout'],
                    (int) $config['connect_timeout'],
                    (string) $config['user_agent'],
                )
                : new SimulatedOnlyFansClient();
        });
    }

    public function boot(): void
    {
        //
    }
}

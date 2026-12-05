<?php

namespace Modules\Central\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;
use Modules\Central\Console\GeneratePairingKey;
use Modules\Central\Console\RefreshInstallations;

class CentralServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }

    public function boot(): void
    {
        $this->commands([GeneratePairingKey::class, RefreshInstallations::class]);

        if (config('installations.mode') === 'central') {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command(RefreshInstallations::class)->everyFiveMinutes()->withoutOverlapping();
            });
        }
    }
}

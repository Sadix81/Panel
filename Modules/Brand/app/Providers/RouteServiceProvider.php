<?php

namespace Modules\Brand\Providers;

use App\Providers\ModuleApiRoutes;

class RouteServiceProvider extends ModuleApiRoutes
{
    protected string $name = 'Brand';

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
    }
}

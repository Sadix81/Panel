<?php

namespace Modules\Blog\Providers;

use App\Providers\ModuleApiRoutes;

class RouteServiceProvider extends ModuleApiRoutes
{
    protected string $name = 'Blog';

    public function boot(): void
    {
        $this->loadMigrationsFrom(module_path($this->name, 'database/migrations'));
    }
}

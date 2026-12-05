<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;

abstract class ModuleApiRoutes extends RouteServiceProvider
{
    protected string $name;

    public function map(): void
    {
        $core = ['Auth', 'ForgotPassword', 'Profile', 'Permission', 'Central', 'Ticket', 'Faq', 'Shop', 'Otp', 'Order'];
        $central = ['Auth', 'ForgotPassword', 'Profile', 'Permission', 'Central', 'Ticket', 'Order'];
        $allowed = config('installations.mode') === 'central' ? in_array($this->name, $central, true)
            : (config('panel.commerce') || in_array($this->name, $core, true));
        if (! $allowed) {
            return;
        }
        Route::middleware('api')->prefix('api')->group(module_path($this->name, 'routes/api.php'));
    }
}

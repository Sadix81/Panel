<?php

namespace Modules\Central\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Central\Http\Controllers\CentralController;
use Throwable;

class RefreshInstallations extends Command
{
    protected $signature = 'central:refresh';

    public function handle(CentralController $controller): void
    {
        foreach (array_keys(config('installations.stores')) as $id) {
            try {
                $controller->refresh($id);
            } catch (Throwable) {
                Log::warning('Installation refresh failed', ['installation' => $id]);
            }
        }
    }
}

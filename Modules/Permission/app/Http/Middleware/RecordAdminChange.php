<?php

namespace Modules\Permission\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RecordAdminChange
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful() && $request->user('api')
            && collect($request->route()->gatherMiddleware())->contains(fn ($m) => is_string($m) && str_starts_with($m, 'can:'))) {
            DB::table('panel_audits')->insert(['actor' => 'local:'.$request->user('api')->id,
                'action' => $request->method().' '.$request->route()->uri(), 'target' => $request->path(),
                'created_at' => now(), 'updated_at' => now()]);
        }

        return $response;
    }
}

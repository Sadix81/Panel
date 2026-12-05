<?php

namespace Modules\Central\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class InstallationAccess
{
    public function handle(Request $request, Closure $next, string $mode)
    {
        abort_unless(config('installations.mode') === $mode, 404);
        if ($mode === 'store') {
            $expected = config('installations.key_hash');
            $token = $request->bearerToken();
            abort_unless($request->isSecure() && is_string($expected) && strlen($expected) === 64 && is_string($token)
                && hash_equals($expected, hash('sha256', $token)), 403);
        } else {
            abort_unless($request->user()?->hasRole('SuperAdmin', 'api'), 403);
        }

        return $next($request);
    }
}

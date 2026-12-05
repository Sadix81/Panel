<?php

namespace App\Http\Middleware;

use App\Support\PersianDate;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiDates
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($response instanceof JsonResponse && ! $request->is('api/installation/*')) {
            $data = $response->getData(true);
            if (is_array($data)) {
                array_walk_recursive($data, function (&$value, $key) {
                    if (is_string($value) && preg_match('/(?:_at|_date|^expire_time)$/', $key)
                        && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
                        $value = PersianDate::display($value);
                    }
                });
                $response->setData($data);
            }
        }

        return $response;
    }
}

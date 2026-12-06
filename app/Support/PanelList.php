<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class PanelList
{
    public static function limit(?Request $request = null): int
    {
        $request ??= request();

        return $request->validate(['limit' => 'sometimes|integer|between:1,100'])['limit'] ?? 25;
    }

    public static function dates($query, Request $request, string $column): void
    {
        $dates = $request->validate([
            'from' => 'nullable|date_format:Y-m-d',
            'to' => 'nullable|date_format:Y-m-d'.($request->filled('from') ? '|after_or_equal:from' : ''),
        ]);
        if (isset($dates['from'])) {
            $query->where($column, '>=', CarbonImmutable::parse($dates['from'], 'Asia/Tehran')->utc());
        }
        if (isset($dates['to'])) {
            $query->where($column, '<', CarbonImmutable::parse($dates['to'], 'Asia/Tehran')->addDay()->utc());
        }
    }
}

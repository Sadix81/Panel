<?php

namespace Modules\Dashboard\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Comment\Models\Comment;
use Modules\Dashboard\Services\StoreDashboard;
use Modules\Ticket\Support\TicketStatus;

class DashboardController
{
    public function pendingCounts(Request $request): array
    {
        $user = $request->user();
        $counts = [];
        if ($user->can('tickets.view')) {
            $counts['tickets'] = TicketStatus::filter(DB::table('tickets'), 'waiting')->count();
        }
        if (config('installations.mode') === 'store' && config('panel.commerce')
            && $user->canAny(['comments.update', 'comments.delete'])) {
            $counts['comments'] = Comment::where('status', 0)->count();
        }
        if (config('installations.mode') === 'store' && config('panel.commerce') && $user->can('catalog.manage')) {
            $counts['colors'] = DB::table('colors')->whereNull('code')->orWhereRaw("TRIM(code) = ''")->count();
        }
        abort_if(! $counts, 403);

        return $counts;
    }

    public function __invoke(Request $request, StoreDashboard $dashboard): array
    {
        $user = $request->user();
        abort_unless($user->canAny(['reports.sales', 'orders.view', 'products.view', 'tickets.view']), 403);

        $filters = $request->validate(['days' => ['sometimes', 'integer', Rule::in([7, 30, 90])]]);

        return $dashboard->summary($user, (int) ($filters['days'] ?? 30));
    }
}

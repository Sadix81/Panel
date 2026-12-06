<?php

namespace Modules\Dashboard\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Dashboard\Services\StoreDashboard;

class DashboardController
{
    public function __invoke(Request $request, StoreDashboard $dashboard): array
    {
        $user = $request->user();
        abort_unless($user->canAny(['reports.sales', 'orders.view', 'products.view', 'tickets.view']), 403);

        $filters = $request->validate(['days' => ['sometimes', 'integer', Rule::in([7, 30, 90])]]);

        return $dashboard->summary($user, (int) ($filters['days'] ?? 30));
    }
}

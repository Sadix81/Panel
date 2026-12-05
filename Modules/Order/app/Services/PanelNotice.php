<?php

namespace Modules\Order\Services;

use Illuminate\Support\Facades\DB;

class PanelNotice
{
    public static function send(string $event, array $details, ?int $order = null, ?int $user = null): void
    {
        DB::table('panel_notices')->insert(['audience' => $user ? 'customer' : 'finance', 'user_id' => $user,
            'event' => $event, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'order_id' => $order,
            'created_at' => now(), 'updated_at' => now()]);
    }
}

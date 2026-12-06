<?php

namespace Modules\Ticket\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class TicketStatus
{
    public static function lastAuthor(): Builder
    {
        return DB::table('ticket_messages')->select('user_id')->whereColumn('ticket_id', 'tickets.id')->latest('id')->limit(1);
    }

    public static function filter(Builder $query, string $status): Builder
    {
        return $query->where(self::lastAuthor(), $status === 'answered' ? '!=' : '=', DB::raw('tickets.user_id'));
    }
}

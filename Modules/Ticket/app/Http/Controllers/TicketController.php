<?php

namespace Modules\Ticket\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketController
{
    public function index(Request $request)
    {
        return DB::table('tickets')->when(! $request->user()->can('tickets.view'),
            fn ($q) => $q->where('user_id', $request->user()->id))->latest('id')->paginate(25);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['subject' => 'required|string|max:180', 'body' => 'required|string|max:5000']);

        return DB::transaction(function () use ($data, $request) {
            $id = DB::table('tickets')->insertGetId(['subject' => $data['subject'], 'user_id' => $request->user()->id,
                'created_at' => now(), 'updated_at' => now()]);
            $this->message($id, $request->user()->id, $data['body']);

            return response()->json(['id' => $id], 201);
        });
    }

    public function show(Request $request, int $ticket)
    {
        $row = DB::table('tickets')->find($ticket);
        abort_unless($row, 404);
        abort_unless($row->user_id == $request->user()->id || $request->user()->can('tickets.view'), 403);

        return ['ticket' => $row, 'messages' => DB::table('ticket_messages')->where('ticket_id', $ticket)->orderBy('id')->paginate(50)];
    }

    public function reply(Request $request, int $ticket)
    {
        $row = DB::table('tickets')->find($ticket);
        abort_unless($row, 404);
        abort_unless($row->user_id == $request->user()->id || $request->user()->can('tickets.reply'), 403);
        $this->message($ticket, $request->user()->id, $request->validate(['body' => 'required|string|max:5000'])['body']);

        return response()->noContent();
    }

    private function message(int $ticket, int $user, string $body): void
    {
        DB::table('ticket_messages')->insert(['ticket_id' => $ticket, 'user_id' => $user, 'body' => $body,
            'created_at' => now(), 'updated_at' => now()]);
    }
}

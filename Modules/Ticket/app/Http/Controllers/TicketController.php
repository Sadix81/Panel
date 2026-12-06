<?php

namespace Modules\Ticket\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TicketController
{
    public function index(Request $request)
    {
        return $this->tickets()->when(! $request->user()->can('tickets.view'),
            fn ($q) => $q->where('tickets.user_id', $request->user()->id))
            ->latest('tickets.updated_at')->orderByDesc('tickets.id')->paginate(25);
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
        $row = $this->tickets()->where('tickets.id', $ticket)->first();
        abort_unless($row, 404);
        abort_unless($row->user_id == $request->user()->id || $request->user()->can('tickets.view'), 403);

        return ['ticket' => $row, 'messages' => DB::table('ticket_messages')
            ->join('users as author', 'author.id', '=', 'ticket_messages.user_id')
            ->select('ticket_messages.*', 'author.username as author_username', 'author.lastname as author_lastname')
            ->where('ticket_messages.ticket_id', $ticket)->orderBy('ticket_messages.id')->paginate(50)];
    }

    public function reply(Request $request, int $ticket)
    {
        $row = DB::table('tickets')->find($ticket);
        abort_unless($row, 404);
        abort_unless($row->user_id == $request->user()->id || $request->user()->can(['tickets.view', 'tickets.reply']), 403);
        $body = $request->validate(['body' => 'required|string|max:5000'])['body'];
        DB::transaction(function () use ($ticket, $request, $body) {
            $this->message($ticket, $request->user()->id, $body);
            DB::table('tickets')->where('id', $ticket)->update(['updated_at' => now()]);
        });

        return response()->noContent();
    }

    private function tickets()
    {
        return DB::table('tickets')
            ->join('users as owner', 'owner.id', '=', 'tickets.user_id')
            ->select('tickets.*', 'owner.username as owner_username', 'owner.lastname as owner_lastname');
    }

    private function message(int $ticket, int $user, string $body): void
    {
        DB::table('ticket_messages')->insert(['ticket_id' => $ticket, 'user_id' => $user, 'body' => $body,
            'created_at' => now(), 'updated_at' => now()]);
    }
}

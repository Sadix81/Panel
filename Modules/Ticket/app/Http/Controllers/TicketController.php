<?php

namespace Modules\Ticket\Http\Controllers;

use App\Support\PanelList;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Ticket\Support\TicketStatus;

class TicketController
{
    public function index(Request $request)
    {
        $filters = $request->validate(['status' => 'nullable|in:answered,waiting']);
        $query = $this->tickets()->when(! $request->user()->can('tickets.view'),
            fn ($q) => $q->where('tickets.user_id', $request->user()->id));
        if (isset($filters['status'])) {
            TicketStatus::filter($query, $filters['status']);
        }
        PanelList::dates($query, $request, 'tickets.created_at');

        return $query->latest('tickets.updated_at')->orderByDesc('tickets.id')->paginate(PanelList::limit($request))
            ->through($this->answerStatus(...));
    }

    public function store(Request $request)
    {
        abort_if($request->user()->roles()->exists() || $request->user()->permissions()->exists(), 403, 'ثبت تیکت از بخش مشتریان فروشگاه انجام می‌شود.');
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

        return ['ticket' => $this->answerStatus($row), 'messages' => DB::table('ticket_messages')
            ->join('users as author', 'author.id', '=', 'ticket_messages.user_id')
            ->leftJoin('ticket_messages as quoted', function ($join) {
                $join->on('quoted.id', '=', 'ticket_messages.reply_to')->on('quoted.ticket_id', '=', 'ticket_messages.ticket_id');
            })
            ->select('ticket_messages.*', 'author.username as author_username', 'author.lastname as author_lastname',
                'quoted.body as quoted_body', 'quoted.user_id as quoted_user_id')
            ->where('ticket_messages.ticket_id', $ticket)->orderBy('ticket_messages.id')->paginate(PanelList::limit($request))];
    }

    public function reply(Request $request, int $ticket)
    {
        $row = DB::table('tickets')->find($ticket);
        abort_unless($row, 404);
        $actor = $request->user();
        $panelUser = $actor->roles()->exists() || $actor->permissions()->exists();
        abort_unless($panelUser ? $actor->can(['tickets.view', 'tickets.reply']) : $row->user_id == $actor->id, 403);
        $data = $request->validate(['body' => 'required|string|max:5000',
            'reply_to' => ['nullable', 'integer', Rule::exists('ticket_messages', 'id')->where('ticket_id', $ticket)],
        ], ['reply_to.exists' => 'پیام انتخاب‌شده به این تیکت تعلق ندارد.']);
        DB::transaction(function () use ($ticket, $actor, $data) {
            $replyTo = $data['reply_to'] ?? DB::table('ticket_messages')->where('ticket_id', $ticket)
                ->where('user_id', '!=', $actor->id)->latest('id')->value('id');
            $this->message($ticket, $actor->id, $data['body'], $replyTo);
            DB::table('tickets')->where('id', $ticket)->update(['updated_at' => now()]);
        });

        return response()->noContent();
    }

    private function tickets()
    {
        return DB::table('tickets')
            ->join('users as owner', 'owner.id', '=', 'tickets.user_id')
            ->select('tickets.*', 'owner.username as owner_username', 'owner.lastname as owner_lastname')
            ->selectSub(TicketStatus::lastAuthor(), 'last_author_id');
    }

    private function answerStatus(object $ticket): object
    {
        $ticket->answer_status = $ticket->last_author_id !== null && $ticket->last_author_id != $ticket->user_id
            ? 'answered' : 'waiting';
        unset($ticket->last_author_id);

        return $ticket;
    }

    private function message(int $ticket, int $user, string $body, ?int $replyTo = null): void
    {
        DB::table('ticket_messages')->insert(['ticket_id' => $ticket, 'user_id' => $user, 'body' => $body,
            'reply_to' => $replyTo, 'created_at' => now(), 'updated_at' => now()]);
    }
}

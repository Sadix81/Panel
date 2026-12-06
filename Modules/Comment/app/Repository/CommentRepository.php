<?php

namespace Modules\Comment\Repository;

use Illuminate\Support\Facades\Auth;
use Modules\Comment\Models\Comment;

class CommentRepository implements CommentRepositoryInterface
{
    public function index()
    {
        $req = request()->validate([
            'sort' => 'sometimes|in:id,created_at,updated_at',
            'order' => 'sometimes|in:asc,desc',
            'search' => 'nullable|string|max:150',
            'product_id' => 'nullable|integer|min:1',
            'product_code' => 'nullable|string|max:191',
            'status' => 'nullable|in:0,1',
        ]) + [
            'sort' => 'updated_at', 'order' => 'desc', 'search' => null, 'product_id' => null, 'product_code' => null, 'status' => null,
        ];

        $comment = Comment::with('product:id,code')->where(function ($query) use ($req) {
            if (! Auth::user()->canAny(['comments.update', 'comments.delete'])) {
                $query->where(fn ($q) => $q->where('status', 1)->orWhere('user_id', Auth::id()));
            }
            if ($req['search']) {
                $query->where('text', 'like', '%'.$req['search'].'%');
            }
            if ($req['product_id']) {
                $query->where('product_id', $req['product_id']);
            }
            if ($req['product_code'] !== null) {
                $query->whereHas('product', fn ($product) => $product->where('code', $req['product_code']));
            }
            if ($req['status'] !== null) {
                $query->where('status', $req['status']);
            }
        })
            ->orderBy($req['sort'], $req['order'])
            ->orderByDesc('id')->paginate(\App\Support\PanelList::limit());

        return $comment;

    }

    public function store($request)
    {
        $auth = Auth::id();

        Comment::create([
            'text' => $request->text,
            'product_id' => $request->product_id,
            'parent_id' => null,
            'user_id' => $auth,
            'status' => 0,
        ]);

    }

    public function replay($comment, $request)
    {
        $auth = Auth::id();

        Comment::create([
            'text' => $request->text,
            'product_id' => $comment->product_id,
            'parent_id' => $comment->id,
            'user_id' => $auth,
        ]);

    }

    public function update($comment, $request)
    {

        $comment->update([
            'text' => $request->text ?? $comment->text,
            'product_id' => $comment->product_id,
            'user_id' => $comment->user_id,
            'status' => $request->status !== null ? $request->status : $comment->status,
        ]);
    }

    public function delete($comment)
    {
        $comment = Comment::findOrFail($comment);

        if (! $comment) {
            return response()->json(['message' => __('messages.category.not_found')], 404);
        }

        $all_comments_parent_id = Comment::pluck('parent_id')->toArray(); // get all parent_id(s)

        if (in_array($comment->id, $all_comments_parent_id)) {
            Comment::where('parent_id', $comment->id)->update(['parent_id' => null]);
        }
        $comment->delete();
    }
}

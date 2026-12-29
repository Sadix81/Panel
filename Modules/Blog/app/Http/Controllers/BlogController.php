<?php

namespace Modules\Blog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Modules\Blog\Models\BlogPost;
use Modules\Blog\Services\BlogMarkup;
use Throwable;

class BlogController
{
    public function index(Request $request)
    {
        $request->validate(['page' => 'sometimes|integer|min:1', 'limit' => 'sometimes|in:10,25,50,100']);

        return BlogPost::latest('id')->paginate($request->integer('limit', 10))
            ->through(fn ($post) => [...$post->summary(), ...$post->only(['body', 'body_html', 'published'])]);
    }

    public function published(Request $request)
    {
        $filters = $request->validate(['page' => 'sometimes|integer|min:1|max:100000',
            'q' => 'nullable|string|max:100', 'topic' => 'nullable|string|max:80', 'sort' => 'sometimes|in:new,old,popular']);
        $query = BlogPost::published();
        $topics = (clone $query)->reorder()->whereNotNull('topic')->groupBy('topic')
            ->selectRaw('topic, COUNT(*) AS total')->orderByDesc('total')->get();
        if (isset($filters['q'])) {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['q']).'%';
            $query->whereRaw("(title like ? escape '!' or body like ? escape '!')", [$term, $term]);
        }
        if (isset($filters['topic'])) {
            $query->where('topic', $filters['topic']);
        }
        match ($filters['sort'] ?? 'new') {
            'old' => $query->reorder('created_at')->orderBy('id'),
            'popular' => $query->reorder('views', 'desc')->latest('id'),
            default => null,
        };

        return [...$query->paginate(12)->through(fn ($post) => $post->summary())->toArray(), 'topics' => $topics];
    }

    public function show(BlogPost $post): array
    {
        abort_unless($post->published, 404);
        BlogPost::withoutTimestamps(fn () => $post->increment('views'));

        return [...$post->summary(), ...$post->only(['body', 'body_html'])];
    }

    public function store(Request $request)
    {
        return response()->json($this->save($request, new BlogPost), 201);
    }

    public function update(Request $request, BlogPost $post): array
    {
        return $this->save($request, $post);
    }

    private function save(Request $request, BlogPost $post): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:180', 'body' => 'required_without:body_html|string|max:60000',
            'body_html' => 'required_without:body|nullable|string|max:60000',
            'topic' => 'nullable|string|max:80',
            'published' => 'required|boolean',
            'image' => [Rule::requiredIf(! $post->exists), 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], ['image.required' => 'تصویر مطلب را انتخاب کنید.', 'image.max' => 'حداکثر حجم تصویر ۲ مگابایت است.',
            'image.mimes' => 'فرمت عکس باید JPG، PNG یا WebP باشد.']);
        if (isset($data['body_html'])) {
            [$data['body_html'], $data['body']] = BlogMarkup::clean($data['body_html']);
            if ($data['body'] === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['body' => 'متن مطلب را وارد کنید.']);
            }
        } elseif (isset($data['body'])) {
            $data['body_html'] = null;
        }
        $old = $post->image;
        if ($file = $request->file('image')) {
            $name = $file->hashName();
            $file->move(public_path('images/blog'), $name);
            $data['image'] = 'images/blog/'.$name;
        }
        try {
            $post->fill($data)->saveOrFail();
        } catch (Throwable $e) {
            if ($file) {
                File::delete(public_path($data['image']));
            }
            throw $e;
        }
        if ($file && $old) {
            File::delete(public_path($old));
        }

        return ['message' => 'مطلب ذخیره شد.', 'id' => $post->id];
    }

    public function destroy(BlogPost $post): array
    {
        $post->delete();
        File::delete(public_path($post->image));

        return ['message' => 'مطلب حذف شد.'];
    }
}

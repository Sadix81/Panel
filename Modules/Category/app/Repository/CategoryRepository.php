<?php

namespace Modules\Category\Repository;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Category\Models\Category;

class CategoryRepository implements CategoryRepositoryInterface
{
    public function index()
    {
        $filters = request()->validate([
            'sort' => ['sometimes', Rule::in(['id', 'name', 'updated_at', 'created_at'])],
            'order' => 'sometimes|in:asc,desc',
            'limit' => 'sometimes|integer|between:1,100',
            'search' => 'nullable|string|max:50',
        ]);

        return Category::with('parent')->withCount('children')
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy($filters['sort'] ?? 'updated_at', $filters['order'] ?? 'desc')->paginate($filters['limit'] ?? 25);
    }

    public function store($request)
    {
        return $this->save(new Category, $request->validated());
    }

    public function update($category, $request)
    {
        return $this->save($category, $request->validated());
    }

    private function save(Category $category, array $data): Category
    {
        $file = $data['image'] ?? null;
        $newImage = $file ? $this->upload($file) : null;
        try {
            return DB::transaction(function () use ($category, $data, $newImage) {
                if ($category->exists) {
                    $categories = Category::orderBy('id')->lockForUpdate()->get()->keyBy('id');
                    $category = $categories->get($category->id) ?? Category::findOrFail($category->id);
                    $parent = $data['parent_id'] ?? null;
                    $visited = [];
                    while ($parent !== null) {
                        if ((int) $parent === $category->id || isset($visited[$parent])) {
                            throw ValidationException::withMessages(['parent_id' => 'یک دسته یا زیردستهٔ خودش نمی‌تواند والد آن باشد.']);
                        }
                        $visited[$parent] = true;
                        $parent = $categories->get($parent)?->parent_id;
                    }
                }

                $category->fill(Arr::where(Arr::only($data, ['name', 'parent_id']), fn ($value, $key) => $key !== 'name' || $value !== null));
                if ($newImage) {
                    $this->removeImageAfterCommit($category->image);
                    $category->image = $newImage;
                }
                $category->save();

                return $category;
            });
        } catch (\Throwable $error) {
            if ($newImage) {
                File::delete(public_path($newImage));
            }
            throw $error;
        }
    }

    private function upload(UploadedFile $image): string
    {
        File::ensureDirectoryExists(public_path('images/categories'));
        $name = $image->hashName();
        $image->move(public_path('images/categories'), $name);

        return 'images/categories/'.$name;
    }

    private function removeImageAfterCommit(?string $image): void
    {
        if ($image) {
            DB::afterCommit(fn () => File::delete(public_path('images/categories/'.basename($image))));
        }
    }

    public function remove_category_image($category)
    {
        DB::transaction(function () use ($category) {
            $category = Category::lockForUpdate()->findOrFail($category->id);
            $this->removeImageAfterCommit($category->image);
            $category->update(['image' => null]);
        });
    }

    public function delete($category)
    {
        DB::transaction(function () use ($category) {
            $category = Category::lockForUpdate()->findOrFail($category);
            abort_if(
                DB::table('category_product')->where('category_id', $category->id)->exists()
                    || DB::table('properties')->where('category_id', $category->id)->where('active', true)->exists(),
                409,
                'این دسته‌بندی به محصول متصل است. ابتدا دسته‌بندی آن محصول را تغییر دهید.',
            );

            Category::where('parent_id', $category->id)->update(['parent_id' => null]);
            DB::table('properties')->where('category_id', $category->id)->update(['category_id' => null]);
            $this->removeImageAfterCommit($category->image);
            $category->delete();
        });
    }
}

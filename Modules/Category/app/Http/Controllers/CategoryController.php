<?php

namespace Modules\Category\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Category\Http\Requests\CreateCategoryRequest;
use Modules\Category\Http\Requests\UpdateCategoryRequest;
use Modules\Category\Models\Category;
use Modules\Category\Repository\CategoryRepository;
use Modules\Category\Transformers\IndexCategoryResource;
use Modules\Category\Transformers\ShowCategoryResource;

class CategoryController extends Controller
{
    private $categoryRepo;

    public function __construct(CategoryRepository $categoryRepository)
    {
        $this->categoryRepo = $categoryRepository;
    }

    public function index()
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return IndexCategoryResource::collection($this->categoryRepo->index());
    }

    public function store(CreateCategoryRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $category = $this->categoryRepo->store($request);

        return response()->json([
            'message' => 'دسته‌بندی ایجاد شد.',
            'data' => new ShowCategoryResource($category),
        ], 201);
    }

    public function options()
    {
        return Category::orderBy('name')->get(['id', 'name', 'parent_id']);
    }

    public function show(Category $category)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        return new ShowCategoryResource($category->loadCount('children'));

    }

    public function update(Category $category, UpdateCategoryRequest $request)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $category = $this->categoryRepo->update($category, $request);

        return response()->json(['message' => 'دسته‌بندی به‌روزرسانی شد.', 'data' => new ShowCategoryResource($category)]);
    }

    public function remove_category_image(Category $category)
    {
        $user = Auth::id();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }
        $error = $this->categoryRepo->remove_category_image($category);
        if ($error === null) {
            return response()->json(['message' => __('messages.category.image.delete.success')], 200);
        }

        return response()->json(['message' => __('messages.category.image.delete.failed')], 500);
    }

    public function destroy($category)
    {
        $user = Auth::user();

        if (! $user) {
            return response()->json(['message' => __('messages.user.Inaccessibility')], 401);
        }

        $error = $this->categoryRepo->delete($category);
        if ($error === null) {
            return response()->json(['message' => 'دسته‌بندی حذف شد. زیردسته‌های مستقیم آن بدون والد می‌مانند.'], 200);
        }

        return response()->json(['message' => __('messages.category.delete.failed')], 500);
    }
}

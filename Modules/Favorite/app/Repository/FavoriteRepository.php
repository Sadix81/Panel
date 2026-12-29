<?php

namespace Modules\Favorite\Repository;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Favorite\Models\Favorite;
use Modules\Property\Models\Property;

class FavoriteRepository implements FavoriteRepositoryInterface
{
    public function index()
    {
        $user_id = Auth::id();
        $req = request()->validate([
            'sort' => 'sometimes|in:id,product_id,created_at,updated_at',
            'order' => 'sometimes|in:asc,desc',
            'limit' => 'sometimes|integer|min:1|max:100',
            'include_product' => 'sometimes|boolean',
            'include_unavailable' => 'sometimes|boolean',
        ]);

        $favorite = Favorite::where('user_id', $user_id)
            ->when(request()->boolean('include_product') && ! request()->boolean('include_unavailable'),
                fn ($query) => $query->whereHas('product', fn ($products) => $products->available()))
            ->when(request()->boolean('include_product'), fn ($query) => $query
                ->with(['product' => fn ($products) => $products->withTrashed()->select('id', 'name', 'thumbnail'),
                    'property.color', 'property.size', 'property.material', 'property.weight']))
            ->orderBy($req['sort'] ?? 'updated_at', $req['order'] ?? 'desc')
            ->orderByDesc('id')
            ->paginate($req['limit'] ?? 25);

        return $favorite;
    }

    public function store($request)
    {
        return DB::transaction(function () use ($request) {
            $user = $request->user();
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $property = $request->validated('property_id');
            if ($property !== null && ! Property::whereKey($property)
                ->where('product_id', $request->product_id)->where('active', true)
                ->where('quantity', '>', 0)->whereHas('products', fn ($query) => $query->where('status', true))->exists()) {
                throw ValidationException::withMessages(['property_id' => 'ترکیب انتخاب‌شده برای این محصول موجود نیست.']);
            }
            return Favorite::firstOrCreate([
                'user_id' => $user->id,
                'product_id' => $request->product_id,
                'property_id' => $property,
            ]);
        });
    }

    public function remove($favorite)
    {
        DB::beginTransaction();

        try {
            $favorite->delete();
            DB::commit();
        } catch (\Throwable $th) {
            DB::rollBack();
            throw $th;
        }
    }
}

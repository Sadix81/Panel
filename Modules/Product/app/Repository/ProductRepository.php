<?php

namespace Modules\Product\Repository;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Modules\Cart\Repository\Cart\CartRepository;
use Modules\Order\Services\OrderService;
use Modules\Product\Models\Product;
use Modules\Product\Services\ProductOptions;
use Modules\Property\Models\Property;

class ProductRepository implements ProductRepositoryInterface
{
    public function __construct(private CartRepository $carts, private OrderService $orders) {}

    public function index()
    {
        $filters = request()->validate(['sort' => ['sometimes', Rule::in(['name', 'id', 'updated_at', 'created_at', 'code', 'status'])],
            'order' => 'sometimes|in:asc,desc', 'limit' => 'sometimes|integer|between:1,100', 'price' => 'sometimes|numeric',
            'search' => 'sometimes|nullable|string|max:255', 'code' => 'sometimes|nullable|string|max:191',
            'availability' => 'sometimes|nullable|in:in_stock,out_of_stock', 'status' => 'sometimes|boolean', 'is_sale' => 'sometimes|boolean']);
        $query = Product::with('properties')->withExists('cartItems as has_open_cart_items');
        foreach (['code_num' => 'code', 'status' => 'status'] as $param => $field) {
            if (request()->filled($param)) {
                $query->where($field, request($param));
            }
        }
        if (isset($filters['search']) && $filters['search'] !== '') {
            $query->where('name', 'like', '%'.$filters['search'].'%');
        }
        if (isset($filters['code']) && $filters['code'] !== '') {
            $query->where('code', 'like', '%'.$filters['code'].'%');
        }
        if (($filters['availability'] ?? null) === 'in_stock') {
            $query->available();
        } elseif (($filters['availability'] ?? null) === 'out_of_stock') {
            $query->unavailable();
        }
        if (request()->filled('category_id')) {
            $query->whereHas('categories', fn ($q) => $q->whereKey(request('category_id')));
        }
        if (request()->filled('price')) {
            $query->whereHas('properties', fn ($q) => $q->where('price', '>=', request('price')));
        }
        if (request()->boolean('is_sale')) {
            $promotion = \Modules\Promotion\Models\Promotion::active()->first();
            $query->whereHas('properties', fn ($q) => app(\Modules\Product\Services\StorefrontCatalog::class)->saleVariants($q, $promotion));
        }

        $sort = $filters['sort'] ?? 'updated_at';

        return $query->orderBy($sort, $filters['order'] ?? 'desc')
            ->when($sort !== 'id', fn ($list) => $list->orderByDesc('id'))
            ->paginate($filters['limit'] ?? 25);
    }

    public function store($request)
    {
        return $this->save(new Product, $request);
    }

    public function update($product, $request)
    {
        return $this->save($product, $request);
    }

    private function save(Product $product, $request): Product
    {
        $newFiles = [];
        try {
            return DB::transaction(function () use ($product, $request, &$newFiles) {
                $data = app(ProductOptions::class)->resolve($request->validated());
                $product = $product->exists ? Product::lockForUpdate()->findOrFail($product->id) : $product;
                $product->fill(Arr::only($data, ['name', 'code', 'status', 'description']))->save();
                if (isset($data['brand_ids'])) {
                    $product->brands()->sync($data['brand_ids']);
                }
                if (isset($data['category_id'])) {
                    $product->categories()->sync($data['category_id']);
                    $product->properties()->update(['category_id' => $data['category_id'] ? min($data['category_id']) : null]);
                }
                if (Arr::hasAny($data, ['variants', 'quantity', 'price', ...Variants::AXES])) {
                    app(Variants::class)->sync($product, $data);
                }
                if (! $product->wasRecentlyCreated) {
                    $this->removeFromCarts($product);
                }
                if ($request->hasFile('thumbnail')) {
                    $this->thumbnail($product);
                    $url = $this->upload($request->file('thumbnail'), 'images/products/thumbnail', $newFiles);
                    $product->update(['thumbnail' => $url]);
                }
                if ($request->hasFile('image_url')) {
                    $this->product_image($product);
                    foreach ($request->file('image_url') as $image) {
                        $meta = ['image_type' => $image->getMimeType(), 'image_size' => $image->getSize()];
                        $product->images()->create([...$meta, 'image_url' => $this->upload($image, 'images/products', $newFiles)]);
                    }
                }

                $this->refreshStock([$product->id]);

                return $product->refresh();
            });
        } catch (\Throwable $error) {
            File::delete($newFiles);
            throw $error;
        }
    }

    public function refreshStock(array $productIds): void
    {
        $quantity = \Modules\Property\Models\Property::query()
            ->whereColumn('product_id', 'products.id')
            ->where('active', true)
            ->selectRaw('COALESCE(SUM(quantity), 0)');

        DB::transaction(function () use ($productIds, $quantity) {
            Product::whereKey($productIds)->toBase()->update([
                'stock_quantity' => $quantity,
                'stock_refreshed_at' => now(),
            ]);
        }, 3);
    }

    private function upload($image, string $dir, array &$newFiles): string
    {
        File::ensureDirectoryExists(public_path($dir));
        $name = $image->hashName();
        $image->move(public_path($dir), $name);
        $newFiles[] = public_path($dir.'/'.$name);

        return asset($dir.'/'.$name);
    }

    public function thumbnail($product)
    {
        if ($product->thumbnail) {
            $path = public_path('images/products/thumbnail/'.basename($product->thumbnail));
            $product->update(['thumbnail' => null]);
            DB::afterCommit(fn () => File::delete($path));
        }
    }

    public function product_image($product)
    {
        foreach ($product->images()->get() as $image) {
            $path = public_path('images/products/'.basename($image->image_url));
            $image->delete();
            DB::afterCommit(fn () => File::delete($path));
        }
    }

    public function delete($product)
    {
        DB::transaction(function () use ($product) {
            $product = Product::lockForUpdate()->findOrFail($product->id);
            $this->thumbnail($product);
            $this->product_image($product);
            $product->update(['status' => false]);
            $this->removeFromCarts($product);
            $product->delete();
        }, 3);
    }

    private function removeFromCarts(Product $product): void
    {
        $variants = Property::where('product_id', $product->id)
            ->when($product->status, fn ($query) => $query->where(fn ($unavailable) => $unavailable
                ->where('active', false)->orWhere('quantity', 0)))
            ->orderBy('id')->lockForUpdate()->pluck('id')->all();

        $this->orders->cancelUnavailable($variants, $product->name);
        $this->carts->removeUnavailable($variants, $product->id, $product->name);
    }
}

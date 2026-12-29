<?php

namespace Modules\Product\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Category\Models\Category;
use Modules\Product\Models\Product;
use Modules\Product\Models\StorefrontSetting;
use Modules\Promotion\Models\Promotion;

class StorefrontCatalog
{
    public const CARD_RELATIONS = ['brands', 'categories', 'properties.color', 'properties.size', 'properties.material', 'properties.weight'];

    private function sales(int $days)
    {
        return DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->where('orders.status', 'paid')
            ->groupBy('order_lines.product_id')
            ->selectRaw('order_lines.product_id, SUM(order_lines.quantity) as lifetime')
            ->selectRaw($days
                ? 'SUM(CASE WHEN orders.paid_at BETWEEN ? AND ? THEN order_lines.quantity ELSE 0 END) as units'
                : 'SUM(order_lines.quantity) as units', $days ? [now()->subDays($days), now()] : []);
    }

    public function rankedCategories(int $days)
    {
        $categories = Category::orderBy('id')->get(['id', 'name', 'parent_id', 'image'])->keyBy('id');
        $units = [];
        $history = [];
        $covers = [];
        $links = DB::table('category_product as links')
            ->joinSub(Product::available()->select('id', 'thumbnail'), 'stock', 'stock.id', '=', 'links.product_id')
            ->leftJoinSub($this->sales($days), 'sales', 'sales.product_id', '=', 'links.product_id')
            ->select('links.product_id', 'links.category_id', 'stock.thumbnail', 'sales.units', 'sales.lifetime')
            ->orderByDesc('sales.units')->orderByDesc('sales.lifetime')->orderBy('links.product_id')->cursor();

        // The category page includes descendants. Count a product only once per ancestor.
        $previous = null;
        $seen = [];
        foreach ($links as $link) {
            if ($previous !== $link->product_id) {
                $seen = [];
                $previous = $link->product_id;
            }
            $id = $link->category_id;
            while (isset($categories[$id]) && ! isset($seen[$id])) {
                $seen[$id] = true;
                $units[$id] = ($units[$id] ?? 0) + (int) $link->units;
                $history[$id] = ($history[$id] ?? 0) + (int) $link->lifetime;
                if ($link->thumbnail && ! $categories[$id]->image && count($covers[$id] ?? []) < 5) {
                    $covers[$id][$link->thumbnail] = true;
                }
                $id = $categories[$id]->parent_id;
            }
        }

        $used = [];
        foreach ($covers as $id => $choices) {
            $path = array_key_first(array_diff_key($choices, $used)) ?? array_key_first($choices);
            $used[$path] = true;
            $categories[$id]->image = $path;
        }

        return $categories->toBase()->only(array_keys($units))
            ->map(fn ($category) => [...$this->category($category), 'available' => true,
                'sold_quantity' => $units[$category->id], 'lifetime' => $history[$category->id]])
            ->sortBy([['sold_quantity', 'desc'], ['lifetime', 'desc']]);
    }

    public function topCategories(StorefrontSetting $settings)
    {
        $ranked = $this->rankedCategories($settings->categories_days ?: 30);
        $selected = collect($settings->categories)->map(fn ($id) => $ranked->get($id))->filter();
        $selected = $selected->concat($ranked->where('lifetime', '>', 0));

        return $selected->unique('id')->take(5)->values()
            ->map(fn ($item) => array_intersect_key($item, array_flip(['id', 'name', 'parent_id', 'image'])));
    }

    // Without settings this is the uncurated candidate list in the admin panel.
    public function listing(string $section, ?Promotion $promotion, ?StorefrontSetting $settings = null, int $days = 0): Builder
    {
        $query = Product::available()->with('properties');
        $pins = $settings?->{$section} ?? [];
        if ($section === 'bestsellers') {
            $days = $settings?->bestsellers_days ?? $days;
            $query->leftJoinSub($this->sales($days), 'sales', 'sales.product_id', '=', 'products.id')
                ->select('products.*')->selectRaw('COALESCE(sales.units, 0) as sold_quantity');
            if (! $settings && $days) {
                $query->where('sales.units', '>', 0);
            }
        }
        if ($section === 'offers') {
            $this->onSale($query, $promotion);
            if ($settings) {
                $query->whereIn('products.id', $settings->offersActive() ? $pins : []);
            }
        }
        if ($pins) {
            $cases = '';
            foreach (array_keys($pins) as $position) {
                $cases .= " WHEN ? THEN $position";
            }
            $query->orderByRaw("CASE products.id $cases ELSE 100 END", $pins);
        }
        if ($section === 'bestsellers') {
            $query->orderByDesc('sold_quantity');
            if ($settings) {
                $query->orderByDesc('sales.lifetime');
            }
        }

        return $query->latest('products.created_at')->latest('products.id');
    }

    public function categoryTree(array $roots): array
    {
        $children = Category::get(['id', 'parent_id'])->groupBy('parent_id');
        $ids = array_fill_keys($roots, true);
        for ($i = 0; $i < count($roots); $i++) {
            foreach ($children->get($roots[$i], []) as $child) {
                if (! isset($ids[$child->id])) {
                    $roots[] = $child->id;
                    $ids[$child->id] = true;
                }
            }
        }

        return $roots;
    }

    public function search(Builder $query, string $text, bool $includeCategories = false): void
    {
        $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
        $roots = $includeCategories ? Category::whereRaw("name like ? escape '!'", [$term])->pluck('id')->all() : [];
        $query->where(function ($match) use ($term, $roots) {
            $match->whereRaw("products.name like ? escape '!'", [$term])->orWhereRaw("products.code like ? escape '!'", [$term]);
            if ($roots) {
                $ids = $this->categoryTree($roots);
                $match->orWhereHas('categories', fn ($categories) => $categories->whereKey($ids));
            }
        });
    }

    public function categories()
    {
        return Category::orderBy('id')->get(['id', 'name', 'parent_id', 'image'])
            ->map(fn ($category) => $this->category($category));
    }

    private function category(Category $category): array
    {
        return [...$category->only(['id', 'name', 'parent_id']), 'image' => $this->image($category->image)];
    }

    private function onSale(Builder $products, ?Promotion $promotion): Builder
    {
        return $products->whereHas('properties', fn ($variants) => $this->saleVariants($variants->where('quantity', '>', 0), $promotion));
    }

    public function saleVariants(Builder|Relation $variants, ?Promotion $promotion): void
    {
        if (! $promotion) {
            $variants->whereColumn('discounted_price', '<', 'price');

            return;
        }

        $minimum = $promotion->type === 'fixed' ? 1 : (int) ceil(5000 / max(1, round($promotion->amount * 100)));

        $variants->where('price', '>=', $minimum);
    }

    public function card(Product $product, ?Promotion $promotion, bool $sale = false): array
    {
        $available = $product->properties->filter(fn ($variant) => $variant->quantity > 0);
        $candidates = $available->isNotEmpty() ? $available : $product->properties;
        if ($sale) {
            $candidates = $candidates->filter(fn ($variant) => Pricing::unit($variant, $promotion) < $variant->price);
        }
        $selected = $candidates->sortBy(fn ($variant) => Pricing::unit($variant, $promotion))->first();

        $details = [];
        if ($product->relationLoaded('brands')) {
            $details = [
                'brands' => $product->brands->pluck('name'),
                'category' => $product->categories->first()?->name,
                'selected_id' => $selected?->id,
                'variants' => $product->properties->map(fn ($variant) => [
                    'id' => $variant->id, 'stock' => (int) $variant->quantity, 'regular' => (int) $variant->price,
                    'price' => Pricing::unit($variant, $promotion), 'color' => $variant->color?->name,
                    'swatch' => $variant->color?->code, 'size' => $variant->size?->title,
                    'material' => $variant->material?->title, 'weight' => $variant->weight?->title,
                ])->values(),
            ];
        }

        return [...$details, 'id' => $product->id, 'name' => $product->name, 'code' => $product->code,
            'description' => trim(html_entity_decode(strip_tags($product->description ?? ''))),
            'image' => $this->image($product->thumbnail), 'available' => $available->isNotEmpty(),
            'price' => $selected ? Pricing::unit($selected, $promotion) : null, 'regular' => $selected ? (int) $selected->price : null,
        ];
    }

    public function image(?string $path): ?string
    {
        return $path ? (Str::startsWith($path, ['http://', 'https://']) ? $path : asset(ltrim($path, '/'))) : null;
    }
}

<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Modules\Product\Models\StorefrontSetting;
use Modules\Product\Services\StorefrontCatalog;
use Modules\Category\Models\Category;
use Modules\Blog\Models\BlogPost;
use Modules\Product\Models\Product;
use Modules\Promotion\Models\Promotion;
use Modules\Shop\Models\Shop;
use Modules\Shop\Services\IranLocations;
use Modules\Slider\Models\Slider;

class StorefrontController
{
    private const COLOR_NAMES = ['white' => 'سفید', 'blue' => 'آبی', 'black' => 'مشکی'];

    public function __construct(private StorefrontCatalog $store) {}

    public function layout(): array
    {
        return $this->navigation(StorefrontSetting::current());
    }

    private function navigation(StorefrontSetting $settings): array
    {
        return [
            'shop' => Shop::first()?->only(['name', 'telephone', 'email', 'city', 'province', 'address']),
            'footer' => (object) ($settings->footer ?? []),
            'logo' => $this->store->image($settings->logo),
            'top_categories' => $this->store->topCategories($settings),
            'categories' => $this->store->categories(),
        ];
    }

    public function home(): array
    {
        $settings = StorefrontSetting::current();
        $promotion = Promotion::active()->first();
        $row = fn ($section, $limit, $selection) => $this->store->listing($section, $promotion, $selection)
            ->with(StorefrontCatalog::CARD_RELATIONS)
            ->limit($limit)->get()->map(fn (Product $product) => $this->store->card($product, $promotion, $section === 'offers'));

        return [
            ...$this->navigation($settings),
            'slides' => Slider::onHomepage()->get()->map(fn (Slider $slide) => ['id' => $slide->id, 'image' => $this->store->image($slide->slider_image_url)]),
            'posts' => BlogPost::published()->limit(3)->get()->map(fn ($post) => $post->summary()),
            'new' => $row('latest', 10, $settings),
            'bestsellers' => $row('bestsellers', 10, $settings),
            'offers' => $settings->offersActive() ? $row('offers', 10, $settings) : [],
            'starts' => $settings->starts > now()->timestamp ? $settings->starts : null,
            'deadline' => $settings->offersActive() ? $settings->deadline : null,
            'server_time' => now()->timestamp,
            'sale' => $row('offers', 4, null),
        ];
    }

    public function products(Request $request)
    {
        $filters = $request->validate(['category' => 'nullable|integer|min:1', 'sale' => 'nullable|boolean',
            'section' => 'sometimes|in:latest,bestsellers,offers', 'q' => 'nullable|string|max:100', 'page' => 'sometimes|integer|min:1|max:100000',
            'size' => 'nullable|string|max:50', 'color' => 'nullable|string|max:50']);
        $promotion = Promotion::active()->first();
        $settings = StorefrontSetting::current();
        $section = $filters['section'] ?? 'shop';
        $sale = $request->boolean('sale') || $section === 'offers';
        $query = $this->store->listing($section, $promotion, $settings)->with(StorefrontCatalog::CARD_RELATIONS);
        $category = isset($filters['category']) ? Category::findOrFail($filters['category']) : null;
        if ($category) {
            $ids = $this->store->categoryTree([$category->id]);
            $query->whereHas('categories', fn ($children) => $children->whereKey($ids));
        }
        if (isset($filters['q'])) {
            $this->store->search($query, $filters['q'], true);
        }
        if ($sale || isset($filters['color']) || isset($filters['size'])) {
            $matchingVariants = function ($variants) use ($filters, $sale, $promotion) {
                $variants->where('quantity', '>', 0);
                if ($sale) {
                    $this->store->saleVariants($variants, $promotion);
                }
                if (isset($filters['color'])) {
                    $name = self::COLOR_NAMES[$filters['color']] ?? $filters['color'];
                    $names = [$name, ...array_keys(self::COLOR_NAMES, $name, true)];
                    $variants->whereHas('color', fn ($color) => $color->whereIn('name', $names));
                }
                if (isset($filters['size'])) {
                    $variants->whereHas('size', fn ($size) => $size->where('title', $filters['size']));
                }
            };
            $query->whereHas('properties', $matchingVariants);
            if (isset($filters['color']) || isset($filters['size'])) {
                $query->with(['properties' => $matchingVariants]);
            }
        }

        $page = $query->paginate(20)->through(fn (Product $product) => $this->store->card($product, $promotion, $sale));
        $colors = \Modules\Color\Models\Color::orderBy('name')->get(['name', 'code'])
            ->mapWithKeys(fn ($color) => [self::COLOR_NAMES[$color->name] ?? $color->name => $color->code]);

        return ['category' => $category?->only(['id', 'name', 'parent_id']), 'products' => $page, ...$this->navigation($settings),
            'deadline' => $section === 'offers' && $settings->offersActive() ? $settings->deadline : null,
            'server_time' => now()->timestamp,
            'sizes' => \Modules\Size\Models\Size::orderBy('title')->pluck('title'),
            'colors' => $colors->keys()->map(fn ($name) => (string) $name),
            'swatches' => (object) $colors->all()];
    }

    public function product(int $product): array
    {
        $item = $this->catalog()->with([...StorefrontCatalog::CARD_RELATIONS, 'images'])
            ->withAvg('rates', 'rating')->withCount(['comments as published_comments_count' => fn ($q) => $q->where('status', true)])
            ->findOrFail($product);
        $promotion = Promotion::active()->first();

        $related = $this->catalog()->whereKeyNot($item->id)
            ->whereHas('categories', fn ($query) => $query->whereKey($item->categories->modelKeys()))
            ->with(StorefrontCatalog::CARD_RELATIONS)->latest('id')->limit(4)->get();

        return [...$this->store->card($item, $promotion),
            'related' => $related->map(fn (Product $other) => $this->store->card($other, $promotion)),
            'images' => $item->images->map(fn ($image) => $this->store->image($image->image_url))->filter()->values(),
            'categories' => $item->categories->map->only(['id', 'name', 'parent_id'])->values(),
            'rating' => $item->rates_avg_rating !== null ? round((float) $item->rates_avg_rating, 1) : null,
            'comments_count' => $item->published_comments_count,
            'comments' => $item->comments()->where('status', true)->latest('id')->limit(12)->get(['id', 'text'])->toArray(),
        ];
    }

    public function locations(): array
    {
        return IranLocations::all();
    }

    public function sitemap(Request $request): array
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);

        return ['products' => $this->catalog()->orderBy('id')->paginate(500, ['id', 'name']), 'categories' => $this->store->categories(),
            'posts' => BlogPost::published()->get(['id', 'title'])];
    }

    private function catalog(): Builder
    {
        return Product::available();
    }

}

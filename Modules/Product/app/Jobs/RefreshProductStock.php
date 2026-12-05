<?php

namespace Modules\Product\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;

class RefreshProductStock implements ShouldQueue
{
    use Queueable;

    /** @param list<int>|null $productIds */
    public function __construct(public readonly ?array $productIds = null) {}

    public function middleware(): array
    {
        return $this->productIds === null
            ? [(new WithoutOverlapping('all-products'))->dontRelease()->expireAfter(3600)]
            : [];
    }

    public function handle(ProductRepository $products): void
    {
        Product::select('id')
            ->when($this->productIds !== null, fn ($query) => $query->whereKey($this->productIds))
            ->chunkById(250, fn ($batch) => $products->refreshStock($batch->modelKeys()));
    }
}

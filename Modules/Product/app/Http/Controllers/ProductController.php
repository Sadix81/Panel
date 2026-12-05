<?php

namespace Modules\Product\Http\Controllers;

use Modules\Product\Http\Requests\CreateProductrequest;
use Modules\Product\Http\Requests\UpdateProductrequest;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;
use Modules\Product\Transformers\IndexProductResource;
use Modules\Product\Transformers\ShowProductResource;

class ProductController
{
    public function __construct(private ProductRepository $products) {}

    public function index()
    {
        return IndexProductResource::collection($this->products->index());
    }

    public function show(Product $product)
    {
        return new ShowProductResource($product);
    }

    public function store(CreateProductrequest $request)
    {
        return (new ShowProductResource($this->products->store($request)))->response()->setStatusCode(201);
    }

    public function update(Product $product, UpdateProductrequest $request)
    {
        return new ShowProductResource($this->products->update($product, $request));
    }

    public function thumbnail(Product $product)
    {
        $this->products->thumbnail($product);

        return response()->noContent();
    }

    public function product_image(Product $product)
    {
        $this->products->product_image($product);

        return response()->noContent();
    }

    public function destroy(Product $product)
    {
        $this->products->delete($product);

        return response()->noContent();
    }
}

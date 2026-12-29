<?php

namespace Modules\Product\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Modules\Product\Http\Requests\CreateProductrequest;
use Modules\Product\Http\Requests\UpdateProductrequest;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;
use Modules\Product\Services\Pricing;
use Modules\Product\Services\ProductPriceIncrease;
use Modules\Product\Transformers\IndexProductResource;
use Modules\Product\Transformers\ShowProductResource;

class ProductController
{
    public function __construct(private ProductRepository $products) {}

    public function index()
    {
        return IndexProductResource::collection($this->products->index());
    }

    public function options(): array
    {
        abort_unless(Gate::any(['products.create', 'products.update']), 403);

        return [
            'brands' => DB::table('brands')->orderBy('name')->get(['id', 'name as label']),
            'categories' => DB::table('categories')->orderBy('name')->get(['id', 'name as label', 'parent_id']),
            'colors' => DB::table('colors')->orderBy('name')->get(['id', 'name as label', 'code']),
            'sizes' => DB::table('sizes')->orderBy('title')->get(['id', 'title as label']),
            'materials' => DB::table('materials')->orderBy('title')->get(['id', 'title as label']),
            'weights' => DB::table('weights')->orderBy('unit_amount')->get(['id', 'title as label', 'weight_unit_id', 'unit_amount']),
            'weight_units' => DB::table('weight_units')->orderBy('id')->get(['id', 'name as label']),
        ];
    }

    public function show(Product $product)
    {
        return new ShowProductResource($product->loadExists('cartItems as has_open_cart_items'));
    }

    public function store(CreateProductrequest $request)
    {
        return (new ShowProductResource($this->products->store($request)))->response()->setStatusCode(201);
    }

    public function update(Product $product, UpdateProductrequest $request)
    {
        return new ShowProductResource($this->products->update($product, $request));
    }

    public function increasePrices(Request $request, ProductPriceIncrease $increase): array
    {
        $data = $request->validate([
            'product_ids' => 'required|array|list|min:1',
            'product_ids.*' => 'required|integer|min:1',
            'type' => 'required|in:fixed,percentage',
            'amount' => ['bail', 'required', 'numeric', 'gt:0', 'max:'.Pricing::MAX_PRICE,
                $request->input('type') === 'fixed' ? 'integer' : 'decimal:0,2'],
        ], [
            'product_ids.required' => 'حداقل یک محصول انتخاب کنید.',
            'amount.integer' => 'مبلغ افزایش به ریال و عدد صحیح باشد.',
            'amount.decimal' => 'درصد افزایش حداکثر دو رقم اعشار دارد.',
        ], ['amount' => 'میزان افزایش قیمت', 'type' => 'نوع افزایش قیمت']);

        return $increase->apply($data['product_ids'], $data['type'], $data['amount']);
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

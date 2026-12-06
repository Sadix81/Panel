<?php

namespace Modules\Shop\Repository;

use Modules\Shop\Models\Shop;

class ShopRepository implements ShopRepositoryInterface
{
    public function index()
    {
        $shop = Shop::all();

        return $shop;
    }

    public function update($shop, $request)
    {
        $shop->update($request->safe()->except('email'));

    }
}

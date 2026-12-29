<?php

namespace Modules\Cart\Http\Controllers;

use App\Models\User;
use Modules\Cart\Models\Cart;
use Modules\Cart\Http\Requests\AddToCartRequest;
use Modules\Cart\Http\Requests\RemoveCartItemRequest;
use Modules\Cart\Http\Requests\UpdatecartQuantityRequest;
use Modules\Cart\Repository\Cart\CartRepository;
use Modules\Cart\Transformers\IndexCartResource;
use Modules\Discount\Models\Discount;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController
{
    public function __construct(private CartRepository $carts) {}

    private function result($cart, int $status = 200)
    {
        $response = (new IndexCartResource($cart))->response()->setStatusCode($status);
        if ($cookie = request()->attributes->get('cart_cookie')) {
            $response->cookie('panel_cart', $cookie, 525600, '/', null, request()->isSecure(), true, false, 'lax');
        }

        return $response;
    }

    public function index()
    {
        return IndexCartResource::collection($this->carts->index());
    }

    public function create_cart()
    {
        return $this->result($this->carts->create_cart(), 201);
    }

    public function addToCart(AddToCartRequest $request)
    {
        return $this->result($this->carts->addToCart($request));
    }

    public function updateCartQuantity(UpdatecartQuantityRequest $request)
    {
        return $this->result($this->carts->updateCartQuantity($request));
    }

    public function removeProduct(RemoveCartItemRequest $request)
    {
        return $this->result($this->carts->removeProduct($request));
    }

    public function applyCoupon(Request $request)
    {
        $data = $request->validate(['coupon_id' => 'required_without:code|integer|exists:discounts,id', 'code' => 'required_without:coupon_id|string|max:191']);
        $id = $data['coupon_id'] ?? Discount::where('name', trim($data['code']))->value('id');
        if (! $id) {
            throw ValidationException::withMessages(['code' => 'کد تخفیف پیدا نشد.']);
        }

        return $this->result($this->carts->coupon($id));
    }

    public function mergeGuest()
    {
        $this->carts->mergeGuest();

        return response()->noContent()->withoutCookie('panel_cart');
    }

    public function removeCoupon()
    {
        return $this->result($this->carts->coupon(null));
    }

    public function clearCart()
    {
        $this->carts->clearCart();

        return response()->noContent();
    }

    public function cart(User $user)
    {
        $cart = Cart::where('user_id', $user->id)->first();

        return $cart ? $this->carts->quote($cart) : ['items' => [], 'total_price' => 0, 'discounted_price' => 0, 'after_item_discounts' => 0, 'coupon' => null, 'coupon_discount' => 0, 'final_price' => 0];
    }}

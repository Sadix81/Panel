<?php

namespace Modules\Cart\Repository\Cart;

use App\Models\User;
use Modules\Discount\Services\CartCoupon;
use Modules\Product\Services\Pricing;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Cart\Models\Cart;
use Modules\Discount\Models\Discount;
use Modules\Order\Services\PanelNotice;
use Modules\Promotion\Models\Promotion;
use Modules\Property\Models\Property;

class CartRepository implements CartRepositoryInterface
{
    private function owned(bool $create = false): ?Cart
    {
        if ($user = request()->user('api')) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $owner = ['user_id' => $user->id];
        } else {
            $cookie = request()->cookie('panel_cart');
            try {
                $uuid = $cookie ? Crypt::decryptString($cookie) : null;
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                $uuid = null;
            }
            if (! $uuid && ! $create) {
                return null;
            }
            $uuid ??= (string) Str::uuid();
            $owner = ['uuid' => $uuid, 'user_id' => null];
            request()->attributes->set('cart_cookie', Crypt::encryptString($uuid));
        }
        $query = Cart::where($owner)->orderBy('id')->lockForUpdate();

        return $query->first() ?? ($create ? Cart::create($owner) : null);
    }

    public function index()
    {
        return DB::transaction(function () {
            $cart = $this->owned();
            if (! $cart) {
                return collect();
            }
            $this->refreshTotals($cart);
            if (! $cart->user_id) {
                $cart->setAttribute('notices', PanelNotice::guestCartNotices($cart->id));
            }

            return collect([$cart]);
        });
    }

    public function create_cart()
    {
        return DB::transaction(fn () => $this->refreshTotals($this->owned(true)));
    }

    public function mergeGuest(): void
    {
        $cookie = request()->cookie('panel_cart');
        try {
            $uuid = $cookie ? Crypt::decryptString($cookie) : null;
        } catch (\Illuminate\Contracts\Encryption\DecryptException) {
            return;
        }
        if (! $uuid) {
            return;
        }

        DB::transaction(function () use ($uuid) {
            $cart = $this->owned(true);
            $guest = Cart::where('uuid', $uuid)->whereNull('user_id')->lockForUpdate()->first();
            if (! $guest) {
                return;
            }
            foreach ($guest->cartItems()->get() as $item) {
                $line = $cart->cartItems()->firstOrNew(['property_id' => $item->property_id]);
                $line->fill(['product_id' => $item->product_id, 'quantity' => max((int) $line->quantity, (int) $item->quantity)])->save();
            }
            if (! $cart->coupon_id && $guest->coupon_id) {
                $cart->coupon_id = $guest->coupon_id;
            }
            $guest->cartItems()->delete();
            $guest->delete();
            $this->refreshTotals($cart);
        }, 3);
    }

    public function quote(Cart $cart, bool $lock = false): array
    {
        $items = $cart->cartItems()->orderBy('property_id')->get();
        $query = Property::with(['products', 'color', 'size', 'material', 'weight'])->whereIn('id', $items->pluck('property_id'))->orderBy('id');
        $variants = ($lock ? $query->lockForUpdate() : $query)->get()->keyBy('id');
        $campaign = Promotion::active()->first();
        $lines = [];
        foreach ($items as $item) {
            $v = $variants->get($item->property_id);
            if (! $v?->products) {
                continue;
            }
            $unit = Pricing::unit($v, $campaign);
            $lines[] = [
                'product_id' => $item->product_id, 'property_id' => $v->id, 'name' => $v->products->name,
                'code' => $v->products->code, 'color' => $v->color?->name, 'size' => $v->size?->title,
                'material' => $v->material?->title, 'weight' => $v->weight?->title,
                'quantity' => (int) $item->quantity, 'unit_price' => (int) round($v->price), 'unit_payable' => $unit,
                'discount_type' => $campaign?->type ?? $v->type, 'discount_amount' => $campaign?->amount ?? $v->amount,
                'available' => $v->active && $v->products->status && $v->quantity >= $item->quantity,
                'line_total' => $unit * $item->quantity,
            ];
        }
        $gross = 0;
        $payable = 0;
        foreach ($lines as $line) {
            $base = $line['unit_price'] * $line['quantity'];
            if ($gross > PHP_INT_MAX - $base) {
                throw ValidationException::withMessages(['quantity' => 'جمع سبد از محدوده عددی مجاز بیشتر است.']);
            }
            $gross += $base;
            $payable += $line['line_total'];
        }
        $coupon = $cart->coupon_id ? CartCoupon::describe(Discount::find($cart->coupon_id), $payable) : null;

        return ['items' => $lines, 'total_price' => $gross, 'discounted_price' => $gross - $payable,
            'after_item_discounts' => $payable, 'coupon' => $coupon, 'coupon_discount' => $coupon['saved_rials'] ?? 0,
            'final_price' => $payable - ($coupon['saved_rials'] ?? 0)];
    }

    private function refreshTotals(Cart $cart): Cart
    {
        $quote = $this->quote($cart);
        $cart->update(\Illuminate\Support\Arr::only($quote, ['total_price', 'discounted_price', 'final_price']));
        foreach (['items', 'coupon', 'coupon_discount', 'after_item_discounts'] as $field) {
            $cart->setAttribute($field, $quote[$field]);
        }

        return $cart;
    }

    public function removeUnavailable(array $variantIds, int $productId, string $name): void
    {
        if ($variantIds === []) {
            return;
        }

        $cartIds = DB::table('cart_items')->whereIn('property_id', $variantIds)->distinct()->pluck('cart_id');
        $carts = Cart::whereKey($cartIds)->orderBy('id')->lockForUpdate()->get();
        $notified = [];
        $notice = [
            'product_id' => $productId, 'name' => $name, 'available' => 0,
            'message' => 'موجودی «'.$name.'» تمام شد و از سبد خرید حذف شد.',
        ];
        foreach ($carts as $cart) {
            if (! $cart->cartItems()->whereIn('property_id', $variantIds)->delete()) {
                continue;
            }
            $this->refreshTotals($cart);
            if (! $cart->user_id) {
                PanelNotice::forGuestCart($cart->id, $notice);
            } elseif (! isset($notified[$cart->user_id])) {
                PanelNotice::send('stock.unavailable', $notice, null, $cart->user_id);
                $notified[$cart->user_id] = true;
            }
        }
    }

    public function addToCart($request)
    {
        return $this->setQuantity($request, true);
    }

    public function updateCartQuantity($request)
    {
        return $this->setQuantity($request, false);
    }

    private function setQuantity($request, bool $create)
    {
        return DB::transaction(function () use ($request, $create) {
            $cart = $this->owned($create);
            abort_unless($cart, 404);
            $query = Property::where('active', true)->whereHas('products', fn ($q) => $q->where('status', true));
            if ($request->filled('property_id')) {
                $query->whereKey($request->property_id);
                if ($request->filled('product_id')) {
                    $query->where('product_id', $request->product_id);
                }
            } else {
                $query->where('product_id', $request->product_id)->where('color_id', $request->color_id)->where('size_id', $request->size_id);
            }
            $matches = $query->limit(2)->lockForUpdate()->get();
            if ($matches->count() !== 1) {
                throw ValidationException::withMessages(['property_id' => 'یک تنوع مشخص و فعال انتخاب کنید.']);
            }
            $variant = $matches->first();
            $line = $cart->cartItems()->firstOrNew(['property_id' => $variant->id]);
            abort_if(! $create && ! $line->exists, 404);
            $quantity = (int) $request->quantity;
            if ($create && $request->boolean('increment')) {
                $quantity += (int) $line->quantity;
            }
            abort_if($variant->quantity < $quantity, 409, 'موجودی کافی نیست.');
            $line->fill(['product_id' => $variant->product_id, 'quantity' => $quantity])->save();

            return $this->refreshTotals($cart);
        }, 3);
    }

    public function removeProduct($request)
    {
        return DB::transaction(function () use ($request) {
            $cart = $this->owned();
            abort_unless($cart, 404);
            $cart->cartItems()->where('property_id', $request->property_id)->delete();

            return $this->refreshTotals($cart);
        });
    }

    public function coupon(?int $id): Cart
    {
        return DB::transaction(function () use ($id) {
            $cart = $this->owned();
            abort_unless($cart, 404);
            $cart->coupon_id = $id;
            $quote = $this->quote($cart);
            CartCoupon::requireEligible($quote['coupon']);
            $cart->save();

            return $this->refreshTotals($cart);
        });
    }

    public function clearCart()
    {
        return DB::transaction(function () {
            if ($cart = $this->owned()) {
                $cart->coupon_id = null;
                $cart->cartItems()->delete();
                $this->refreshTotals($cart);
            }
        });
    }
}

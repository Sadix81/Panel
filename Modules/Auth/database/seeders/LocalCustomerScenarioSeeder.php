<?php

namespace Modules\Auth\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Models\Cart;
use Modules\Cart\Repository\Cart\CartRepository;
use Modules\Favorite\Models\Favorite;
use Modules\Product\Models\Product;

class LocalCustomerScenarioSeeder extends Seeder
{
    // An explicit opt-in for one local customer. Never part of the default installation.
    public function run(CartRepository $carts): void
    {
        if (! app()->environment('local', 'testing') || config('installations.mode') !== 'store') {
            return;
        }

        $mobile = getenv('LOCAL_CUSTOMER_MOBILE');
        if (! $mobile) {
            throw new \LogicException('شمارهٔ حساب آزمایشی را تعیین کنید.');
        }

        DB::transaction(function () use ($mobile, $carts) {
            $customer = User::where('mobile', $mobile)->lockForUpdate()->sole();
            if ($customer->roles()->exists() || $customer->permissions()->exists()) {
                throw new \LogicException('حساب انتخاب‌شده مشتری نیست.');
            }
            $admin = User::where('username', 'admin')->firstOrFail();
            $cart = Cart::firstOrCreate(['user_id' => $customer->id]);
            foreach (['STYLE-TEE-01', 'STYLE-JACKET-02', 'STYLE-BLOUSE-03', 'STYLE-PANTS-04', 'STYLE-LONG-02', 'STYLE-PULLOVER-05'] as $i => $code) {
                $product = Product::available()->where('code', $code)->first();
                if (! $product) {
                    continue;
                }
                $variant = $product->properties()->where('quantity', '>', 0)->orderBy('price')->firstOrFail();
                $key = ['product_id' => $product->id, 'property_id' => $variant->id];
                if ($i < 3) {
                    $cart->cartItems()->firstOrCreate($key, ['quantity' => 1]);
                } else {
                    Favorite::firstOrCreate($key + ['user_id' => $customer->id]);
                }
            }
            $cart->update(array_intersect_key($carts->quote($cart), array_flip(['total_price', 'discounted_price', 'final_price'])));

            $threads = [
                'راهنمای انتخاب سایز کاپشن' => [
                    'قد من ۱۷۸ سانتی‌متر است. برای کاپشن پفی بین L و XL کدام را پیشنهاد می‌کنید؟',
                ],
                'رنگ کفش پیاده‌روی' => [
                    'کفش پیاده‌روی صورتی رنگ دیگری هم دارد؟',
                    'سلام صدرا، رنگ سبز را هم در صفحهٔ محصول می‌توانی انتخاب کنی. با انتخاب رنگ، سایزهای موجود مشخص می‌شوند.',
                ],
                'تغییر سایز تی‌شرت در سبد خرید' => [
                    'تی‌شرت سفید را با سایز M انتخاب کردم. چطور به L تغییرش بدهم؟',
                    'از سبد روی نام تی‌شرت بزن و در صفحهٔ محصول سایز L را انتخاب کن.',
                    'سایز جدید را اضافه کردم. الان هر دو سایز در سبد هستند، قبلی را حذف کنم؟',
                    'بله، کنار ردیف سایز M روی حذف بزن. سایز L در سبدت باقی می‌ماند.',
                ],
                'پیگیری فاکتور سفارش' => [
                    'فایل فاکتور را بعد از خرید از کدام بخش دریافت کنم؟',
                    'در حساب من، سفارش‌های قبلی را باز کن و سفارش موردنظر را انتخاب کن.',
                    'برای سفارشی که در انتظار پرداخت است هم فایل دارد؟',
                    'فاکتور پس از پرداخت موفق صادر می‌شود. در جزئیات همان سفارش دکمهٔ دریافت PDF را می‌بینی.',
                ],
            ];
            $day = 1;
            foreach ($threads as $subject => $messages) {
                $key = ['user_id' => $customer->id, 'subject' => $subject];
                if (DB::table('tickets')->where($key)->exists()) {
                    continue;
                }
                $start = now()->subDays($day++);
                $ticket = DB::table('tickets')->insertGetId($key + [
                    'created_at' => $start, 'updated_at' => $start->copy()->addMinutes(15 * (count($messages) - 1)),
                ]);
                $reply = null;
                foreach ($messages as $index => $body) {
                    $date = $start->copy()->addMinutes(15 * $index);
                    $reply = DB::table('ticket_messages')->insertGetId([
                        'ticket_id' => $ticket, 'user_id' => $index % 2 ? $admin->id : $customer->id,
                        'body' => $body, 'reply_to' => $reply, 'created_at' => $date, 'updated_at' => $date,
                    ]);
                }
            }
        });
    }
}

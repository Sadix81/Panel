<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\Auth\Emails\LoginMail;
use Modules\ForgotPassword\Emails\ForgotPasswordMail;
use Modules\Order\Models\Order;
use Modules\Payment\Services\PaymentVerifier;
use Modules\Payment\Services\VerifiedPayment;
use Modules\Permission\Database\Seeders\PermissionDatabaseSeeder;
use Modules\Product\Jobs\RefreshProductStock;
use Modules\Product\Models\Product;
use Modules\Product\Repository\ProductRepository;
use Modules\Property\Models\Property;
use Modules\Rating\Jobs\RecalculateRatings;
use Tests\TestCase;

class PanelApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionDatabaseSeeder::class);
    }

    private function user(string $name, ?string $role = null): User
    {
        $user = User::create(['username' => $name, 'lastname' => 'آزمایشی', 'email' => $name.'@example.test',
            'mobile' => '09123456789', 'password' => 'ExamplePass123', 'email_verified_at' => now()]);
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function product(): array
    {
        $category = DB::table('categories')->insertGetId(['name' => 'پوشاک']);
        $color = DB::table('colors')->insertGetId(['name' => 'آبی', 'code' => '#0000ff']);
        $large = DB::table('sizes')->insertGetId(['title' => 'L']);
        $xl = DB::table('sizes')->insertGetId(['title' => 'XL']);

        return $this->postJson('/api/v1/product', ['name' => 'شلوار آبی', 'status' => 1, 'category_id' => [$category],
            'variants' => [
                ['color_id' => $color, 'size_id' => $large, 'price' => 1000000, 'quantity' => 1, 'type' => 'percentage', 'amount' => 20],
                ['color_id' => $color, 'size_id' => $xl, 'price' => 99000000000, 'quantity' => 3],
            ]])->assertCreated()->json('data');
    }

    public function test_last_unit_payment_history_invoice_and_retry(): void
    {
        $owner = $this->user('manager', 'SuperAdmin');
        Passport::actingAs($owner);
        $this->postJson('/api/v1/shop/info', ['name' => 'فروشگاه نمونه', 'telephone' => '02112345678', 'country' => 'ایران', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'نشانی نمونه'])->assertCreated();
        $product = $this->product();
        $variant = $product['variants'][0]['id'];
        $coupon = DB::table('discounts')->insertGetId(['name' => 'OFF', 'type' => 'percentage', 'amount' => 10, 'status' => true]);
        $buyers = [$this->user('ali'), $this->user('reza')];
        $orders = [];
        foreach ($buyers as $buyer) {
            Passport::actingAs($buyer);
            $this->postJson('/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1])
                ->assertOk()->assertJsonPath('data.final_price', 800000);
            $this->getJson('/api/v1/cart/index')->assertOk()->assertJsonCount(1, 'data');
            $this->putJson('/api/v1/cart/coupon', ['coupon_id' => $coupon])->assertOk()->assertJsonPath('data.coupon.saved_rials', 80000);
            $payload = ['request_key' => (string) Str::uuid()];
            $orders[] = $this->postJson('/api/v1/orders', $payload)->assertCreated()->assertJsonPath('total', 720000)->json();
            $this->postJson('/api/v1/orders', $payload)->assertOk();
        }
        Passport::actingAs($owner);
        $this->putJson('/api/v1/product/'.$product['id'], ['name' => 'نام جدید'])->assertOk()->assertJsonPath('data.variants.0.id', $variant);
        $this->assertDatabaseCount('cart_items', 2);
        $this->assertSame(1, (int) Property::find($variant)->quantity);
        $this->assertDatabaseHas('orders', ['id' => $orders[0]['id'], 'status' => 'pending', 'invoice_number' => null]);
        $this->app->bind(PaymentVerifier::class, fn () => new class implements PaymentVerifier
        {
            public function verify(Order $order, string $providerToken): VerifiedPayment
            {
                return new VerifiedPayment($order->number, $providerToken, $order->total);
            }
        });
        Bus::fake([RefreshProductStock::class]);
        $url = '/api/v1/payments/'.$orders[0]['number'].'/verify';
        $invoiceNumber = $this->postJson($url, ['provider_token' => 'test-bank-1'])->assertOk()
            ->assertJsonPath('status', 'paid')->assertJsonPath('invoice_number_display', '0001')->json('invoice_number');
        $this->assertSame(1, $invoiceNumber);
        $this->postJson($url, ['provider_token' => 'test-bank-1'])->assertOk()->assertJsonPath('invoice_number', $invoiceNumber);
        $this->postJson('/api/v1/payments/'.$orders[1]['number'].'/verify', ['provider_token' => 'test-bank-2'])
            ->assertConflict()->assertJsonPath('status', 'payment_review')->assertJsonPath('invoice_number', null);
        $this->assertDatabaseHas('orders', ['id' => $orders[1]['id'], 'invoice_number' => null]);
        Bus::assertDispatched(RefreshProductStock::class, fn ($job) => $job->productIds === [$product['id']]);
        Bus::assertDispatchedTimes(RefreshProductStock::class, 1);
        $this->getJson('/api/v1/product/'.$product['id'])->assertOk()->assertJsonPath('data.stock_quantity', 3);
        $this->assertDatabaseCount('payment_receipts', 2);
        $this->assertDatabaseHas('discounts', ['id' => $coupon, 'used_count' => 1]);
        $this->assertDatabaseHas('properties', ['id' => $variant, 'quantity' => 0]);
        $this->assertDatabaseHas('panel_notices', ['user_id' => $buyers[1]->id, 'event' => 'stock.unavailable']);
        $this->getJson('/api/v1/admin/buyers')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/users/'.$buyers[0]->id.'/orders')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.lines.0.snapshot.name', 'شلوار آبی')->assertJsonPath('data.0.coupon.name', 'OFF');
        $accountant = $this->user('finance', 'Accountant');
        Passport::actingAs($accountant);
        $this->getJson('/api/v1/admin/reports/sales')->assertOk()->assertJsonPath('sales_rials', '720000');
        $usage = $this->getJson('/api/v1/admin/users/'.$buyers[0]->id.'/coupon-usage')->assertOk()->json('data.0');
        $this->assertSame('percentage', $usage['coupon_type']);
        $this->assertEquals(80000, $usage['saved_rials']);
        $pdf = $this->get('/api/v1/orders/'.$orders[0]['id'].'/invoice.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        if ($preview = getenv('PANEL_TEST_PDF')) {
            file_put_contents($preview, $pdf->getContent());
        }
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/users/'.$buyers[1]->id.'/cart')->assertForbidden();
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertForbidden();

        Passport::actingAs($buyers[1]);
        $this->postJson('/api/v1/cart/add/product', ['property_id' => $product['variants'][1]['id'], 'quantity' => 1])->assertOk();
        $anotherOrder = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json();
        Passport::actingAs($owner);
        $nextNumber = $this->postJson('/api/v1/payments/'.$anotherOrder['number'].'/verify', ['provider_token' => 'test-bank-3'])
            ->assertOk()->assertJsonPath('invoice_number', $invoiceNumber + 1)->json('invoice_number');
        $this->assertNotSame($anotherOrder['id'], $nextNumber);
        $this->getJson('/api/v1/admin/invoices?search=0002')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $anotherOrder['id'])->assertJsonPath('data.0.invoice_number', $nextNumber)
            ->assertJsonPath('data.0.invoice_number_display', '0002');
        $this->get('/api/v1/orders/'.$anotherOrder['id'].'/invoice.pdf')->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="invoice-0002.pdf"');
        $this->assertSame('10000', (new Order(['invoice_number' => 10000]))->invoice_number_display);
    }

    public function test_login_challenge_and_one_time_reset(): void
    {
        Mail::fake();
        $user = $this->user('member');
        $user->update(['twofactor' => true]);
        $this->postJson('/api/auth/user/login', ['email' => $user->email, 'password' => 'wrong'])->assertUnauthorized();
        Mail::assertNothingSent();
        $this->postJson('/api/auth/user/login', ['username' => $user->username, 'password' => 'ExamplePass123'])->assertAccepted()->assertJsonPath('twofactor_required', true);
        Mail::assertSent(LoginMail::class);
        $id = $this->postJson('/api/v1/forgot/password', ['email' => $user->email])->assertAccepted()->json('challenge_id');
        $mail = Mail::sent(ForgotPasswordMail::class)->first();
        $code = $mail->content()->with['otp'];
        $grant = $this->postJson('/api/v1/password/verify/code', ['challenge_id' => $id, 'code' => $code])->assertOk()->json();
        $body = [...$grant, 'password' => 'Replacement123', 'confirmpassword' => 'Replacement123'];
        $this->patchJson('/api/v1/change/forgot/password', $body)->assertNoContent();
        $this->patchJson('/api/v1/change/forgot/password', $body)->assertUnprocessable();
        $this->assertTrue(Hash::check('Replacement123', $user->fresh()->password));
        $this->assertDatabaseCount('account_challenges', 0);
    }

    public function test_store_profile_edits_avatar_and_mobile_without_allowing_self_service_email_changes(): void
    {
        $admin = $this->user('profile-owner', 'SuperAdmin');
        Passport::actingAs($admin);
        $shop = ['name' => 'فروشگاه نمونه', 'country' => 'ایران', 'province' => 'تهران', 'city' => 'تهران', 'address' => 'نشانی نمونه'];
        $id = $this->postJson('/api/v1/shop/info', $shop)->assertCreated()->assertJsonPath('data.email', $admin->email)->json('data.id');
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('store_email', $admin->email);
        $this->putJson('/api/v1/shop/info/update/'.$id, $shop + ['email' => 'other@example.test'])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
        $this->patchJson('/api/v1/me/admin-account', ['email' => 'other@example.test', 'current_password' => 'ExamplePass123'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $profile = '/api/v1/profile/update/'.$admin->id.'/profile';
        $this->putJson($profile, ['email' => 'other@example.test', 'current_password' => 'ExamplePass123'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->putJson($profile, ['mobile' => '09120030040'])->assertOk();

        $public = public_path();
        $temporary = sys_get_temp_dir().DIRECTORY_SEPARATOR.'panel-avatar-'.Str::uuid();
        app()->usePublicPath($temporary);
        try {
            $this->post($profile, ['_method' => 'PUT', 'avatar' => UploadedFile::fake()->image('portrait.png', 60, 60)])->assertOk();
            $saved = $admin->fresh();
            $this->assertSame('09120030040', $saved->mobile);
            $this->assertFileExists(public_path('images/profile/'.basename($saved->avatar)));
        } finally {
            app()->usePublicPath($public);
            File::deleteDirectory($temporary);
        }

        app(\Modules\Permission\Services\AdminAccounts::class)->update($admin->id, ['email' => 'managed@example.test'], 'central:1');
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'email' => 'managed@example.test']);
        $this->assertDatabaseHas('shops', ['id' => $id, 'email' => 'managed@example.test']);

        $employee = $this->user('profile-employee', 'Employee');
        DB::table('shops')->where('id', $id)->update(['email' => 'store-first@example.test']);
        (require module_path('Permission', 'database/migrations/2026_12_06_000004_use_store_email_for_owner.php'))->up();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'email' => 'store-first@example.test']);
        Passport::actingAs($employee);
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('store_email', 'store-first@example.test')
            ->assertJsonPath('user.email', $employee->email);
        $this->putJson('/api/v1/profile/update/'.$employee->id.'/profile', ['email' => 'other@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        Mail::fake();
        $this->postJson('/api/v1/forgot/password', ['email' => 'store-first@example.test'])->assertAccepted();
        Mail::assertSent(ForgotPasswordMail::class, fn ($mail) => $mail->hasTo('store-first@example.test'));
    }

    public function test_staff_ticket_comment_favorites_and_rating_permissions(): void
    {
        $admin = $this->user('admin', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $customer = $this->user('customer');
        Passport::actingAs($customer);
        $ticket = $this->postJson('/api/v1/tickets', ['subject' => 'ارسال', 'body' => 'سؤال'])->assertCreated()->json('id');
        $this->postJson('/api/v1/favorite', ['product_id' => $product['id']])->assertSuccessful();
        DB::table('rates')->insert(['user_id' => $customer->id, 'product_id' => $product['id'], 'rating' => 4]);
        app(RecalculateRatings::class)->handle();
        $this->assertDatabaseHas('rate_products', ['product_id' => $product['id'], 'totalrating' => '4']);
        $employee = $this->user('staff', 'Employee');
        Passport::actingAs($employee);
        $this->getJson('/api/v1/tickets')->assertOk()->assertJsonPath('data.0.owner_username', 'customer');
        $this->getJson('/api/v1/tickets?status=waiting&limit=10')->assertOk()
            ->assertJsonPath('data.0.answer_status', 'waiting')->assertJsonPath('per_page', 10);
        $this->postJson('/api/v1/tickets', ['subject' => 'موضوع', 'body' => 'متن'])->assertForbidden();
        $this->postJson('/api/v1/tickets/'.$ticket.'/messages', ['body' => 'پاسخ'])->assertNoContent();
        $date = now('Asia/Tehran')->toDateString();
        $this->getJson('/api/v1/tickets?status=answered&from='.$date.'&to='.$date)->assertOk()
            ->assertJsonPath('data.0.answer_status', 'answered');
        $this->getJson('/api/v1/tickets/'.$ticket)->assertOk()
            ->assertJsonPath('messages.data.0.author_username', 'customer')
            ->assertJsonPath('messages.data.1.author_username', 'staff');
        $this->getJson('/api/v1/admin/favorites')->assertForbidden();
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertForbidden();
        Passport::actingAs($admin);
        $this->getJson('/api/v1/admin/users/'.$customer->id.'/favorites')->assertOk()->assertJsonPath('data.0.product.id', $product['id']);
        Passport::actingAs($customer);
        $this->postJson('/api/v1/tickets/'.$ticket.'/messages', ['body' => 'سؤال تازه دارم'])->assertNoContent();
        $this->getJson('/api/v1/tickets?status=waiting')->assertOk()->assertJsonPath('data.0.answer_status', 'waiting');
    }

    public function test_product_removal_preserves_paid_invoice_and_cancels_unpaid_order(): void
    {
        $admin = $this->user('removal-manager', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $variant = $product['variants'][1]['id'];
        $buyers = [$this->user('paid-buyer'), $this->user('waiting-buyer')];
        $orders = [];
        foreach ($buyers as $buyer) {
            Passport::actingAs($buyer);
            $this->postJson('/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1])->assertOk();
            $orders[] = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json();
        }

        $paid = Order::findOrFail($orders[0]['id']);
        app(\Modules\Order\Services\OrderService::class)->settle($paid, new VerifiedPayment($paid->number, 'local-test-removal', (int) $paid->total));
        Passport::actingAs($admin);
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertNoContent();
        $this->assertDatabaseMissing('cart_items', ['product_id' => $product['id']]);
        $this->assertDatabaseHas('panel_notices', ['user_id' => $buyers[1]->id, 'event' => 'stock.unavailable']);
        $this->assertDatabaseHas('panel_notices', ['user_id' => $buyers[1]->id, 'order_id' => $orders[1]['id'], 'event' => 'order.cancelled']);
        $this->assertDatabaseHas('orders', ['id' => $orders[1]['id'], 'status' => 'cancelled']);
        $this->getJson('/api/v1/orders/'.$paid->id)->assertOk()->assertJsonPath('status', 'paid')
            ->assertJsonPath('lines.0.snapshot.name', 'شلوار آبی')->assertJsonPath('lines.0.snapshot.unit_price', 99000000000);
        $this->get('/api/v1/orders/'.$paid->id.'/invoice.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->getJson('/api/v1/admin/invoices?limit=10')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', $paid->id)->assertJsonPath('per_page', 10);
        $this->getJson('/api/v1/admin/invoices/'.$paid->id)->assertOk()->assertJsonPath('invoice_number', $paid->id)
            ->assertJsonPath('invoice_number_display', '0001');
        $invoiceNumber = '۰۰۰۱';
        $this->getJson('/api/v1/admin/invoices?search='.urlencode($invoiceNumber))->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.invoice_number', $paid->id);
        $this->getJson('/api/v1/admin/invoices?search='.$orders[1]['id'])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_catalog_categories_and_shop_location_validation(): void
    {
        Passport::actingAs($this->user('catalog-manager', 'SuperAdmin'));
        $product = $this->product();
        $category = $product['category_id'][0]['id'];
        $parent = $this->postJson('/api/v1/category', ['name' => 'دستهٔ والد جدید'])->assertCreated()->json('data.id');
        $this->putJson('/api/v1/category/'.$category, ['name' => 'پوشاک جدید', 'parent_id' => $parent])->assertOk();
        $this->getJson('/api/v1/product/'.$product['id'])->assertOk()->assertJsonPath('data.category_id.0.name', 'پوشاک جدید');
        $this->putJson('/api/v1/category/'.$parent, ['parent_id' => $category])->assertUnprocessable()->assertJsonValidationErrors('parent_id');
        $this->post('/api/v1/category', [
            'name' => 'دسته با تصویر حجیم',
            'image' => \Illuminate\Http\UploadedFile::fake()->image('category.png')->size(2049),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->deleteJson('/api/v1/category/'.$category)->assertConflict()->assertJsonPath('message', 'این دسته‌بندی به محصول متصل است. ابتدا دسته‌بندی آن محصول را تغییر دهید.');
        $this->deleteJson('/api/v1/category/'.$parent)->assertOk();
        $this->assertDatabaseHas('categories', ['id' => $category, 'parent_id' => null]);
        $this->getJson('/api/v1/product?search=شلوار&availability=in_stock')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/product?availability=out_of_stock')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/shop/info/locations')->assertOk()->assertJsonPath('country', 'ایران');
        $this->postJson('/api/v1/shop/info', [
            'name' => 'نمونه', 'email' => 'shop@example.test', 'country' => 'ایران', 'province' => 'تهران', 'city' => 'شیراز', 'address' => 'آزمایشی',
        ])->assertUnprocessable()->assertJsonPath('errors.city.0', 'شهر باید از استان انتخاب‌شده باشد.');
    }

    public function test_product_edit_normalizes_integer_prices_and_can_clear_categories(): void
    {
        Passport::actingAs($this->user('price-editor', 'SuperAdmin'));
        $product = $this->product();
        $variant = $product['variants'][0];
        $this->post('/api/v1/product/'.$product['id'], [
            '_method' => 'PUT',
            'name' => 'فقط نام تغییر کرد',
            'category_id' => '[]',
            'variants' => json_encode([[...array_intersect_key($variant, array_flip(['id', 'color_id', 'size_id', 'quantity'])),
                'price' => '۱٬۰۰۰٬۰۰۰٫۰۰']]),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.category_id', []);
        $this->assertDatabaseHas('properties', ['id' => $variant['id'], 'price' => 1000000, 'category_id' => null]);
        $this->putJson('/api/v1/product/'.$product['id'], ['variants' => [[
            'id' => $variant['id'], 'color_id' => $variant['color_id'], 'size_id' => $variant['size_id'], 'price' => '1,000,000.50', 'quantity' => 1,
        ]]])->assertUnprocessable()->assertJsonValidationErrors('variants.0.price');
    }

    public function test_structured_weight_units_and_scheduled_promotions(): void
    {
        Passport::actingAs($this->user('weight-manager', 'SuperAdmin'));
        $this->product();
        $unit = $this->postJson('/api/v1/weight-units', ['name' => 'مثقال', 'kilograms' => '0.004608'])->assertCreated()->json('data.id');
        $weight = $this->postJson('/api/v1/weight', ['weight_unit_id' => $unit, 'unit_amount' => 250])->assertCreated()
            ->assertJsonPath('data.weight_unit_id', $unit)->json('data.id');
        $this->assertDatabaseHas('weights', ['id' => $weight, 'unit_amount' => 250, 'weight_value' => 1.152]);
        $date = now('Asia/Tehran')->addDay()->toDateString();
        $this->putJson('/api/v1/promotion/discount/all/products/price', ['status' => 1, 'type' => 'percentage', 'amount' => 10,
            'start_date' => $date, 'end_date' => $date])->assertOk()->assertJsonPath('status', true)->assertJsonPath('active', false);
        $this->travel(1)->days();
        $this->getJson('/api/v1/promotion/discount/all/products/price')->assertOk()->assertJsonPath('active', true);
        $this->travelBack();

        $campaign = ['status' => 1, 'type' => 'percentage', 'amount' => 10];
        $this->putJson('/api/v1/promotion/discount/all/products/price', $campaign + [
            'start_date' => $date.' 09:30', 'end_date' => $date.' 14:45',
        ])->assertOk()->assertJsonPath('start_datetime_local', $date.' 09:30')
            ->assertJsonPath('end_datetime_local', $date.' 14:45');
        $this->travelTo(\Carbon\CarbonImmutable::parse($date.' 09:30', 'Asia/Tehran')->utc());
        $this->getJson('/api/v1/promotion/discount/all/products/price')->assertOk()->assertJsonPath('active', true);
        $this->travelTo(\Carbon\CarbonImmutable::parse($date.' 14:45', 'Asia/Tehran')->utc());
        $this->getJson('/api/v1/promotion/discount/all/products/price')->assertOk()->assertJsonPath('active', false);
        $this->travelBack();
        $this->putJson('/api/v1/promotion/discount/all/products/price', $campaign + [
            'start_date' => $date.' 14:45', 'end_date' => $date.' 09:30',
        ])->assertUnprocessable()->assertJsonValidationErrors('end_date');
    }

    public function test_product_editor_accepts_weight_amount_without_a_prior_catalog_entry(): void
    {
        $admin = $this->user('weight-owner', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $editor = $this->user('product-editor', 'Employee');
        $editor->givePermissionTo('products.update');
        $unit = DB::table('weight_units')->where('name', 'گرم')->value('id');
        Passport::actingAs($editor);
        $variants = [[
            'price' => 1250000, 'quantity' => 3, 'weight_unit_id' => $unit, 'weight_amount' => '373.5',
        ]];
        $url = '/api/v1/product/'.$product['id'];
        $weight = $this->putJson($url, ['variants' => $variants])->assertOk()->json('data.variants.0.weight_id');
        $this->putJson($url, ['variants' => $variants])->assertOk()->assertJsonPath('data.variants.0.weight_id', $weight);
        $this->assertDatabaseCount('weights', 1);
        $this->assertDatabaseHas('weights', ['id' => $weight, 'unit_amount' => 373.5, 'weight_value' => 0.3735]);
    }

    public function test_admin_reviews_use_product_codes_and_rating_summaries_group_products(): void
    {
        $manager = $this->user('review-owner', 'SuperAdmin');
        Passport::actingAs($manager);
        $product = $this->product();
        DB::table('products')->where('id', $product['id'])->update(['code' => 'TEST-REVIEW']);
        $buyer = $this->user('review-buyer');
        DB::table('comments')->insert([
            ['product_id' => $product['id'], 'user_id' => $buyer->id, 'text' => 'منتشر نشده', 'status' => false],
            ['product_id' => $product['id'], 'user_id' => $buyer->id, 'text' => 'منتشر شده', 'status' => true],
        ]);
        DB::table('rates')->insert([
            ['product_id' => $product['id'], 'user_id' => $buyer->id, 'rating' => 3],
            ['product_id' => $product['id'], 'user_id' => $buyer->id, 'rating' => 5],
            ['product_id' => $product['id'], 'user_id' => $manager->id, 'rating' => 4],
        ]);
        $this->getJson('/api/v1/comment?status=0&product_code=TEST-REVIEW')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product_code', 'TEST-REVIEW');
        $result = $this->getJson('/api/v1/rating/products')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ratings_count', 2)->assertJsonPath('data.0.product_name', 'شلوار آبی')
            ->json('data.0.average_rating');
        $this->assertEquals(4.5, $result);
        $this->getJson('/api/v1/rating/detailes/'.$product['id'])->assertOk()
            ->assertJsonPath('ratings_count', 2)
            ->assertJsonPath('ratings.0.user.id', $manager->id)
            ->assertJsonPath('ratings_page.data.0.user_id', $manager->id)
            ->assertJsonPath('ratings_page.data.1.user_id', $buyer->id)
            ->assertJsonPath('ratings_page.data.1.rating', 5);
    }

    public function test_same_day_orders_are_listed_separately_and_other_orders_can_be_loaded(): void
    {
        $manager = $this->user('order-manager', 'SuperAdmin');
        Passport::actingAs($manager);
        $product = $this->product();
        $buyer = $this->user('repeat-buyer');
        Passport::actingAs($buyer);
        $this->postJson('/api/v1/cart/add/product', ['property_id' => $product['variants'][1]['id'], 'quantity' => 1])->assertOk();
        $first = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json('id');
        $second = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json('id');

        Passport::actingAs($manager);
        $date = now('Asia/Tehran')->toDateString();
        $this->getJson("/api/v1/admin/orders?from=$date&to=$date")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.id', $first);
        $this->getJson('/api/v1/admin/users/'.$buyer->id.'/orders?exclude='.$second)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $first);
    }

    public function test_store_dashboard_groups_payments_by_tehran_day_and_limits_each_section_by_permission(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-06 20:29:00', 'UTC'));
        $manager = $this->user('dashboard-owner', 'SuperAdmin');
        Passport::actingAs($manager);
        $product = $this->product();
        Product::whereKey($product['id'])->update(['status' => true]);

        $customer = $this->user('dashboard-buyer');
        Passport::actingAs($customer);
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->postJson('/api/v1/tickets', ['subject' => 'سفارش', 'body' => 'زمان ارسال؟'])->assertCreated();
        $this->postJson('/api/v1/cart/add/product', ['property_id' => $product['variants'][0]['id'], 'quantity' => 1])->assertOk();
        $order = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json();

        $this->travel(2)->minutes();
        app(\Modules\Order\Services\OrderService::class)->settle(Order::findOrFail($order['id']),
            new VerifiedPayment($order['number'], 'demo-dashboard-payment', $order['total']));
        Passport::actingAs($manager);
        $this->getJson('/api/v1/admin/dashboard?days=14')->assertUnprocessable();
        $this->getJson('/api/v1/admin/dashboard?days=7')->assertOk()
            ->assertJsonPath('period.to', '2026-12-07')->assertJsonCount(7, 'sales.daily')
            ->assertJsonPath('sales.rials', (string) $order['total'])->assertJsonPath('sales.count', 1)
            ->assertJsonPath('sales.daily.5.rials', '0')->assertJsonPath('sales.daily.6.rials', (string) $order['total'])
            ->assertJsonPath('sales.top_products.0.units', 1)->assertJsonPath('orders.counts.paid', 1)
            ->assertJsonPath('orders.recent.0.id', $order['id'])
            ->assertJsonPath('stock.unavailable', 0)->assertJsonPath('support.waiting', 1);

        Passport::actingAs($this->user('dashboard-employee', 'Employee'));
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonMissingPath('sales')
            ->assertJsonPath('support.waiting', 1)->assertJsonPath('orders.counts.paid', 1);

        Passport::actingAs($this->user('dashboard-finance', 'Accountant'));
        $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonMissingPath('support')->assertJsonPath('sales.count', 1);
        $this->travelBack();
    }

    public function test_central_persists_report_and_local_admin_can_change_credentials(): void
    {
        $admin = $this->user('operator', 'SuperAdmin');
        Passport::actingAs($admin);
        $this->patchJson('/api/v1/me/admin-account', ['current_password' => 'ExamplePass123', 'username' => 'renamed'])->assertOk();
        config(['installations.mode' => 'central', 'installations.stores' => ['north' => ['url' => 'https://north.example.test', 'key' => str_repeat('x', 48)]]]);
        Http::fake(['north.example.test/*' => Http::response(['products_count' => 7, 'sales_rials' => '800', 'shop' => ['name' => 'شمال']])]);
        $this->postJson('/api/central/installations/north/refresh')->assertOk();
        $this->getJson('/api/central/installations')->assertOk()->assertJsonPath('data.0.report.products_count', 7);
        $this->assertDatabaseCount('installation_reports', 1);
    }

    public function test_real_two_factor_token_logout_and_rate_limit(): void
    {
        Mail::fake();
        $key = \phpseclib3\Crypt\RSA::createKey(2048);
        config(['passport.private_key' => $key->toString('PKCS8'), 'passport.public_key' => $key->getPublicKey()->toString('PKCS8')]);
        $client = app(\Laravel\Passport\ClientRepository::class)->createPersonalAccessClient(null, 'api-test', 'http://localhost');
        $user = $this->user('secure');
        $user->update(['twofactor' => true]);
        $challenge = $this->postJson('/api/auth/user/login', ['username' => 'secure', 'password' => 'ExamplePass123'])->assertAccepted()->json('challenge_id');
        $code = Mail::sent(LoginMail::class)->first()->content()->with['code'];
        $token = $this->postJson('/api/auth/user/login/verify', ['challenge_id' => $challenge, 'code' => $code])->assertOk()->json('__token__');
        $this->assertNotEmpty($token);
        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('id', $user->id);
        $this->postJson('/api/auth/user/logout')->assertNoContent();
        auth()->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/user/login', ['username' => 'unregistered', 'password' => 'ignored'])->assertUnauthorized();
        }
        $this->postJson('/api/auth/user/login', ['username' => 'unregistered', 'password' => 'ignored'])->assertStatus(429);
    }

    public function test_moderation_and_repeatable_campaign_and_cancel(): void
    {
        Passport::actingAs($this->user('manager', 'SuperAdmin'));
        $p = $this->product();
        $url = '/api/v1/promotion/discount/all/products/price';
        foreach ([10, 15] as $percentage) {
            $this->putJson($url, ['type' => 'percentage', 'amount' => $percentage, 'status' => 1])->assertOk();
        }
        $this->putJson($url, ['status' => 0])->assertOk();
        $this->getJson('/api/v1/product/'.$p['id'])->assertOk()->assertJsonPath('data.variants.0.payable_price', 800000);
        $customer = $this->user('member');
        Passport::actingAs($customer);
        $this->postJson('/api/v1/comment', ['text' => 'نظر', 'product_id' => $p['id']])->assertCreated();
        $id = DB::table('comments')->value('id');
        $this->deleteJson('/api/v1/comment/'.$id)->assertForbidden();
        $this->postJson('/api/v1/cart/add/product', ['property_id' => $p['variants'][0]['id'], 'quantity' => 1])->assertOk();
        $order = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json();
        $this->postJson('/api/v1/orders/'.$order['id'].'/cancel')->assertNoContent();
        $this->getJson('/api/v1/orders/'.$order['id'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->assertDatabaseCount('cart_items', 1);
        $this->postJson('/api/v1/payments/'.$order['number'].'/verify', ['provider_token' => 'unused'])->assertServiceUnavailable();
        Passport::actingAs($this->user('moderator', 'Moderator'));
        $this->putJson('/api/v1/comment/'.$id, ['text' => 'ویرایش', 'status' => 1])->assertOk();
        $this->assertDatabaseHas('comments', ['id' => $id, 'text' => 'ویرایش', 'user_id' => $customer->id]);
        $this->deleteJson('/api/v1/comment/'.$id)->assertOk();
        $this->assertDatabaseMissing('comments', ['id' => $id]);
    }

    public function test_independent_shop_and_central_credential_authority(): void
    {
        $admin = $this->user('local-owner', 'SuperAdmin');
        $employee = $this->user('employee', 'Employee');
        $key = Str::random(64);
        config(['installations.key_hash' => hash('sha256', $key)]);
        $this->withToken($key)->getJson('https://store.test/api/installation/summary')->assertOk()->assertJsonCount(1, 'superadmins');
        $changes = ['username' => 'changed', 'email' => 'new@example.test', 'password' => 'NewPassword2026', 'operator' => 1];
        $this->withToken($key)->patchJson('https://store.test/api/installation/admins/'.$admin->id, $changes)->assertOk();
        $this->assertTrue(Hash::check('NewPassword2026', $admin->fresh()->password));
        $this->withToken($key)->patchJson('https://store.test/api/installation/admins/'.$employee->id, $changes)->assertForbidden();
        $this->assertDatabaseHas('panel_audits', ['actor' => 'central:1', 'target' => (string) $admin->id]);
        $this->withToken(Str::random(64))->getJson('https://store.test/api/installation/summary')->assertForbidden();
    }

    public function test_guest_cart_isolation_and_persistent_customer_cart(): void
    {
        $owner = $this->user('owner', 'SuperAdmin');
        Passport::actingAs($owner);
        $product = $this->product();
        $variant = $product['variants'][0]['id'];
        auth()->forgetGuards();
        $cart = $this->postJson('/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1])->assertOk();
        $cookie = $cart->getCookie('panel_cart', false)->getValue();
        $this->getJson('/api/v1/cart/index')->assertOk()->assertJsonCount(0, 'data');
        $this->call('GET', '/api/v1/cart/index', [], ['panel_cart' => $cookie], [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.items.0.property_id', $variant);
        Passport::actingAs($this->user('cart-user'));
        $this->postJson('/api/v1/cart/create')->assertCreated()->assertJsonPath('data.items', []);
        $this->getJson('/api/v1/cart/index')->assertOk()->assertJsonPath('data.0.items', []);
        Passport::actingAs($owner);
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertNoContent();
        auth()->forgetGuards();
        $this->getJson('/api/v1/cart/index')->assertOk()->assertJsonCount(0, 'data');
        $this->call('GET', '/api/v1/cart/index', [], ['panel_cart' => $cookie], [], ['HTTP_ACCEPT' => 'application/json'])
            ->assertOk()->assertJsonPath('data.0.items', [])
            ->assertJsonPath('data.0.notices.0.message', 'موجودی «شلوار آبی» تمام شد و از سبد خرید حذف شد.');
    }

    public function test_invitation_and_independent_product_permissions(): void
    {
        Mail::fake();
        $admin = $this->user('root', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $staffId = $this->postJson('/api/v1/admin/staff', ['role' => 'Employee', 'username' => 'invited', 'lastname' => 'کارمند',
            'email' => 'invited@example.test', 'mobile' => '09121231234'])->assertCreated()->json('id');
        $this->assertDatabaseHas('account_challenges', ['user_id' => $staffId, 'purpose' => 'invite']);
        $this->putJson("/api/v1/admin/staff/{$staffId}/access", ['role' => 'Employee', 'permissions' => ['products.update']])->assertOk();
        Passport::actingAs(User::findOrFail($staffId));
        $variant = $product['variants'][0];
        $this->putJson('/api/v1/product/'.$product['id'], ['variants' => [[
            'id' => $variant['id'], 'color_id' => $variant['color_id'], 'size_id' => $variant['size_id'], 'price' => 420000, 'quantity' => 0,
        ]]])->assertOk()->assertJsonPath('data.variants.0.id', $variant['id']);
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertForbidden();
        $this->assertDatabaseHas('properties', ['id' => $variant['id'], 'price' => 420000, 'quantity' => 0]);
    }

    public function test_central_forwards_only_selected_new_credentials_to_paired_store(): void
    {
        $operator = $this->user('hq', 'SuperAdmin');
        Passport::actingAs($operator);
        $secret = Str::random(64);
        config(['installations.mode' => 'central', 'installations.stores' => ['a' => ['url' => 'https://shop.example.test', 'key' => $secret]]]);
        Http::fake(['shop.example.test/*' => Http::response(['id' => 9, 'username' => 'owner2'])]);
        $this->patchJson('/api/central/installations/a/admins/9', ['current_password' => 'wrong', 'username' => 'owner2'])->assertForbidden();
        Http::assertNothingSent();
        $this->patchJson('/api/central/installations/a/admins/9', ['current_password' => 'ExamplePass123', 'username' => 'owner2'])
            ->assertOk()->assertJsonPath('username', 'owner2');
        Http::assertSent(fn ($req) => $req->method() === 'PATCH' && $req->url() === 'https://shop.example.test/api/installation/admins/9'
            && $req->hasHeader('Authorization', 'Bearer '.$secret)
            && $req->data() === ['username' => 'owner2', 'operator' => (string) $operator->id]);
    }

    public function test_product_stock_refresh_targets_selected_products_or_all_products(): void
    {
        Passport::actingAs($this->user('stock-owner', 'SuperAdmin'));
        $first = $this->product();
        $second = $this->product();

        Property::whereKey($first['variants'][0]['id'])->update(['quantity' => 0]);
        Property::whereKey($first['variants'][1]['id'])->update(['active' => false]);
        Property::whereKey($second['variants'][0]['id'])->update(['quantity' => 7]);

        $products = app(ProductRepository::class);
        (new RefreshProductStock([$first['id']]))->handle($products);
        $this->assertDatabaseHas('products', ['id' => $first['id'], 'stock_quantity' => 0]);
        $this->assertDatabaseHas('products', ['id' => $second['id'], 'stock_quantity' => 4]);

        (new RefreshProductStock)->handle($products);
        $this->assertDatabaseHas('products', ['id' => $second['id'], 'stock_quantity' => 10]);
        $this->assertNotNull(Product::findOrFail($second['id'])->stock_refreshed_at);
    }
}

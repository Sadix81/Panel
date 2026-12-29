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
use Modules\Payment\Services\VerifiedPaymentFailure;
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
        $this->getJson('/api/v1/admin/reports/sales?status=payment_review')->assertOk()
            ->assertJsonPath('sales_rials', '0')->assertJsonPath('paid_orders', 0)->assertJsonPath('review_orders', 1)
            ->assertJsonPath('by_buyer.total', 1)->assertJsonPath('by_buyer.data.0.id', $buyers[1]->id);
        $this->getJson('/api/v1/admin/payments')->assertOk()->assertJsonPath('paid', 1)
            ->assertJsonPath('review', 1)->assertJsonPath('failed', 0)->assertJsonPath('paid_rials', '720000')
            ->assertJsonPath('review_rials', '720000');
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
        $this->getJson('/api/v1/admin/pending-counts')->assertForbidden();
        $comment = DB::table('comments')->insertGetId(['product_id' => $product['id'], 'user_id' => $customer->id,
            'text' => 'نظر خریدار', 'status' => 0]);
        $this->postJson('/api/v1/favorite', ['product_id' => $product['id']])->assertSuccessful();
        DB::table('rates')->insert(['user_id' => $customer->id, 'product_id' => $product['id'], 'rating' => 4]);
        app(RecalculateRatings::class)->handle();
        $this->assertDatabaseHas('rate_products', ['product_id' => $product['id'], 'totalrating' => '4']);
        $employee = $this->user('staff', 'Employee');
        Passport::actingAs($employee);
        $this->getJson('/api/v1/admin/pending-counts')->assertOk()->assertExactJson(['tickets' => 1, 'comments' => 1]);
        $this->getJson('/api/v1/tickets')->assertOk()->assertJsonPath('data.0.owner_username', 'customer');
        $this->getJson('/api/v1/tickets?status=waiting&limit=10')->assertOk()
            ->assertJsonPath('data.0.answer_status', 'waiting')->assertJsonPath('per_page', 10);
        $this->postJson('/api/v1/tickets', ['subject' => 'موضوع', 'body' => 'متن'])->assertForbidden();
        $this->postJson('/api/v1/tickets/'.$ticket.'/messages', ['body' => 'پاسخ'])->assertNoContent();
        $this->putJson('/api/v1/comment/'.$comment, ['text' => 'نظر خریدار', 'status' => 1])->assertSuccessful();
        $this->getJson('/api/v1/admin/pending-counts')->assertOk()->assertExactJson(['tickets' => 0, 'comments' => 0]);
        $date = now('Asia/Tehran')->toDateString();
        $this->getJson('/api/v1/tickets?status=answered&from='.$date.'&to='.$date)->assertOk()
            ->assertJsonPath('data.0.answer_status', 'answered');
        $this->getJson('/api/v1/tickets/'.$ticket)->assertOk()
            ->assertJsonPath('messages.data.0.author_username', 'customer')
            ->assertJsonPath('messages.data.1.author_username', 'staff')
            ->assertJsonPath('messages.data.1.quoted_body', 'سؤال');
        $this->getJson('/api/v1/admin/favorites')->assertForbidden();
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertForbidden();
        Passport::actingAs($admin);
        $this->getJson('/api/v1/admin/users/'.$customer->id.'/favorites')->assertOk()->assertJsonPath('data.0.product.id', $product['id']);
        Passport::actingAs($customer);
        $this->postJson('/api/v1/tickets/'.$ticket.'/messages', ['body' => 'سؤال تازه دارم'])->assertNoContent();
        $this->getJson('/api/v1/tickets?status=waiting')->assertOk()->assertJsonPath('data.0.answer_status', 'waiting');
        Passport::actingAs($employee);
        $this->getJson('/api/v1/admin/pending-counts')->assertOk()->assertExactJson(['tickets' => 1, 'comments' => 0]);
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
        $this->getJson('/api/v1/admin/reports/sales/'.$buyers[0]->id)->assertOk()
            ->assertJsonPath('orders.data.0.invoice_number_display', '0001');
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
        $gram = DB::table('weight_units')->where('name', 'گرم')->value('id');
        $this->postJson('/api/v1/weight', ['weight_unit_id' => $gram, 'unit_amount' => 250])->assertCreated();
        $this->getJson('/api/v1/weight?weight_unit_id='.$unit.'&limit=10')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.unit_name', 'مثقال');
        $this->getJson('/api/v1/weight?weight_unit_id=999999')->assertUnprocessable();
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

    public function test_weight_form_saves_a_new_unit_and_amount_together_and_updates_only_the_selected_weight(): void
    {
        Passport::actingAs($this->user('weight-owner', 'Admin'));
        $input = ['unit_name' => '  مثقال  ', 'unit_amount' => '2.125'];
        $first = $this->postJson('/api/v1/weight', $input)->assertCreated()
            ->assertJsonPath('data.unit_name', 'مثقال')->assertJsonPath('data.label', '2.125 مثقال')->json('data');
        $this->assertDatabaseHas('weight_units', ['id' => $first['weight_unit_id'], 'name' => 'مثقال', 'kilograms' => null]);
        $this->assertDatabaseHas('weights', ['id' => $first['id'], 'unit_amount' => 2.125, 'weight_value' => null]);
        $this->postJson('/api/v1/weight', $input)->assertCreated()->assertJsonPath('data.id', $first['id']);
        $second = $this->postJson('/api/v1/weight', ['unit_name' => 'مثقال', 'unit_amount' => 4])
            ->assertCreated()->assertJsonPath('data.weight_unit_id', $first['weight_unit_id'])->json('data.id');
        $this->assertDatabaseCount('weights', 2);

        $url = '/api/v1/weight/'.$first['id'];
        $this->putJson($url, ['unit_name' => 'مثقال', 'unit_amount' => 4])->assertConflict();
        $this->assertDatabaseHas('weights', ['id' => $first['id'], 'unit_amount' => 2.125]);
        $updated = $this->putJson($url, ['unit_name' => 'سوت', 'unit_amount' => '0.000123'])->assertOk()
            ->assertJsonPath('data.id', $first['id'])->assertJsonPath('data.unit_name', 'سوت')
            ->assertJsonPath('data.title', '0.000123 سوت')->json('data');
        $this->getJson('/api/v1/weight?weight_unit_id='.$updated['weight_unit_id'])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first['id']);
        $this->getJson('/api/v1/weight/'.$second)->assertOk()->assertJsonPath('data.unit_name', 'مثقال');
        $this->assertDatabaseCount('weights', 2);
        $this->putJson($url, ['unit_name' => 'گرم', 'unit_amount' => '250'])->assertOk();
        $this->assertDatabaseHas('weights', ['id' => $first['id'], 'weight_value' => 0.25, 'unit_amount' => 250]);
        $this->putJson($url, ['weight_unit_id' => $first['weight_unit_id'], 'unit_amount' => '5'])->assertOk()
            ->assertJsonPath('data.title', '5 مثقال');
    }

    public function test_new_weight_unit_is_not_saved_for_invalid_or_unauthorized_requests(): void
    {
        Passport::actingAs($this->user('catalog-owner', 'SuperAdmin'));
        $gram = DB::table('weight_units')->where('name', 'گرم')->value('id');
        $id = $this->postJson('/api/v1/weight', ['weight_unit_id' => $gram, 'unit_amount' => 1])->assertCreated()->json('data.id');
        $pending = ['unit_name' => 'واحد آزمایشی'];
        $this->postJson('/api/v1/weight', $pending)->assertUnprocessable()->assertJsonValidationErrors('unit_amount');
        $this->postJson('/api/v1/weight', ['unit_name' => '  ', 'unit_amount' => 2])->assertUnprocessable()
            ->assertJsonValidationErrors('unit_name');
        $this->putJson('/api/v1/weight/'.$id, $pending + ['unit_amount' => 0])->assertUnprocessable()
            ->assertJsonPath('errors.unit_amount.0', 'مقدار وزن باید بیشتر از صفر باشد.');
        $this->putJson('/api/v1/weight/'.$id, $pending + ['unit_amount' => 2, 'weight_unit_id' => $gram])->assertUnprocessable();
        Passport::actingAs($this->user('stock-only', 'Warehouse'));
        $this->postJson('/api/v1/weight', $pending + ['unit_amount' => 2])->assertForbidden();
        $this->assertDatabaseMissing('weight_units', ['name' => $pending['unit_name']]);
        $this->assertDatabaseHas('weights', ['id' => $id, 'weight_unit_id' => $gram, 'unit_amount' => 1]);
    }

    public function test_inline_product_options_are_reused_and_only_new_categories_get_parents(): void
    {
        Passport::actingAs($this->user('catalog-stock', 'Warehouse'));
        $entry = ['name' => 'شلوار زاپ دار', 'parent_name' => 'پوشاک'];
        $variant = ['color_name' => 'سرمه‌ای', 'size_name' => 'XL', 'material_name' => 'جين',
            'weight_unit_name' => 'مثقال', 'weight_amount' => '12.5', 'price' => '20,000', 'quantity' => 2];
        $payload = ['name' => 'شلوار', 'status' => true, 'new_categories' => [$entry, $entry],
            'variants' => [$variant, ['size_name' => 'L', 'material_name' => 'جین'] + $variant]];
        $product = $this->post('/api/v1/product', [
            'new_categories' => json_encode($payload['new_categories']),
            'variants' => json_encode($payload['variants']),
        ] + $payload, ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(1, 'data.category_id')->json('data');
        $parent = DB::table('categories')->where('name', 'پوشاک')->value('id');
        $this->assertNotNull($parent);
        $this->assertDatabaseHas('categories', ['name' => 'شلوار زاپ دار', 'parent_id' => $parent]);
        $this->assertDatabaseHas('colors', ['name' => 'سرمه‌ای', 'code' => '']);
        $this->assertSame($product['variants'][0]['color_id'], $product['variants'][1]['color_id']);
        $this->assertSame($product['variants'][0]['weight_id'], $product['variants'][1]['weight_id']);
        $url = '/api/v1/product/'.$product['id'];
        $payload['variants'][0]['size_name'] = ' xl ';
        $payload['new_categories'] = [['name' => 'شلوار  زاپ دار', 'parent_name' => 'بی‌استفاده'],
            ['name' => 'رسمی', 'parent_id' => $parent], ['name' => 'مردانه']];
        $this->putJson($url, $payload)->assertOk()->assertJsonCount(3, 'data.category_id')
            ->assertJsonPath('data.variants.0.id', $product['variants'][0]['id']);
        $this->assertDatabaseCount('categories', 4);
        $this->assertDatabaseHas('categories', ['name' => 'رسمی', 'parent_id' => $parent]);
        $this->assertDatabaseHas('categories', ['name' => 'مردانه', 'parent_id' => null]);
        $this->assertDatabaseHas('categories', ['name' => 'شلوار زاپ دار', 'parent_id' => $parent]);
        $this->assertDatabaseCount('materials', 1);
        $this->assertDatabaseCount('colors', 1);
        $this->assertDatabaseCount('weights', 1);
        $this->assertDatabaseCount('sizes', 2);
        $this->putJson($url, ['variants' => [['color_name' => 'سبز', 'color_code' => '#00ff00'] + $variant]])->assertOk();
        $this->assertDatabaseHas('colors', ['name' => 'سبز', 'code' => '#00ff00']);
        $this->putJson($url, ['new_categories' => [['name' => 'اول', 'parent_name' => 'دوم'],
            ['name' => 'دوم', 'parent_name' => 'اول']]])->assertUnprocessable();
        $this->putJson($url, ['new_categories' => [['name' => 'نباید ذخیره شود']], 'variants' => [$variant, $variant]])
            ->assertUnprocessable();
        $this->assertDatabaseCount('categories', 4);
        $this->putJson($url, ['category_id' => [], 'new_categories' => []])->assertOk()->assertJsonCount(0, 'data.category_id');
    }

    public function test_bulk_price_increase_updates_all_active_variants_and_recalculates_discounts_atomically(): void
    {
        $user = $this->user('prices', 'Warehouse');
        Passport::actingAs($user);
        $first = $this->postJson('/api/v1/product', ['name' => 'اول', 'status' => 1, 'variants' => [
            ['size_name' => 'L', 'price' => 10000, 'quantity' => 0, 'amount' => 20, 'type' => 'percentage'],
            ['size_name' => 'XL', 'price' => 20000, 'quantity' => 2, 'amount' => 300, 'type' => 'fixed'],
        ]])->assertCreated()->json('data');
        $second = $this->postJson('/api/v1/product', ['name' => 'دوم', 'status' => 1, 'price' => 40000, 'quantity' => 4])
            ->assertCreated()->json('data');
        $other = $this->postJson('/api/v1/product', ['name' => 'سوم', 'status' => 1, 'price' => 99000000000, 'quantity' => 1])
            ->assertCreated()->json('data');
        $url = '/api/v1/product/increase-prices';
        $data = ['product_ids' => [$first['id'], $second['id'], $second['id']], 'type' => 'percentage', 'amount' => '12.50'];
        $this->postJson($url, $data)->assertOk()->assertExactJson(['products' => 2, 'variants' => 3]);
        $this->getJson('/api/v1/product/'.$first['id'])->assertOk()
            ->assertJsonPath('data.variants.0.payable_price', 9000)->assertJsonPath('data.variants.1.payable_price', 22200);
        $this->assertDatabaseHas('properties', ['product_id' => $second['id'], 'price' => 45000, 'discounted_price' => null]);
        DB::table('promotions')->update(['status' => true, 'type' => 'percentage', 'amount' => 10]);
        $data['amount'] = 750;
        $data['type'] = 'fixed';
        $this->postJson($url, $data)->assertOk();
        $this->getJson('/api/v1/product/'.$first['id'])->assertOk()->assertJsonPath('data.variants.0.payable_price', 10800);
        $this->assertDatabaseHas('properties', ['product_id' => $first['id'], 'price' => 12000, 'discounted_price' => 9600]);
        $this->postJson($url, ['amount' => '0.1'] + $data)->assertUnprocessable();
        $this->postJson($url, ['amount' => -1] + $data)->assertUnprocessable();
        $this->postJson($url, ['product_ids' => []] + $data)->assertUnprocessable();
        $this->postJson($url, ['product_ids' => [$first['id'], 9999]] + $data)->assertUnprocessable();
        $this->postJson($url, ['product_ids' => [$first['id'], $other['id']]] + $data)->assertUnprocessable();
        $this->assertDatabaseHas('properties', ['product_id' => $first['id'], 'price' => 12000, 'quantity' => 0]);
        $this->assertDatabaseHas('properties', ['product_id' => $other['id'], 'price' => 99000000000]);
        $this->getJson('/api/v1/admin/pending-counts')->assertForbidden();
        Passport::actingAs($this->user('no-prices', 'Accountant'));
        $this->postJson($url, $data)->assertForbidden();
    }

    public function test_price_increase_rolls_back_earlier_batches_and_leaves_retired_variants_untouched(): void
    {
        Passport::actingAs($this->user('bulk-admin', 'Admin'));
        $product = Product::create(['name' => 'آزمون گروهی', 'status' => true]);
        $base = ['product_id' => $product->id, 'price' => 10000, 'quantity' => 2];
        DB::table('properties')->insert(array_fill(0, 250, $base));
        $last = Property::create(['price' => 99000000000] + $base);
        $previous = Property::create(['active' => false] + $base);
        $input = ['product_ids' => [$product->id], 'type' => 'fixed', 'amount' => 700];
        $this->postJson('/api/v1/product/increase-prices', $input)->assertUnprocessable();
        $this->assertSame(250, $product->properties()->where('price', 10000)->count());
        $last->update(['price' => 10000]);
        $this->postJson('/api/v1/product/increase-prices', $input)->assertOk()->assertJsonPath('variants', 251);
        $this->assertSame(251, $product->properties()->where('price', 10700)->count());
        $this->assertEquals(10000, $previous->fresh()->price);
    }

    public function test_product_editor_accepts_weight_amount_without_a_prior_catalog_entry(): void
    {
        $admin = $this->user('weight-owner', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $editor = $this->user('product-editor', 'Warehouse');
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
            ->assertJsonPath('support.waiting', 1)->assertJsonMissingPath('orders')->assertJsonMissingPath('stock');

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
        Passport::actingAs($this->user('moderator', 'Employee'));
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

    public function test_daily_order_document_uses_customer_and_tehran_day(): void
    {
        Passport::actingAs($admin = $this->user('daily-invoice-admin', 'SuperAdmin'));
        $buyer = $this->user('daily-invoice-buyer');
        $make = fn ($user, $date, $status, $number = null) => DB::table('orders')->insertGetId([
            'user_id' => $user->id, 'number' => Str::uuid(), 'request_key' => Str::uuid(),
            'status' => $status, 'buyer' => '{}', 'seller' => '{}', 'invoice_number' => $number,
            'paid_at' => $number ? $date : null, 'created_at' => $date, 'subtotal' => 100,
            'total' => 100, 'item_discount' => 0, 'coupon_discount' => 0,
        ]);
        $first = $make($buyer, '2026-04-04 20:30:01', 'paid', 1);
        $second = $make($buyer, '2026-04-05 13:15:00', 'paid', 2);
        $pending = $make($buyer, '2026-04-05 14:15:00', 'pending');
        $make($buyer, '2026-04-04 20:29:59', 'paid', 3);
        $make($admin, '2026-04-05 13:15:00', 'paid', 4);
        $url = '/api/v1/admin/orders/'.$first;
        $this->getJson($url.'/day')->assertOk()->assertJsonCount(3, 'orders')->assertJsonPath('paid_total', '200')
            ->assertJsonPath('orders.0.id', $pending)->assertJsonPath('orders.1.id', $second)
            ->assertJsonPath('orders.2.invoice_number_display', '0001');
        $pdf = $this->get($url.'/day-invoices.pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        Passport::actingAs($buyer);
        $this->getJson($url.'/day')->assertForbidden();
    }

    public function test_favorite_preserves_the_selected_variant(): void
    {
        Passport::actingAs($this->user('favorite-catalog-admin', 'Admin'));
        $product = $this->product();
        $id = $product['id'];
        Passport::actingAs($this->user('favorite-variant-buyer'));
        foreach ([$product['variants'][0]['id'], $product['variants'][1]['id'], $product['variants'][0]['id']] as $variant) {
            $this->postJson('/api/v1/favorite', ['product_id' => $id, 'property_id' => $variant])->assertCreated();
        }
        $this->postJson('/api/v1/favorite', ['product_id' => $id, 'property_id' => 99999])->assertJsonValidationErrors('property_id');
        $this->getJson('/api/v1/favorite?include_product=1')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.variant.size', 'XL')->assertJsonPath('data.1.variant.size', 'L');
        $selection = '/api/v1/favorite/selection?products[]='.$id;
        $saved = $this->getJson($selection)->assertOk()->assertJsonCount(2)->json();
        $this->deleteJson('/api/v1/favorite/'.$saved[0]['id'])->assertSuccessful();
        $this->getJson($selection)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $saved[1]['id']);
        Passport::actingAs($this->user('another-favorite-buyer'));
        $this->getJson($selection)->assertOk()->assertJsonCount(0);
        $this->deleteJson('/api/v1/favorite/'.$saved[1]['id'])->assertForbidden();
    }

    public function test_storefront_review_validates_rating_and_queues_comment_for_moderation(): void
    {
        Passport::actingAs($this->user('reviews-admin', 'Admin'));
        $product = $this->product();
        $id = $product['id'];
        Passport::actingAs($customer = $this->user('review-author'));
        $data = ['product_id' => $id, 'text' => 'دوخت مناسبی دارد.'];
        $this->postJson('/api/v1/comment/review', $data + ['rating' => 6])->assertJsonValidationErrors('rating');
        $this->assertDatabaseCount('comments', 0);
        $this->postJson('/api/v1/comment/review', $data + ['rating' => 4])->assertCreated();
        $this->assertDatabaseHas('rates', ['user_id' => $customer->id, 'product_id' => $id, 'rating' => 4]);
        $this->assertDatabaseHas('comments', $data + ['user_id' => $customer->id, 'status' => 0]);
        $this->getJson('/api/v1/storefront/products/'.$id)->assertOk()->assertJsonCount(0, 'comments');
    }

    public function test_catalog_brands_discounted_filter_and_disabled_picker(): void
    {
        $brands = '/api/v1/admin/brands';
        $offers = '/api/v1/admin/showcase';
        Passport::actingAs($this->user('brand-admin', 'Admin'));
        $a = $this->postJson($brands, ['name' => 'آبان'])->assertCreated()->json('id');
        $b = $this->postJson($brands, ['name' => 'سها'])->assertCreated()->json('id');
        $this->postJson($brands, ['name' => 'سها'])->assertUnprocessable();
        $this->putJson($brands.'/'.$a, ['name' => 'پایا'])->assertOk();
        $product = $this->product();
        $id = $product['id'];
        $this->putJson('/api/v1/product/'.$id, ['brand_ids' => [$a, $b]])->assertOk()->assertJsonCount(2, 'data.brands');
        $this->deleteJson($brands.'/'.$a)->assertUnprocessable();
        $this->getJson('/api/v1/storefront/products/'.$id)->assertOk()->assertJsonCount(2, 'brands');
        $this->putJson('/api/v1/product/'.$id, ['brand_ids' => [$a], 'new_brands' => ['پایا', 'راد', ' راد ']])
            ->assertOk()->assertJsonCount(2, 'data.brands');
        $this->assertDatabaseCount('brands', 3);
        $this->getJson('/api/v1/storefront/home')->assertOk()->assertJsonCount(2, 'new.0.variants')
            ->assertJsonPath('new.0.selected_id', $product['variants'][0]['id']);
        $this->putJson('/api/v1/product/'.$id, ['brand_ids' => [], 'status' => 0])->assertOk()->assertJsonCount(0, 'data.brands');
        $this->deleteJson($brands.'/'.$a)->assertOk();
        $this->postJson('/api/v1/product', ['name' => 'بدون تخفیف', 'status' => 1,
            'variants' => [['price' => 3000, 'quantity' => 1]]])->assertCreated();
        $this->getJson('/api/v1/product?is_sale=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $id);
        $this->getJson($offers.'/products?section=offers')->assertOk()->assertJsonPath('data.0.available', false)
            ->assertJsonPath('data.0.reason', 'محصول غیرفعال است.');
        $this->getJson('/api/v1/storefront/products?sale=1')->assertOk()->assertJsonPath('products.total', 0);
        $this->putJson($offers.'/offers', ['product_ids' => [$id], 'start_local' => now('Asia/Tehran')->format('Y-m-d H:i'),
            'deadline_local' => now('Asia/Tehran')->addDay()->format('Y-m-d H:i')])->assertJsonValidationErrors('product_ids');
        DB::table('colors')->insert(['name' => 'بی‌کد', 'code' => '']);
        $this->getJson('/api/v1/admin/pending-counts')->assertOk()->assertJsonPath('colors', 1);
        Passport::actingAs($this->user('brand-support', 'Employee'));
        $this->getJson($brands)->assertForbidden();
    }

    public function test_showcase_selection_discounts_visibility_and_footer_permissions(): void
    {
        $api = '/api/v1/admin/showcase';
        $home = '/api/v1/storefront/home';
        Passport::actingAs($this->user('showcase-warehouse', 'Warehouse'));
        $this->getJson($api)->assertForbidden();
        $this->putJson($api.'/footer', [])->assertForbidden();
        Passport::actingAs($this->user('showcase-owner', 'Admin'));
        $product = $this->product();
        $other = $this->postJson('/api/v1/product', ['name' => 'ساده', 'status' => 1,
            'variants' => [['price' => 2000, 'quantity' => 3]]])->assertCreated()->json('data.id');
        $id = $product['id'];
        $this->getJson($api.'/products?section=offers')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($api.'/products?section=bestsellers&q='.urlencode('ساده'))->assertOk()->assertJsonPath('data.0.id', $other);
        $deadline = now('Asia/Tehran')->addHours(2)->format('Y-m-d H:i');
        $this->putJson($api.'/offers', ['product_ids' => [$other], 'deadline_local' => $deadline])->assertUnprocessable();
        $this->putJson($api.'/offers', ['product_ids' => [$id]])->assertUnprocessable();
        $this->putJson($api.'/offers', ['product_ids' => [$id], 'deadline_local' => '2020-01-01 10:00'])->assertUnprocessable();
        $start = now('Asia/Tehran')->addMinutes(15)->format('Y-m-d H:i');
        $this->putJson($api.'/offers', ['product_ids' => [$id], 'start_local' => now('Asia/Tehran')->subDay()->format('Y-m-d H:i'),
            'deadline_local' => $deadline])->assertJsonValidationErrors('start_local');
        $this->putJson($api.'/offers', ['product_ids' => [$id], 'start_local' => $deadline,
            'deadline_local' => $start])->assertJsonValidationErrors('deadline_local');
        $this->putJson($api.'/offers', ['product_ids' => [$id], 'start_local' => $start, 'deadline_local' => $deadline])->assertOk();
        $this->getJson($home)->assertOk()->assertJsonCount(0, 'offers');
        $this->travel(16)->minutes();
        $this->putJson($api.'/latest', ['product_ids' => [$other, $other]])->assertUnprocessable();
        $this->putJson($api.'/latest', ['product_ids' => range(1, 11)])->assertJsonValidationErrors('product_ids');
        $this->putJson($api.'/latest', ['product_ids' => [$id]])->assertOk();
        $this->putJson($api.'/bestsellers', ['product_ids' => [$other]])->assertOk();
        $this->putJson($api.'/footer', ['instagram' => 'https://instagram.com.example.org/shop'])->assertUnprocessable();
        $this->putJson($api.'/footer', ['telegram' => 'https://t.me/shop', 'password' => 'hidden'])->assertOk();
        $this->getJson($api)->assertOk()->assertJsonPath('deadline_local', $deadline)->assertJsonPath('offers.0.id', $id);
        $this->getJson($home)->assertOk()->assertJsonPath('new.0.id', $id)->assertJsonPath('new.1.id', $other)
            ->assertJsonPath('offers.0.price', 800000)->assertJsonPath('bestsellers.0.id', $other)
            ->assertJsonPath('footer.telegram', 'https://t.me/shop')->assertJsonMissingPath('footer.password');
        $this->getJson('/api/v1/storefront/products?section=offers')->assertOk()->assertJsonPath('products.total', 1);
        $this->travel(3)->hours();
        $this->getJson($home)->assertOk()->assertJsonCount(0, 'offers')->assertJsonPath('sale.0.price', 800000);
        $this->travelBack();
        $buyer = $this->user('showcase-favorites');
        $favorite = \Modules\Favorite\Models\Favorite::create(['product_id' => $id, 'user_id' => $buyer->id]);
        Passport::actingAs($buyer);
        $this->getJson('/api/v1/favorite?include_product=1')->assertOk()->assertJsonCount(1, 'data');
        Property::where('product_id', $id)->update(['quantity' => 0]);
        $this->getJson('/api/v1/favorite?include_product=1')->assertOk()->assertJsonCount(0, 'data');
        $this->assertModelExists($favorite);
        Passport::actingAs($this->user('clear-showcase', 'Admin'));
        $this->getJson($home)->assertOk()->assertJsonCount(0, 'offers')->assertJsonCount(1, 'new');
        $this->getJson('/api/v1/storefront/products')->assertOk()->assertJsonPath('products.total', 1);
        $this->putJson($api.'/offers', ['product_ids' => []])->assertOk();
    }

    public function test_showcase_ranks_paid_units_by_window_and_combines_manual_choices(): void
    {
        Passport::actingAs($admin = $this->user('sales-window-owner', 'SuperAdmin'));
        $api = '/api/v1/admin/showcase';
        $home = '/api/v1/storefront/home';
        $first = $this->product()['id'];
        $child = DB::table('categories')->value('id');
        $parent = DB::table('categories')->insertGetId(['name' => 'والد']);
        DB::table('categories')->where('id', $child)->update(['parent_id' => $parent]);
        Product::find($first)->categories()->attach($parent);
        $second = $this->postJson('/api/v1/product', ['name' => 'پیراهن', 'status' => 1,
            'variants' => [['price' => 3000, 'quantity' => 5]]])->assertCreated()->json('data.id');
        foreach ([[$first, 2, 10, 'paid'], [$second, 5, 65, 'paid'], [$first, 6, 96, 'paid'],
            [$second, 20, 1, 'cancelled'], [$second, 10, 2, 'pending']] as [$id, $quantity, $days, $status]) {
            $order = DB::table('orders')->insertGetId(['user_id' => $admin->id, 'number' => Str::uuid(),
                'request_key' => Str::uuid(), 'status' => $status, 'buyer' => '{}', 'seller' => '{}',
                'paid_at' => now()->subDays($days), 'subtotal' => 500, 'total' => 500, 'item_discount' => 0, 'coupon_discount' => 0]);
            DB::table('order_lines')->insert(['order_id' => $order, 'product_id' => $id,
                'property_id' => Product::find($id)->properties()->first()->id, 'quantity' => $quantity, 'snapshot' => '{}']);
        }
        $this->getJson($api.'/products?section=bestsellers&days=30')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sold_quantity', 2);
        $this->getJson($api.'/products?section=bestsellers&days=90')->assertOk()
            ->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.sold_quantity', 5);
        $this->getJson($api.'/products?section=categories&days=30')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.sold_quantity', 2);
        $this->putJson($api.'/categories', ['category_ids' => [$parent], 'fill_days' => 30])->assertOk();
        $this->putJson($api.'/bestsellers', ['product_ids' => [$first], 'fill_days' => 90])->assertOk();
        $this->getJson($home)->assertOk()->assertJsonCount(2, 'top_categories')->assertJsonPath('top_categories.0.id', $parent)
            ->assertJsonCount(2, 'bestsellers')->assertJsonPath('bestsellers.0.id', $first)->assertJsonPath('bestsellers.1.id', $second);
        $this->getJson('/api/v1/storefront/products?section=bestsellers')->assertOk()->assertJsonPath('products.total', 2);
        $this->putJson($api.'/bestsellers', ['product_ids' => [$second], 'fill_days' => 30])->assertOk();
        $this->getJson($home)->assertOk()->assertJsonCount(2, 'bestsellers')->assertJsonPath('bestsellers.0.id', $second);
        $this->getJson($api)->assertOk()->assertJsonPath('categories.0.id', $parent)->assertJsonPath('bestsellers_days', 30);
        $this->getJson('/api/v1/storefront/products?q='.urlencode('والد'))->assertOk()->assertJsonPath('products.total', 1);
    }

    public function test_storefront_blog_drafts_preview_limit_and_slider_upload(): void
    {
        Passport::actingAs($this->user('blog-editor', 'Admin'));
        $image = fn () => UploadedFile::fake()->createWithContent('demo.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII='));
        $input = ['title' => 'انتخاب پوشاک', 'body' => str_repeat('ر', 100), 'published' => false];
        $admin = '/api/v1/admin/blog';
        $this->postJson($admin, $input)->assertJsonValidationErrors('image');
        $id = $this->postJson($admin, [...$input, 'image' => $image()])->assertCreated()->json('id');
        $this->getJson('/api/v1/storefront/blog/'.$id)->assertNotFound();
        $this->putJson($admin.'/'.$id, [...$input, 'published' => true, 'topic' => 'پوشاک'])->assertOk();
        $this->getJson('/api/v1/storefront/blog?q='.urlencode('انتخاب').'&topic='.urlencode('پوشاک').'&sort=old')
            ->assertOk()->assertJsonPath('topics.0.topic', 'پوشاک')->assertJsonPath('total', 1);
        $this->getJson('/api/v1/storefront/blog?q=absent')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/v1/storefront/blog')->assertOk()->assertJsonPath('data.0.excerpt', str_repeat('ر', 75));
        $this->getJson('/api/v1/storefront/home')->assertOk()->assertJsonPath('posts.0.id', $id);
        $this->getJson('/api/v1/storefront/blog/'.$id)->assertOk()->assertJsonPath('body', $input['body']);
        $this->getJson('/api/v1/storefront/blog?sort=popular')->assertOk()->assertJsonPath('data.0.views', 1);
        $this->putJson($admin.'/'.$id, ['title' => 'متن قالب‌دار', 'published' => true,
            'body_html' => '<p onclick="ignore()"><strong>لباس</strong><span style="font-size:24px;position:fixed"> نو</span><script>ignore()</script></p>',
        ])->assertOk();
        $this->getJson('/api/v1/storefront/blog/'.$id)->assertOk()
            ->assertJsonPath('body_html', '<p><strong>لباس</strong><span style="font-size:24px"> نو</span></p>')
            ->assertJsonPath('body', 'لباس نو');
        $this->deleteJson($admin.'/'.$id)->assertOk();
        $this->getJson('/api/v1/storefront/blog/'.$id)->assertNotFound();
        $selected = $this->postJson('/api/v1/slider/homepage', ['positions' => [null, null, null, null],
            'photos' => [0 => $image(), 3 => $image()]])->assertOk()->assertJsonCount(2, 'selected')->json('selected');
        try {
            $this->getJson('/api/v1/storefront/home')->assertOk()->assertJsonPath('slides.1.id', $selected[1]);
            $this->postJson('/api/v1/slider/homepage', ['positions' => [$selected[1], null, null, null]])
                ->assertOk()->assertJsonCount(1, 'selected');
        } finally {
            foreach (DB::table('sliders')->whereIn('id', $selected)->pluck('slider_image_url') as $path) {
                File::delete(public_path($path));
            }
        }
    }

    public function test_storefront_mobile_signup_and_recovery_with_fake_sms(): void
    {
        $api = '/api/v1/storefront/auth/';
        $input = ['name' => 'خریدار نمونه', 'mobile' => '09123450093', 'password' => 'ExamplePass123',
            'password_confirmation' => 'ExamplePass123'];
        $sms = new class extends \Modules\Auth\Services\CustomerSms
        {
            public string $code;
            public bool $enabled = false;

            public function available(): bool
            {
                return $this->enabled;
            }

            public function send(string $mobile, string $code): void
            {
                $this->code = $code;
            }
        };
        $this->app->instance(\Modules\Auth\Services\CustomerSms::class, $sms);
        $this->postJson($api.'register', [...$input, 'password_confirmation' => 'other'])->assertUnprocessable();
        $this->postJson($api.'register', $input)->assertJsonValidationErrors('mobile');
        $this->postJson($api.'forgot', ['identifier' => $input['mobile']])->assertJsonValidationErrors('mobile');
        $this->assertDatabaseMissing('users', ['mobile' => $input['mobile']]);
        $sms->enabled = true;
        $this->mock(\Laravel\Passport\PersonalAccessTokenFactory::class)
            ->shouldReceive('make')->andReturn((object) ['accessToken' => 'test-only']);
        $id = $this->postJson($api.'register', $input)->assertAccepted()->json('challenge_id');
        $this->assertDatabaseMissing('users', ['mobile' => $input['mobile']]);
        $this->postJson($api.'confirm', ['challenge_id' => $id, 'code' => $sms->code])->assertCreated();
        $this->assertDatabaseHas('users', ['mobile' => $input['mobile'], 'email' => null]);
        $this->travel(61)->seconds();
        $this->postJson($api.'login', ['identifier' => $input['mobile'], 'password' => $input['password']])->assertOk();
        $id = $this->postJson($api.'forgot', ['identifier' => $input['mobile']])->assertAccepted()->json('challenge_id');
        $grant = $this->postJson('/api/v1/password/verify/code', ['challenge_id' => $id, 'code' => $sms->code])->assertOk()->json();
        $this->patchJson('/api/v1/change/forgot/password', [...$grant, 'password' => 'NewExample123',
            'confirmpassword' => 'NewExample123'])->assertNoContent();
        $this->assertTrue(Hash::check('NewExample123', User::where('mobile', $input['mobile'])->first()->password));
    }

    public function test_storefront_local_customer_signup_email_reset_and_admin_exclusion(): void
    {
        Mail::fake();
        $this->app->instance('env', 'local');
        $this->mock(\Laravel\Passport\PersonalAccessTokenFactory::class)
            ->shouldReceive('make')->andReturn((object) ['accessToken' => 'test-only']);
        $api = '/api/v1/storefront/auth/';
        $input = ['name' => 'آزمایشی', 'mobile' => '09123450094', 'email' => 'local@example.test',
            'password' => 'ExamplePass123', 'password_confirmation' => 'ExamplePass123'];
        $this->postJson($api.'register', $input)->assertCreated()->assertJsonPath('__token__', 'test-only');
        $this->postJson($api.'forgot', ['identifier' => $input['email']])->assertAccepted();
        Mail::assertSent(ForgotPasswordMail::class);
        $user = $this->user('not-customer', 'Admin');
        $this->postJson($api.'login', ['identifier' => $user->email, 'password' => 'ExamplePass123'])->assertUnauthorized();
        $this->app->instance('env', 'testing');
        $this->postJson($api.'login', ['identifier' => $input['mobile'], 'password' => 'ExamplePass123'])->assertUnauthorized();
    }

    public function test_storefront_catalog_homepage_and_pending_checkout(): void
    {
        Passport::actingAs($this->user('storefront-owner', 'SuperAdmin'));
        $product = $this->product();
        $sliders = [];
        for ($position = 0; $position < 5; $position++) {
            $sliders[] = DB::table('sliders')->insertGetId(['slider_image_url' => 'headers/sample-'.$position.'.webp',
                'slider_image_size' => 100, 'slider_image_type' => 'webp']);
        }
        $this->putJson('/api/v1/slider/homepage', ['slider_ids' => $sliders])->assertUnprocessable();
        $this->putJson('/api/v1/slider/homepage', ['slider_ids' => [$sliders[4], $sliders[0]]])->assertOk();
        $this->getJson('/api/v1/slider/homepage')->assertOk()->assertJsonPath('selected', [$sliders[4], $sliders[0]]);
        auth()->forgetGuards();

        $this->getJson('/api/v1/storefront/home')->assertOk()->assertJsonPath('slides.0.id', $sliders[4])
            ->assertJsonPath('slides.1.id', $sliders[0])->assertJsonPath('sale.0.price', 800000);
        $this->getJson('/api/v1/storefront/products?sale=1&size=L')->assertOk()->assertJsonPath('products.data.0.id', $product['id']);
        $this->getJson('/api/v1/storefront/products?sale=1&size=XL')->assertOk()->assertJsonPath('products.total', 0);
        $this->getJson('/api/v1/storefront/products/'.$product['id'])->assertOk()
            ->assertJsonPath('variants.0.price', 800000)->assertJsonPath('variants.1.price', 99000000000);
        $variant = $product['variants'][1]['id'];
        $cart = $this->postJson('/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1])->assertOk();
        $cookie = $cart->getCookie('panel_cart', false)->getValue();
        $this->call('POST', '/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1, 'increment' => '1'],
            ['panel_cart' => $cookie], [], ['HTTP_ACCEPT' => 'application/json'])->assertOk()->assertJsonPath('data.items.0.quantity', 2);

        Passport::actingAs($buyer = $this->user('storefront-buyer'));
        $this->call('POST', '/api/v1/cart/merge', [], ['panel_cart' => $cookie], [], ['HTTP_ACCEPT' => 'application/json'])->assertNoContent();
        $this->getJson('/api/v1/cart/index')->assertOk()->assertJsonPath('data.0.items.0.quantity', 2);
        $delivery = ['province' => 'تهران', 'city' => 'تهران', 'address' => 'نشانی تحویل', 'codepost' => '1234567890', 'mobile' => '09123456789'];
        $payload = ['request_key' => (string) Str::uuid(), 'delivery' => $delivery];
        $this->postJson('/api/v1/orders', [...$payload, 'delivery' => [...$delivery, 'city' => 'تبریز']])->assertUnprocessable();
        $this->postJson('/api/v1/orders', $payload)->assertCreated()->assertJsonPath('status', 'pending')->assertJsonPath('buyer.address', 'نشانی تحویل');
        $this->assertDatabaseHas('orders', ['user_id' => $buyer->id, 'status' => 'pending', 'invoice_number' => null]);
        $this->assertSame(3, (int) Property::find($variant)->quantity);
    }

    public function test_invitation_and_fixed_warehouse_permissions(): void
    {
        Mail::fake();
        $admin = $this->user('root', 'SuperAdmin');
        Passport::actingAs($admin);
        $product = $this->product();
        $staffId = $this->postJson('/api/v1/admin/staff', ['role' => 'Employee', 'username' => 'invited', 'lastname' => 'کارمند',
            'email' => 'invited@example.test', 'mobile' => '09121231234'])->assertCreated()->json('id');
        $this->assertDatabaseHas('account_challenges', ['user_id' => $staffId, 'purpose' => 'invite']);
        $this->putJson("/api/v1/admin/staff/{$staffId}/access", ['role' => 'Employee', 'permissions' => ['products.update']])->assertUnprocessable();
        $this->putJson("/api/v1/admin/staff/{$staffId}/access", ['role' => 'Warehouse'])->assertOk();
        Passport::actingAs(User::findOrFail($staffId));
        $variant = $product['variants'][0];
        $this->putJson('/api/v1/product/'.$product['id'], ['variants' => [[
            'id' => $variant['id'], 'color_id' => $variant['color_id'], 'size_id' => $variant['size_id'], 'price' => 420000, 'quantity' => 0,
        ]]])->assertOk()->assertJsonPath('data.variants.0.id', $variant['id']);
        $this->assertDatabaseHas('properties', ['id' => $variant['id'], 'price' => 420000, 'quantity' => 0]);
        $this->getJson('/api/v1/product-options')->assertOk();
        $this->getJson('/api/v1/product/'.$product['id'])->assertOk();
        $this->deleteJson('/api/v1/product/'.$product['id'])->assertSuccessful();
        foreach (['rating/products', 'weight', 'faq', 'admin/orders', 'admin/payments', 'admin/staff', 'admin/reports/sales'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertForbidden();
        }
    }

    public function test_admin_manages_only_non_manager_staff_and_cannot_delegate_extra_permissions(): void
    {
        $owner = $this->user('role-owner', 'SuperAdmin');
        $admin = $this->user('role-admin', 'Admin');
        $customer = $this->user('role-customer');
        $fields = ['username' => 'new-manager', 'lastname' => 'مدیر', 'mobile' => '09122000000',
            'email' => 'manager@example.test', 'password' => 'StrongAccount123'];
        Passport::actingAs($owner);
        $this->getJson('/api/v1/admin/roles')->assertOk()->assertJsonCount(4)
            ->assertJsonStructure(['*' => ['name', 'label', 'description']]);
        $other = $this->postJson('/api/v1/admin/staff', ['role' => 'Admin'] + $fields)->assertCreated()->json('id');
        Passport::actingAs($admin);
        $this->getJson('/api/v1/admin/roles')->assertOk()->assertJsonCount(3)->assertJsonMissing(['name' => 'Admin']);
        $fields = ['username' => 'new-worker', 'mobile' => '09122000001', 'email' => 'new-worker@example.test'] + $fields;
        foreach (['Admin', 'SuperAdmin'] as $role) {
            $this->postJson('/api/v1/admin/staff', ['role' => $role] + $fields)->assertUnprocessable();
        }
        foreach ([$owner->id, $admin->id, $other, $customer->id] as $id) {
            $this->putJson("/api/v1/admin/staff/{$id}/access", ['role' => 'Employee'])->assertForbidden();
            $this->postJson("/api/v1/admin/staff/{$id}/invite")->assertForbidden();
        }
        $id = $this->postJson('/api/v1/admin/staff', ['role' => 'Employee'] + $fields)->assertCreated()->json('id');
        $this->putJson("/api/v1/admin/staff/{$id}/access", ['role' => 'Admin'])->assertUnprocessable();
        $this->putJson("/api/v1/admin/staff/{$id}/access", ['role' => 'Accountant', 'permissions' => ['staff.manage']])->assertUnprocessable();
        $this->putJson("/api/v1/admin/staff/{$id}/access", ['role' => 'Accountant'])->assertOk();
        $this->assertSame(['Accountant'], User::findOrFail($id)->getRoleNames()->all());
        $this->assertFalse(User::findOrFail($id)->can('tickets.reply'));
        $this->getJson('/api/v1/slider')->assertOk();
        $this->getJson('/api/v1/admin/buyers')->assertOk();
    }

    public function test_support_can_manage_faq_without_being_granted_other_store_sections(): void
    {
        $staff = $this->user('agent', 'Employee');
        $staff->givePermissionTo('staff.manage');
        $staff->roles->first()->givePermissionTo('orders.view');
        $this->seed(PermissionDatabaseSeeder::class);
        Passport::actingAs($staff->fresh());
        $this->getJson('/api/v1/me')->assertOk()->assertJsonCount(5, 'permissions');
        $data = ['question' => 'زمان ارسال؟', 'answer' => 'فردا'];
        $this->postJson('/api/v1/faq', $data)->assertCreated();
        $id = $this->getJson('/api/v1/faq?limit=10')->assertOk()->json('data.0.id');
        $this->putJson('/api/v1/faq/'.$id, ['answer' => 'امروز'] + $data)->assertOk();
        $this->deleteJson('/api/v1/faq/'.$id)->assertOk();
        foreach (['admin/staff', 'admin/orders', 'admin/invoices', 'admin/buyers', 'admin/reports/sales',
            'admin/payments', 'product', 'slider', 'rating/products', 'weight', 'discount', 'admin/audit'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertForbidden();
        }
        $this->postJson('/api/v1/slider', [])->assertForbidden();
    }

    public function test_accounting_filters_and_verified_failed_retry_do_not_turn_into_extra_sales(): void
    {
        Passport::actingAs($this->user('stock', 'Warehouse'));
        $variant = $this->product()['variants'][0]['id'];
        $buyer = $this->user('paying-customer');
        Passport::actingAs($buyer);
        $this->postJson('/api/v1/cart/add/product', ['property_id' => $variant, 'quantity' => 1])->assertOk();
        $this->assertDatabaseCount('orders', 0);
        $cancelled = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json('id');
        $this->postJson("/api/v1/orders/{$cancelled}/cancel")->assertNoContent();
        $order = $this->postJson('/api/v1/orders', ['request_key' => (string) Str::uuid()])->assertCreated()->json();
        $this->app->bind(PaymentVerifier::class, fn () => new class implements PaymentVerifier
        {
            public function verify(Order $order, string $providerToken): VerifiedPayment|VerifiedPaymentFailure
            {
                return $providerToken === 'declined'
                    ? new VerifiedPaymentFailure($order->number, 'attempt-A', $order->total)
                    : new VerifiedPayment($order->number, 'attempt-B', $order->total);
            }
        });
        $url = '/api/v1/payments/'.$order['number'].'/verify';
        foreach ([1, 2] as $try) {
            $this->postJson($url, ['provider_token' => 'declined'])->assertStatus(402)
                ->assertJsonPath('payment_outcome', 'failed')->assertJsonPath('status', 'pending')->assertJsonPath('invoice_number', null);
        }
        $this->assertDatabaseCount('payment_receipts', 1);
        $this->assertDatabaseHas('properties', ['id' => $variant, 'quantity' => 1]);
        $this->assertDatabaseCount('cart_items', 1);
        Passport::actingAs($this->user('accounting', 'Accountant'));
        foreach (['pending', 'cancelled'] as $status) {
            $this->getJson('/api/v1/admin/reports/sales?status='.$status)->assertOk()
                ->assertJsonPath($status.'_orders', 1)->assertJsonPath('by_buyer.total', 1)->assertJsonPath('sales_rials', '0');
            $this->getJson('/api/v1/admin/reports/sales/'.$buyer->id.'?status='.$status)->assertOk()
                ->assertJsonPath('orders.total', 1)->assertJsonPath('orders.data.0.status', $status);
        }
        $this->postJson('/api/v1/orders/'.$order['id'].'/cancel')->assertForbidden();
        foreach (['product', 'admin/staff', 'admin/buyers', 'admin/favorites', 'faq', 'shop/info/index'] as $path) {
            $this->getJson('/api/v1/'.$path)->assertForbidden();
        }
        $this->postJson($url, ['provider_token' => 'approved'])->assertOk();
        $this->getJson('/api/v1/admin/payments')->assertOk()->assertJsonPath('paid', 1)->assertJsonPath('failed', 1)
            ->assertJsonPath('review', 0)->assertJsonPath('paid_rials', '800000')->assertJsonPath('payments.total', 2);
        $this->getJson('/api/v1/admin/payments?status=failed&search=attempt-A')->assertOk()
            ->assertJsonPath('paid_rials', '0')->assertJsonPath('failed_rials', '800000')->assertJsonPath('payments.total', 1)
            ->assertJsonPath('payments.data.0.order_status', 'paid')->assertJsonPath('payments.data.0.username', $buyer->username);
        $date = now('Asia/Tehran')->toDateString();
        $this->getJson('/api/v1/admin/reports/sales?status=paid&from='.$date.'&to='.$date)->assertOk()
            ->assertJsonPath('sales_rials', '800000')->assertJsonPath('cancelled_orders', 0)
            ->assertJsonPath('by_buyer.data.0.paid_orders', 1);
        $this->getJson('/api/v1/admin/reports/sales?from='.now('Asia/Tehran')->addDay()->toDateString())->assertOk()
            ->assertJsonPath('by_buyer.total', 0)->assertJsonPath('sales_rials', '0');
        $this->getJson('/api/v1/admin/reports/sales?status=failed')->assertUnprocessable();
        $this->getJson('/api/v1/admin/payments?status=cancelled')->assertUnprocessable();
        $this->getJson('/api/v1/admin/invoices')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/admin/orders')->assertOk()->assertJsonPath('total', 2);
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

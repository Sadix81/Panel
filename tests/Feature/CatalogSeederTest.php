<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Modules\Auth\Database\Seeders\AuthDatabaseSeeder;
use Modules\Product\Models\Product;
use Tests\TestCase;

class CatalogSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_seeding_creates_a_catalog_and_preserves_existing_changes(): void
    {
        config(['installations.mode' => 'store', 'panel.commerce' => true, 'panel.demo_admin_email' => 'store-admin@example.test']);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->hasRole('SuperAdmin', 'api'));
        $this->assertSame('store-admin@example.test', $admin->email);
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('@Dmin123', $admin->password));

        $product = Product::where('code', 'DEMO-JEANS')->firstOrFail();
        $this->assertEqualsCanonicalizing(['شلوار', 'شلوار جذب و راسته'], $product->categories()->pluck('name')->all());
        $this->assertSame(12, $product->stock_quantity);
        $this->assertSame(
            [4_800_000, 5_100_000],
            $product->properties()->orderBy('price')->pluck('price')->map(fn ($price) => (int) $price)->all(),
        );

        $admin->update(['password' => 'NewLocalPassword123']);
        $variant = $product->properties()->orderBy('price')->firstOrFail();
        $variant->update(['quantity' => 3]);

        $this->seed(DatabaseSeeder::class);

        foreach (['colors' => 15, 'materials' => 10, 'weights' => 3, 'sizes' => 7, 'categories' => 57, 'discounts' => 3] as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }

        $this->assertDatabaseCount('users', 41);
        $this->assertDatabaseCount('products', 75);
        $this->assertSame(5, Product::where('code', 'like', 'STYLE-SHOE-%')->count());
        $this->assertSame(21, Product::where('code', 'like', 'STYLE-%')
            ->whereHas('properties', fn ($query) => $query->whereColumn('discounted_price', '<', 'price'))->count());
        foreach (['40', '41', '42', '43'] as $size) {
            $this->assertDatabaseHas('sizes', ['title' => $size]);
        }
        $covers = Product::pluck('thumbnail');
        $gallery = DB::table('images')->pluck('image_url');
        $this->assertCount(75, $covers->filter());
        $categoryPhotos = DB::table('categories')->pluck('image');
        $this->assertCount(57, $categoryPhotos->filter());
        $paths = $covers->concat($gallery)->concat($categoryPhotos)->unique();
        $this->assertCount(36, $paths);
        $this->assertCount(15, $gallery);
        $this->assertSame(0, DB::table('images')->join('products', 'products.id', '=', 'images.product_id')
            ->whereColumn('products.thumbnail', 'images.image_url')->count());
        $this->assertSame('images/demo/fashion/pants-1.jpg', $product->refresh()->thumbnail);
        $this->assertSame(35, Product::where('code', 'like', 'STYLE-%')->whereHas('categories.parent.parent')->count());
        $this->assertTrue(\Modules\Category\Models\Category::where('name', 'شلوار جذب و راسته')->sole()
            ->products()->whereKey($product->id)->exists());
        foreach ($paths as $path) {
            $this->assertFileExists(public_path($path));
        }
        $this->assertDatabaseCount('properties', 300);
        $this->assertDatabaseCount('favorites', 20);
        $this->assertDatabaseCount('comments', 10);
        $this->assertDatabaseCount('tickets', 5);
        $this->assertDatabaseCount('payment_receipts', 420);
        $this->assertSame(420, DB::table('orders')->where('status', 'paid')->distinct()->count('invoice_number'));
        $paidByBuyer = DB::table('orders')->where('status', 'paid')->selectRaw('COUNT(*) as purchases, COUNT(DISTINCT date(paid_at)) as days')
            ->groupBy('user_id')->get();
        $this->assertCount(40, $paidByBuyer);
        $this->assertSame(1, $paidByBuyer->min('purchases'));
        $this->assertSame(20, $paidByBuyer->max('purchases'));
        $this->assertGreaterThan(1, $paidByBuyer->max('days'));
        $this->assertDatabaseHas('orders', ['status' => 'pending']);
        $this->assertDatabaseHas('orders', ['status' => 'cancelled']);
        $this->assertTrue(Hash::check('NewLocalPassword123', $admin->refresh()->password));
        $this->assertSame(3, (int) $variant->refresh()->quantity);

        $customer = User::where('username', 'demo-buyer-40')->firstOrFail();
        $prior = getenv('LOCAL_CUSTOMER_MOBILE');
        try {
            putenv('LOCAL_CUSTOMER_MOBILE='.$customer->mobile);
            $this->seed(\Modules\Auth\Database\Seeders\LocalCustomerScenarioSeeder::class);
            $this->seed(\Modules\Auth\Database\Seeders\LocalCustomerScenarioSeeder::class);
        } finally {
            putenv($prior === false ? 'LOCAL_CUSTOMER_MOBILE' : 'LOCAL_CUSTOMER_MOBILE='.$prior);
        }
        $tickets = DB::table('tickets')->where('user_id', $customer->id)->pluck('id');
        $this->assertCount(4, $tickets);
        $this->assertSame(11, DB::table('ticket_messages')->whereIn('ticket_id', $tickets)->count());
        $this->assertSame(7, DB::table('ticket_messages')->whereIn('ticket_id', $tickets)->whereNotNull('reply_to')->count());
        $this->assertSame(3, DB::table('favorites')->where('user_id', $customer->id)->count());
        $this->assertSame(3, \Modules\Cart\Models\Cart::where('user_id', $customer->id)->sole()->cartItems()->count());
        $this->assertSame(420, DB::table('orders')->where('status', 'paid')->count());
    }

    public function test_production_seeding_creates_permissions_without_demo_data(): void
    {
        $this->app->instance('env', 'production');

        (new DatabaseSeeder)->setContainer($this->app)->__invoke();
        (new AuthDatabaseSeeder)->setContainer($this->app)->__invoke();

        $this->assertDatabaseHas('roles', ['name' => 'SuperAdmin', 'guard_name' => 'api']);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('products', 0);
    }
}

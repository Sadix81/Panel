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
        config(['installations.mode' => 'store', 'panel.commerce' => true]);
        $this->seed(DatabaseSeeder::class);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->assertTrue($admin->hasRole('SuperAdmin', 'api'));
        $this->assertNotNull($admin->email_verified_at);
        $this->assertTrue(Hash::check('@Dmin123', $admin->password));

        $product = Product::where('code', 'DEMO-JEANS')->firstOrFail();
        $this->assertSame('شلوار', $product->categories()->sole()->name);
        $this->assertSame(12, $product->stock_quantity);
        $this->assertSame(
            [4_800_000, 5_100_000],
            $product->properties()->orderBy('price')->pluck('price')->map(fn ($price) => (int) $price)->all(),
        );

        $admin->update(['password' => 'NewLocalPassword123']);
        $variant = $product->properties()->orderBy('price')->firstOrFail();
        $variant->update(['quantity' => 3]);

        $this->seed(DatabaseSeeder::class);

        foreach (['colors', 'materials', 'weights', 'sizes', 'categories', 'discounts'] as $table) {
            $this->assertDatabaseCount($table, 3);
        }

        $this->assertDatabaseCount('users', 41);
        $this->assertDatabaseCount('products', 40);
        $this->assertDatabaseCount('properties', 80);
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

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Database\Seeders\AuthDatabaseSeeder;
use Modules\Auth\Database\Seeders\DemoBuyerSeeder;
use Modules\Category\Database\Seeders\CategoryDatabaseSeeder;
use Modules\Color\Database\Seeders\ColorDatabaseSeeder;
use Modules\Comment\Database\Seeders\CommentDatabaseSeeder;
use Modules\Discount\Database\Seeders\DiscountDatabaseSeeder;
use Modules\Favorite\Database\Seeders\FavoriteDatabaseSeeder;
use Modules\Material\Database\Seeders\MaterialDatabaseSeeder;
use Modules\Order\Database\Seeders\OrderDatabaseSeeder;
use Modules\Order\Database\Seeders\DemoOrderHistorySeeder;
use Modules\Payment\Database\Seeders\PaymentDatabaseSeeder;
use Modules\Permission\Database\Seeders\PermissionDatabaseSeeder;
use Modules\Product\Database\Seeders\ProductDatabaseSeeder;
use Modules\Rating\Database\Seeders\RatingDatabaseSeeder;
use Modules\Shop\Database\Seeders\ShopDatabaseSeeder;
use Modules\Size\Database\Seeders\SizeDatabaseSeeder;
use Modules\Ticket\Database\Seeders\TicketDatabaseSeeder;
use Modules\Weight\Database\Seeders\WeightDatabaseSeeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionDatabaseSeeder::class);

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $this->call(AuthDatabaseSeeder::class);

        if (config('installations.mode') === 'store' && config('panel.commerce')) {
            $this->call([
                ColorDatabaseSeeder::class,
                MaterialDatabaseSeeder::class,
                WeightDatabaseSeeder::class,
                SizeDatabaseSeeder::class,
                CategoryDatabaseSeeder::class,
                ProductDatabaseSeeder::class,
                \Modules\Product\Database\Seeders\MatchDemoCatalogPhotosSeeder::class,
                DemoBuyerSeeder::class,
                ShopDatabaseSeeder::class,
                FavoriteDatabaseSeeder::class,
                CommentDatabaseSeeder::class,
                TicketDatabaseSeeder::class,
                RatingDatabaseSeeder::class,
                DiscountDatabaseSeeder::class,
                OrderDatabaseSeeder::class,
                PaymentDatabaseSeeder::class,
                DemoOrderHistorySeeder::class,
                \Modules\Product\Database\Seeders\FashionCatalogSeeder::class,
                \Modules\Category\Database\Seeders\FashionTreeSeeder::class,
            ]);
        }
    }
}

<?php

namespace Modules\Category\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Category\Models\Category;

class CategoryDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $clothing = Category::firstOrCreate(['name' => 'پوشاک', 'parent_id' => null]);

        foreach (['شلوار', 'تی‌شرت'] as $name) {
            Category::firstOrCreate(['name' => $name, 'parent_id' => $clothing->id]);
        }
    }
}

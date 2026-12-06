<?php

namespace Modules\Material\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Material\Models\Material;

class MaterialDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['پنبه', 'جین', 'کتان'] as $title) {
            Material::firstOrCreate(['title' => $title]);
        }
    }
}

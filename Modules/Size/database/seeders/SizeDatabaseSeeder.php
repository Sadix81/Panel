<?php

namespace Modules\Size\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Size\Models\Size;

class SizeDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['M', 'L', 'XL'] as $title) {
            Size::firstOrCreate(['title' => $title]);
        }
    }
}

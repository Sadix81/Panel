<?php

namespace Modules\Color\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Color\Models\Color;

class ColorDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $colors = [
            'blue' => '#0000FF',
            'black' => '#000000',
            'white' => '#FFFFFF',
        ];

        foreach ($colors as $name => $code) {
            Color::firstOrCreate(['name' => $name], ['code' => $code]);
        }
    }
}

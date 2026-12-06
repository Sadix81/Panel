<?php

namespace Modules\Weight\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Weight\Models\Weight;
use Modules\Weight\Models\WeightUnit;

class WeightDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $unit = WeightUnit::where('name', 'گرم')->sole();
        foreach (['۲۵۰ گرم' => 250, '۵۰۰ گرم' => 500, '۷۵۰ گرم' => 750] as $title => $amount) {
            Weight::firstOrCreate(['title' => $title], [
                'weight_unit_id' => $unit->id, 'unit_amount' => $amount, 'weight_value' => $amount / 1000,
            ]);
        }
    }
}

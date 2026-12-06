<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('weight_units', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->decimal('kilograms', 16, 9)->nullable();
        });
        $units = [
            'kg' => ['کیلوگرم', 1], 'g' => ['گرم', 0.001], 'mg' => ['میلی‌گرم', 0.000001],
            'ton' => ['تن', 1000], 'lb' => ['پوند', 0.453592], 'oz' => ['اونس', 0.0283495],
        ];
        foreach ($units as &$unit) {
            $unit[] = DB::table('weight_units')->insertGetId(['name' => $unit[0], 'kilograms' => $unit[1]]);
        }
        unset($unit);

        Schema::table('weights', function (Blueprint $table) {
            $table->foreignId('weight_unit_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('unit_amount', 16, 6)->nullable();
            $table->decimal('weight_value', 22, 9)->nullable()->change();
        });
        DB::table('weights')->orderBy('id')->chunkById(250, function ($weights) use ($units) {
            foreach ($weights as $weight) {
                $symbol = strtolower(trim($weight->title));
                $wholeUnit = isset($units[$symbol]);
                $unit = $units[$wholeUnit ? $symbol : 'kg'];
                $amount = $wholeUnit ? 1 : $weight->weight_value;
                $title = strtr($weight->title, array_combine(preg_split('//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY), str_split('0123456789')));
                if (preg_match('/^(\d+(?:\.\d+)?)\s*(گرم|کیلوگرم)$/u', $title, $match)) {
                    $unit = $units[$match[2] === 'گرم' ? 'g' : 'kg'];
                    $amount = $match[1];
                }
                DB::table('weights')->where('id', $weight->id)->update([
                    'weight_unit_id' => $unit[2], 'unit_amount' => $amount,
                    'weight_value' => (float) $amount * $unit[1],
                ]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('weights', function (Blueprint $table) {
            $table->dropConstrainedForeignId('weight_unit_id');
            $table->dropColumn('unit_amount');
        });
        Schema::dropIfExists('weight_units');
    }
};

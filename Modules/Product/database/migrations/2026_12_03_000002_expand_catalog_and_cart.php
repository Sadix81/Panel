<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shops')) {
            Schema::table('shops', fn (Blueprint $t) => $t->string('telephone', 32)->nullable()->change());
        }
        if (! Schema::hasTable('properties')) {
            return;
        }
        Schema::table('properties', function (Blueprint $t) {
            $t->boolean('active')->default(true);
            $t->decimal('price', 16, 2)->change();
            $t->decimal('amount', 16, 2)->nullable()->change();
        });
        Schema::table('carts', function (Blueprint $t) {
            foreach (['total_price', 'discounted_price', 'final_price'] as $field) {
                $t->decimal($field, 22, 2)->default(0)->nullable()->change();
            }
        });
        Schema::table('discounts', function (Blueprint $t) {
            $t->decimal('amount', 16, 2)->change();
            $t->decimal('minimum_purchase', 16, 2)->nullable()->change();
        });
        Schema::table('promotions', fn (Blueprint $t) => $t->decimal('amount', 16, 2)->default(0)->nullable()->change());
        if (! DB::table('promotions')->exists()) {
            DB::table('promotions')->insert(['status' => false]);
        }
        // Old campaigns physically overwrote prices. Recover the stored base once.
        if (DB::table('promotions')->where('status', true)->exists()) {
            DB::table('properties')->whereNotNull('previous_discounted_price')->update([
                'type' => DB::raw('previous_discount_type'), 'amount' => DB::raw('previous_discount_amount'),
                'discounted_price' => DB::raw('CASE WHEN previous_discount_type IS NULL THEN NULL ELSE previous_discounted_price END'),
            ]);
        }
    }

    public function down(): void
    {
        // Keep widened money columns to preserve large existing prices.
        Schema::table('properties', fn (Blueprint $t) => $t->dropColumn('active'));
    }
};

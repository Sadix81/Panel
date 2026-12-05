<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('carts')) {
            Schema::table('carts', fn (Blueprint $t) => $t->foreignId('coupon_id')->nullable()->constrained('discounts')->nullOnDelete());
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('carts')) {
            Schema::table('carts', fn (Blueprint $t) => $t->dropConstrainedForeignId('coupon_id'));
        }
    }
};

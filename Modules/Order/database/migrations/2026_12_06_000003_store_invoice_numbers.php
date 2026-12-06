<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('invoice_number')->nullable()->unique();
        });

        DB::table('orders')->where('status', 'paid')->update(['invoice_number' => DB::raw('id')]);

        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('last_number');
        });

        DB::table('invoice_sequences')->insert([
            'id' => 1,
            'last_number' => DB::table('orders')->max('invoice_number') ?? 0,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_sequences');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn('invoice_number');
        });
    }
};

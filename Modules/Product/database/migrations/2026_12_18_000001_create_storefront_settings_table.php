<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_settings', function (Blueprint $table) {
            $table->id();
            $table->json('latest')->nullable();
            $table->json('bestsellers')->nullable();
            $table->json('offers')->nullable();
            $table->unsignedBigInteger('deadline')->nullable();
            $table->json('footer')->nullable();
        });

        DB::table('storefront_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_settings');
    }
};

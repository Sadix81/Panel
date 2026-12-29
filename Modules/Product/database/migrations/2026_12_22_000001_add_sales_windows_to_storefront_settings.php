<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table) {
            $table->json('categories')->nullable();
            $table->unsignedTinyInteger('categories_days')->default(30);
            $table->unsignedTinyInteger('bestsellers_days')->default(30);
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table) {
            $table->dropColumn(['categories', 'categories_days', 'bestsellers_days']);
        });
    }
};

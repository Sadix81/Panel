<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('brand_product', function (Blueprint $table) {
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['product_id', 'brand_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_product');
        Schema::dropIfExists('brands');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sliders', fn (Blueprint $table) => $table->unsignedTinyInteger('homepage_position')->nullable()->unique());

        foreach (DB::table('sliders')->whereNotNull('slider_image_url')->orderBy('id')->limit(4)->pluck('id') as $index => $id) {
            DB::table('sliders')->where('id', $id)->update(['homepage_position' => $index + 1]);
        }
    }

    public function down(): void
    {
        Schema::table('sliders', function (Blueprint $table) {
            $table->dropUnique(['homepage_position']);
            $table->dropColumn('homepage_position');
        });
    }
};

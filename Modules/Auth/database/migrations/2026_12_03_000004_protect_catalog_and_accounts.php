<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('users')->select('username')->groupBy('username')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Resolve duplicate usernames before applying the unique username index.');
        }
        Schema::table('users', fn (Blueprint $t) => $t->unique('username'));
        if (Schema::hasTable('products')) {
            Schema::table('products', fn (Blueprint $t) => $t->softDeletes());
        }
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropUnique(['username']));
        if (Schema::hasTable('products')) {
            Schema::table('products', fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            // Legacy and staff accounts keep NULL, even when they share an office phone.
            $table->boolean('mobile_signup')->nullable();
            $table->timestamp('mobile_verified_at')->nullable();
            $table->unique(['mobile', 'mobile_signup']);
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->exists()) {
            throw new RuntimeException('پیش از بازگشت، ایمیل حساب‌های بدون ایمیل را تکمیل کنید.');
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mobile', 'mobile_signup']);
            $table->dropColumn(['mobile_signup', 'mobile_verified_at']);
            $table->string('email')->nullable(false)->change();
        });
    }
};

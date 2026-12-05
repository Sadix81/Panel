<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->uuid('number')->unique();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->uuid('request_key');
            $t->unique(['user_id', 'request_key']);
            $t->string('status')->index();
            foreach (['subtotal', 'item_discount', 'coupon_discount', 'total'] as $column) {
                $t->unsignedBigInteger($column);
            }
            $t->unsignedBigInteger('coupon_id')->nullable();
            $t->json('buyer');
            $t->json('seller');
            $t->json('coupon')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('product_id')->index();
            $t->unsignedBigInteger('property_id')->index();
            $t->unsignedInteger('quantity');
            $t->json('snapshot');
        });
        Schema::create('payment_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained();
            $t->string('reference', 150)->unique();
            $t->unsignedBigInteger('amount');
            $t->string('outcome');
            $t->timestamps();
        });
        Schema::create('panel_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('audience')->index();
            $t->string('event');
            $t->unsignedBigInteger('order_id')->nullable();
            $t->json('details');
            $t->timestamps();
        });
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('subject');
            $t->timestamps();
        });
        Schema::create('ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained();
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('panel_audits', function (Blueprint $t) {
            $t->id();
            $t->string('actor');
            $t->string('action');
            $t->string('target');
            $t->timestamps();
        });
        Schema::create('installation_reports', function (Blueprint $t) {
            $t->string('installation')->primary();
            $t->json('report');
            $t->timestamp('synced_at');
        });
    }

    public function down(): void
    {
        foreach (['installation_reports', 'panel_audits', 'ticket_messages', 'tickets', 'panel_notices', 'payment_receipts', 'order_lines', 'orders'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

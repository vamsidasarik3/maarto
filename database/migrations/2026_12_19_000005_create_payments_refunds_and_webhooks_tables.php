<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('payment_gateway', 40)->default('razorpay');
                $table->string('gateway_order_id', 120)->nullable()->unique();
                $table->string('gateway_payment_id', 120)->nullable()->unique();
                $table->decimal('amount', 10, 2);
                $table->unsignedBigInteger('amount_paise')->default(0);
                $table->decimal('refunded_amount', 10, 2)->default(0);
                $table->string('currency', 10)->default('INR');
                $table->string('payment_method', 40)->nullable();
                $table->string('status', 40)->default('created')->index();
                $table->boolean('signature_verified')->default(false);
                $table->string('failure_reason', 500)->nullable();
                $table->timestamp('paid_at')->nullable();
                $table->timestamp('reconciled_at')->nullable();
                $table->timestamps();

                $table->index(['order_id', 'status']);
            });
        }

        if (! Schema::hasTable('payment_refunds')) {
            Schema::create('payment_refunds', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->string('gateway_refund_id', 120)->nullable()->unique();
                $table->decimal('amount', 10, 2);
                $table->decimal('wallet_restored', 10, 2)->default(0);
                $table->string('reason', 255)->nullable();
                $table->string('status', 40)->default('pending')->index();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_webhook_logs')) {
            Schema::create('payment_webhook_logs', function (Blueprint $table) {
                $table->id();
                $table->string('payment_gateway', 40)->default('razorpay');
                $table->string('event_id', 120)->unique();
                $table->string('event_type', 80)->index();
                $table->string('gateway_order_id', 120)->nullable()->index();
                $table->string('gateway_payment_id', 120)->nullable()->index();
                $table->boolean('signature_verified')->default(false);
                $table->string('status', 30)->default('received')->index();
                $table->json('payload')->nullable();
                $table->string('error_message', 500)->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');
        Schema::dropIfExists('payment_refunds');
        Schema::dropIfExists('payments');
    }
};

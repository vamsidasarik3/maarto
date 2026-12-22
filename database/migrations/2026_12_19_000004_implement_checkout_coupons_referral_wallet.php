<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            if (! Schema::hasColumn('coupons', 'min_order_amount')) {
                $table->decimal('min_order_amount', 10, 2)->default(0)->after('value');
            }
            if (! Schema::hasColumn('coupons', 'max_discount_amount')) {
                $table->decimal('max_discount_amount', 10, 2)->nullable()->after('min_order_amount');
            }
            if (! Schema::hasColumn('coupons', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('coupons', 'usage_limit')) {
                $table->unsignedInteger('usage_limit')->nullable()->after('expires_at');
            }
            if (! Schema::hasColumn('coupons', 'per_user_limit')) {
                $table->unsignedInteger('per_user_limit')->nullable()->after('usage_limit');
            }
            if (! Schema::hasColumn('coupons', 'applicable_category_ids')) {
                $table->json('applicable_category_ids')->nullable()->after('per_user_limit');
            }
            if (! Schema::hasColumn('coupons', 'applicable_product_ids')) {
                $table->json('applicable_product_ids')->nullable()->after('applicable_category_ids');
            }
        });

        if (! Schema::hasTable('coupon_usages')) {
            Schema::create('coupon_usages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('coupon_id')->constrained('coupons')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
                $table->decimal('discount_amount', 10, 2)->default(0);
                $table->timestamps();

                $table->index(['coupon_id', 'user_id']);
            });
        }

        Schema::table('carts', function (Blueprint $table) {
            if (! Schema::hasColumn('carts', 'apply_wallet')) {
                $table->boolean('apply_wallet')->default(false)->after('coupon_code');
            }
            if (! Schema::hasColumn('carts', 'apply_referral')) {
                $table->boolean('apply_referral')->default(false)->after('apply_wallet');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'referral_discount')) {
                $table->decimal('referral_discount', 10, 2)->default(0)->after('discount_amount');
            }
            if (! Schema::hasColumn('orders', 'wallet_applied')) {
                $table->decimal('wallet_applied', 10, 2)->default(0)->after('other_charges');
            }
            if (! Schema::hasColumn('orders', 'payable_amount')) {
                $table->decimal('payable_amount', 10, 2)->default(0)->after('total_amount');
            }
            if (! Schema::hasColumn('orders', 'payment_method')) {
                $table->string('payment_method', 30)->default('cod')->after('payable_amount');
            }
            if (! Schema::hasColumn('orders', 'wallet_status')) {
                $table->string('wallet_status', 30)->default('none')->after('payment_status');
            }
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('wallet_transactions', 'order_id')) {
                $table->foreignId('order_id')->nullable()->after('user_id')->constrained('orders')->nullOnDelete();
            }
        });

        Schema::table('referrals', function (Blueprint $table) {
            if (! Schema::hasColumn('referrals', 'checkout_reward_used_at')) {
                $table->timestamp('checkout_reward_used_at')->nullable()->after('credited_at');
            }
            if (! Schema::hasColumn('referrals', 'checkout_order_id')) {
                $table->foreignId('checkout_order_id')->nullable()->after('checkout_reward_used_at')->constrained('orders')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupon_usages');
    }
};

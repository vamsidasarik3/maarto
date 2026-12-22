<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table) {
            if (! Schema::hasColumn('carts', 'status')) {
                $table->string('status', 30)->default('active')->index()->after('session_id');
            }
            if (! Schema::hasColumn('carts', 'coupon_code')) {
                $table->string('coupon_code', 50)->nullable()->after('status');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'coupon_code')) {
                $table->string('coupon_code', 50)->nullable()->after('address_snapshot');
            }
            if (! Schema::hasColumn('orders', 'discount_amount')) {
                $table->decimal('discount_amount', 10, 2)->default(0)->after('subtotal');
            }
            if (! Schema::hasColumn('orders', 'delivery_charge')) {
                $table->decimal('delivery_charge', 10, 2)->default(0)->after('tax_amount');
            }
            if (! Schema::hasColumn('orders', 'other_charges')) {
                $table->decimal('other_charges', 10, 2)->default(0)->after('delivery_charge');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $cols = array_filter(['coupon_code', 'discount_amount', 'delivery_charge', 'other_charges'], fn ($c) => Schema::hasColumn('orders', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('carts', function (Blueprint $table) {
            $cols = array_filter(['status', 'coupon_code'], fn ($c) => Schema::hasColumn('carts', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};

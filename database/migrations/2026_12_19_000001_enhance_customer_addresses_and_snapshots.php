<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_addresses', function (Blueprint $table) {
            if (! Schema::hasColumn('customer_addresses', 'landmark')) {
                $table->string('landmark', 255)->nullable()->after('address_line_2');
            }
            if (! Schema::hasColumn('customer_addresses', 'locality')) {
                $table->string('locality', 120)->nullable()->after('landmark');
            }
        });

        Schema::table('service_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('service_bookings', 'address_snapshot')) {
                $table->json('address_snapshot')->nullable()->after('address_id');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'address_snapshot')) {
                $table->json('address_snapshot')->nullable()->after('address_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'address_snapshot')) {
                $table->dropColumn('address_snapshot');
            }
        });

        Schema::table('service_bookings', function (Blueprint $table) {
            if (Schema::hasColumn('service_bookings', 'address_snapshot')) {
                $table->dropColumn('address_snapshot');
            }
        });

        Schema::table('customer_addresses', function (Blueprint $table) {
            $cols = array_filter(['landmark', 'locality'], fn ($col) => Schema::hasColumn('customer_addresses', $col));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('service_bookings', 'pin_verified_at')) {
                $table->timestamp('pin_verified_at')->nullable()->after('verification_pin');
            }
            if (! Schema::hasColumn('service_bookings', 'extra_parts')) {
                $table->json('extra_parts')->nullable()->after('selected_addons');
            }
            if (! Schema::hasColumn('service_bookings', 'extra_parts_total')) {
                $table->decimal('extra_parts_total', 10, 2)->default(0)->after('extra_parts');
            }
            if (! Schema::hasColumn('service_bookings', 'extra_parts_status')) {
                $table->string('extra_parts_status', 20)->default('none')->after('extra_parts_total');
            }
            if (! Schema::hasColumn('service_bookings', 'extra_parts_approved_at')) {
                $table->timestamp('extra_parts_approved_at')->nullable()->after('extra_parts_status');
            }
            if (! Schema::hasColumn('service_bookings', 'payment_method')) {
                $table->string('payment_method', 30)->nullable()->after('payment_status');
            }
            if (! Schema::hasColumn('service_bookings', 'payment_collected_amount')) {
                $table->decimal('payment_collected_amount', 10, 2)->default(0)->after('payment_method');
            }
            if (! Schema::hasColumn('service_bookings', 'payment_collected_at')) {
                $table->timestamp('payment_collected_at')->nullable()->after('payment_collected_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            $cols = [
                'pin_verified_at',
                'extra_parts',
                'extra_parts_total',
                'extra_parts_status',
                'extra_parts_approved_at',
                'payment_method',
                'payment_collected_amount',
                'payment_collected_at',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('service_bookings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

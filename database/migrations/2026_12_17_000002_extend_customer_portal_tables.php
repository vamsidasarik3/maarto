<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'referral_code')) {
                $table->string('referral_code', 24)->nullable()->unique()->after('default_city');
            }
            if (! Schema::hasColumn('users', 'date_of_birth')) {
                $table->date('date_of_birth')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'gender')) {
                $table->string('gender', 20)->nullable()->after('date_of_birth');
            }
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable()->after('onboarding_completed_at');
            }
        });

        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'tracking_number')) {
                $table->string('tracking_number', 80)->nullable()->after('status');
            }
            if (! Schema::hasColumn('orders', 'shipping_carrier')) {
                $table->string('shipping_carrier', 80)->nullable()->after('tracking_number');
            }
            if (! Schema::hasColumn('orders', 'delivered_at')) {
                $table->timestamp('delivered_at')->nullable()->after('shipping_carrier');
            }
        });

        if (! Schema::hasTable('order_items')) {
            Schema::create('order_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
                $table->string('product_title', 200);
                $table->string('product_image', 255)->nullable();
                $table->string('variant', 120)->nullable();
                $table->unsignedInteger('quantity')->default(1);
                $table->decimal('unit_price', 10, 2);
                $table->decimal('line_total', 10, 2);
                $table->timestamps();
            });
        }

        Schema::table('service_bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('service_bookings', 'payment_status')) {
                $table->string('payment_status', 30)->default('pending')->after('total_amount');
            }
            if (! Schema::hasColumn('service_bookings', 'technician_name')) {
                $table->string('technician_name', 120)->nullable()->after('status');
            }
            if (! Schema::hasColumn('service_bookings', 'technician_phone')) {
                $table->string('technician_phone', 30)->nullable()->after('technician_name');
            }
            if (! Schema::hasColumn('service_bookings', 'verification_pin')) {
                $table->string('verification_pin', 10)->nullable()->after('technician_phone');
            }
        });

        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'event_type')) {
                $table->string('event_type', 80)->nullable()->after('title');
            }
            if (! Schema::hasColumn('events', 'location')) {
                $table->string('location', 255)->nullable()->after('event_date');
            }
            if (! Schema::hasColumn('events', 'selected_performers')) {
                $table->json('selected_performers')->nullable()->after('location');
            }
            if (! Schema::hasColumn('events', 'budget_range')) {
                $table->string('budget_range', 80)->nullable()->after('selected_performers');
            }
            if (! Schema::hasColumn('events', 'requirements')) {
                $table->text('requirements')->nullable()->after('budget_range');
            }
            if (! Schema::hasColumn('events', 'team_notes')) {
                $table->text('team_notes')->nullable()->after('requirements');
            }
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            if (! Schema::hasColumn('wallet_transactions', 'category')) {
                $table->string('category', 30)->default('promo')->after('type');
            }
            if (! Schema::hasColumn('wallet_transactions', 'reference')) {
                $table->string('reference', 80)->nullable()->after('description');
            }
            if (! Schema::hasColumn('wallet_transactions', 'status')) {
                $table->string('status', 30)->default('completed')->after('reference');
            }
        });

        Schema::table('referrals', function (Blueprint $table) {
            if (! Schema::hasColumn('referrals', 'reward_amount')) {
                $table->decimal('reward_amount', 10, 2)->default(0)->after('status');
            }
            if (! Schema::hasColumn('referrals', 'credited_at')) {
                $table->timestamp('credited_at')->nullable()->after('reward_amount');
            }
        });

        if (! Schema::hasTable('customer_favourites')) {
            Schema::create('customer_favourites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('favourable_type', 120);
                $table->unsignedBigInteger('favourable_id');
                $table->timestamps();

                $table->unique(['user_id', 'favourable_type', 'favourable_id'], 'cust_fav_unique');
            });
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('support_tickets', 'category')) {
                $table->string('category', 60)->default('general')->after('ticket_number');
            }
            if (! Schema::hasColumn('support_tickets', 'priority')) {
                $table->string('priority', 30)->default('normal')->after('category');
            }
        });

        if (! Schema::hasTable('support_ticket_replies')) {
            Schema::create('support_ticket_replies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('admin_user_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->string('sender_type', 20)->default('customer');
                $table->text('message');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_replies');
        Schema::dropIfExists('customer_favourites');
        Schema::dropIfExists('order_items');
    }
};

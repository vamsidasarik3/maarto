<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_categories')) {
            Schema::create('event_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->text('description')->nullable();
                $table->string('image', 255)->nullable();
                $table->string('banner_image', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('display_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('event_banners')) {
            Schema::create('event_banners', function (Blueprint $table) {
                $table->id();
                $table->string('title', 180);
                $table->string('subtitle', 320)->nullable();
                $table->string('image', 255)->nullable();
                $table->string('mobile_image', 255)->nullable();
                $table->string('button_text', 80)->nullable();
                $table->string('button_link', 255)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('display_order')->default(0)->index();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('event_performers')) {
            Schema::create('event_performers', function (Blueprint $table) {
                $table->id();
                $table->string('name', 140);
                $table->string('slug', 160)->unique();
                $table->foreignId('event_category_id')->nullable()->constrained('event_categories')->nullOnDelete();
                $table->string('category_label', 80)->nullable();
                $table->text('description')->nullable();
                $table->string('image', 255)->nullable();
                $table->decimal('starting_price', 10, 2)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->unsignedInteger('display_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('event_requests')) {
            Schema::create('event_requests', function (Blueprint $table) {
                $table->id();
                $table->string('request_number', 40)->unique();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('event_category_id')->nullable()->constrained('event_categories')->nullOnDelete();
                $table->string('customer_name', 140);
                $table->string('mobile_number', 25);
                $table->string('email', 160)->nullable();
                $table->date('event_date');
                $table->string('preferred_time', 60)->nullable();
                $table->decimal('budget_min', 12, 2)->nullable();
                $table->decimal('budget_max', 12, 2)->nullable();
                $table->unsignedInteger('guest_count')->nullable();
                $table->string('address', 255);
                $table->string('landmark', 255)->nullable();
                $table->string('city', 120);
                $table->string('postal_code', 20)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('google_place_id', 255)->nullable();
                $table->text('additional_requirements')->nullable();
                $table->string('status', 40)->default('pending')->index();
                $table->text('admin_notes')->nullable();
                $table->foreignId('assigned_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamp('contacted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('event_request_performers')) {
            Schema::create('event_request_performers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_request_id')->constrained('event_requests')->cascadeOnDelete();
                $table->foreignId('event_performer_id')->constrained('event_performers')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['event_request_id', 'event_performer_id'], 'evt_req_perf_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_request_performers');
        Schema::dropIfExists('event_requests');
        Schema::dropIfExists('event_performers');
        Schema::dropIfExists('event_banners');
        Schema::dropIfExists('event_categories');
    }
};

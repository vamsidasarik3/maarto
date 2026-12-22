<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('logo')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'brand_id')) {
                $table->foreignId('brand_id')->nullable()->after('subcategory_id')->constrained('brands')->nullOnDelete();
            }
            if (! Schema::hasColumn('products', 'tax_rate')) {
                $table->decimal('tax_rate', 5, 2)->default(0)->after('compare_at_price');
            }
            if (! Schema::hasColumn('products', 'is_recommended')) {
                $table->boolean('is_recommended')->default(false)->index()->after('is_trending');
            }
            if (! Schema::hasColumn('products', 'is_new_arrival')) {
                $table->boolean('is_new_arrival')->default(false)->index()->after('is_recommended');
            }
            if (! Schema::hasColumn('products', 'meta_title')) {
                $table->string('meta_title', 180)->nullable()->after('rating_count');
            }
            if (! Schema::hasColumn('products', 'meta_description')) {
                $table->string('meta_description', 320)->nullable()->after('meta_title');
            }
        });

        Schema::table('banners', function (Blueprint $table) {
            if (! Schema::hasColumn('banners', 'starts_at')) {
                $table->timestamp('starts_at')->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('banners', 'ends_at')) {
                $table->timestamp('ends_at')->nullable()->after('starts_at');
            }
        });

        Schema::table('reviews', function (Blueprint $table) {
            if (! Schema::hasColumn('reviews', 'status')) {
                $table->string('status', 20)->default('pending')->index()->after('is_approved');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            if (Schema::hasColumn('reviews', 'status')) {
                $table->dropColumn('status');
            }
        });

        Schema::table('banners', function (Blueprint $table) {
            $table->dropColumn(['starts_at', 'ends_at']);
        });

        Schema::table('products', function (Blueprint $table) {
            if (Schema::hasColumn('products', 'brand_id')) {
                $table->dropConstrainedForeignId('brand_id');
            }
            $table->dropColumn(['tax_rate', 'is_recommended', 'is_new_arrival', 'meta_title', 'meta_description']);
        });

        Schema::dropIfExists('brands');
    }
};

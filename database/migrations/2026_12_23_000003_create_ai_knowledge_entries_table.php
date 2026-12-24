<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_knowledge_entries', function (Blueprint $table) {
            $table->id();
            $table->string('category', 50)->index(); // faq | terms | privacy | refund | cancellation | delivery | booking | payment | support | orders
            $table->string('title', 180);
            $table->string('slug', 180)->unique();
            $table->string('language', 16)->default('en-IN')->index();
            $table->text('content');
            $table->json('keywords')->nullable();
            $table->string('source_url', 255)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_knowledge_entries');
    }
};

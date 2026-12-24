<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_live_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('provider', 40)->default('gemini_live');
            $table->string('model', 100)->default('gemini-live-1');
            $table->string('language', 16)->default('auto');
            $table->text('resumption_handle')->nullable();
            $table->string('status', 24)->default('minted')->index(); // minted | active | closed | expired | failed
            $table->unsignedSmallInteger('reconnect_count')->default(0);
            $table->json('metrics')->nullable();
            $table->timestamp('new_session_expires_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_live_sessions');
    }
};

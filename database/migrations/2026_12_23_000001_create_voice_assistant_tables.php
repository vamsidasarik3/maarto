<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('channel', 20)->default('pipeline');
            $table->string('language', 16)->default('auto');
            $table->text('summary')->nullable();
            $table->string('last_route', 255)->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->timestamp('last_active_at')->nullable()->index();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['session_id', 'status']);
        });

        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->string('role', 20)->index(); // user | assistant | tool | system_event
            $table->text('content');
            $table->string('language', 16)->nullable();
            $table->string('tool_name', 100)->nullable();
            $table->json('tool_payload')->nullable();
            $table->json('ui_actions')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('ai_pending_actions', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('tool_name', 100);
            $table->json('arguments');
            $table->text('summary_text');
            $table->string('status', 20)->default('pending')->index(); // pending | approved | cancelled | expired | executed
            $table->timestamp('expires_at')->index();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_id', 120)->nullable()->index();
            $table->string('provider', 40)->default('gemini');
            $table->string('model', 100)->nullable();
            $table->string('operation', 40)->default('chat'); // chat | audio_transcribe | live_token | live_tool
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->unsignedTinyInteger('tool_calls_count')->default(0);
            $table->string('status', 30)->index(); // ok | rate_limited | error | quota_blocked | not_configured
            $table->string('error_code', 60)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_pending_actions');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
    }
};

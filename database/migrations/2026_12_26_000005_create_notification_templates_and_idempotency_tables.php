<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            Schema::create('notification_templates', function (Blueprint $table) {
                $table->id();
                $table->string('event_type', 80)->index();
                $table->string('channel', 20)->default('in_app')->index(); // in_app, sms, fcm
                $table->string('category', 30)->default('general')->index(); // order, booking, event, payment, wallet, referral, promotion
                $table->string('title', 180);
                $table->text('message');
                $table->json('placeholders')->nullable();
                $table->boolean('is_enabled')->default(true)->index();
                $table->timestamps();

                $table->unique(['event_type', 'channel'], 'uniq_notif_tpl_event_channel');
            });
        }

        if (Schema::hasTable('notification_logs')) {
            Schema::table('notification_logs', function (Blueprint $table) {
                if (! Schema::hasColumn('notification_logs', 'idempotency_key')) {
                    $table->string('idempotency_key', 190)->nullable()->unique('uniq_notif_log_idempotency')->after('event_type');
                }
                if (! Schema::hasColumn('notification_logs', 'title')) {
                    $table->string('title', 180)->nullable()->after('target_masked');
                }
                if (! Schema::hasColumn('notification_logs', 'message')) {
                    $table->text('message')->nullable()->after('title');
                }
                if (! Schema::hasColumn('notification_logs', 'metadata')) {
                    $table->json('metadata')->nullable()->after('error_message');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('notification_logs')) {
            Schema::table('notification_logs', function (Blueprint $table) {
                if (Schema::hasColumn('notification_logs', 'idempotency_key')) {
                    $table->dropUnique('uniq_notif_log_idempotency');
                    $table->dropColumn('idempotency_key');
                }
                $dropCols = array_values(array_filter(
                    ['title', 'message', 'metadata'],
                    fn ($c) => Schema::hasColumn('notification_logs', $c)
                ));
                if ($dropCols !== []) {
                    $table->dropColumn($dropCols);
                }
            });
        }

        Schema::dropIfExists('notification_templates');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('integration_logs')) {
            Schema::create('integration_logs', function (Blueprint $table) {
                $table->id();
                $table->string('integration', 50)->index();
                $table->string('operation', 80)->index();
                $table->string('reference_id', 120)->nullable()->index();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('status', 30)->index(); // success, failed, skipped, unauthorized, rate_limited, timeout
                $table->unsignedInteger('duration_ms')->default(0);
                $table->text('error_message')->nullable();
                $table->json('metadata')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }

        if (! Schema::hasTable('sms_logs')) {
            Schema::create('sms_logs', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 40)->index();
                $table->string('phone_masked', 30)->index();
                $table->string('purpose', 40)->default('otp')->index();
                $table->string('status', 30)->index(); // sent, failed, simulated, skipped
                $table->string('provider_message_id', 120)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('identity_verification_records')) {
            Schema::create('identity_verification_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('provider', 40)->default('surepass')->index();
                $table->string('environment', 20)->default('sandbox');
                $table->string('verification_type', 50)->index(); // digilocker, pan, aadhaar_okyc
                $table->string('reference_id', 120)->nullable()->unique();
                $table->string('client_id', 120)->nullable()->index();
                $table->string('status', 30)->default('initiated')->index(); // initiated, pending, verified, failed, expired
                $table->longText('encrypted_response')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('verified_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_device_tokens')) {
            Schema::create('customer_device_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->string('owner_type', 20)->default('customer')->index(); // customer, technician
                $table->string('token_hash', 64)->unique();
                $table->text('fcm_token');
                $table->string('platform', 20)->default('web'); // web, android, ios
                $table->string('device_name', 120)->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'owner_type', 'is_active']);
            });
        }

        if (! Schema::hasTable('notification_logs')) {
            Schema::create('notification_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('channel', 20)->index(); // fcm, whatsapp, in_app
                $table->string('event_type', 60)->index();
                $table->string('target_masked', 120)->nullable();
                $table->string('status', 30)->default('queued')->index(); // queued, sent, delivered, read, failed, skipped
                $table->string('provider_reference_id', 150)->nullable()->index();
                $table->text('error_message')->nullable();
                $table->timestamp('queued_at')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('shipment_records')) {
            Schema::create('shipment_records', function (Blueprint $table) {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->string('provider', 30)->default('shiprocket');
                $table->string('shiprocket_order_id', 80)->nullable()->index();
                $table->string('shipment_id', 80)->nullable()->index();
                $table->string('awb_code', 80)->nullable()->index();
                $table->string('courier_id', 40)->nullable();
                $table->string('courier_name', 120)->nullable();
                $table->string('status', 60)->default('pending')->index();
                $table->text('tracking_url')->nullable();
                $table->text('label_url')->nullable();
                $table->string('pickup_status', 60)->nullable();
                $table->date('expected_delivery_date')->nullable();
                $table->json('status_history')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();

                $table->unique(['order_id', 'provider']);
            });
        }

        if (! Schema::hasTable('whatsapp_message_logs')) {
            Schema::create('whatsapp_message_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('direction', 15)->default('outbound')->index(); // outbound, inbound
                $table->string('phone_masked', 30)->index();
                $table->string('template_name', 120)->nullable()->index();
                $table->string('wamid', 160)->nullable()->unique();
                $table->string('status', 30)->default('queued')->index(); // queued, sent, delivered, read, failed, received
                $table->text('error_message')->nullable();
                $table->json('payload_summary')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_logs');
        Schema::dropIfExists('shipment_records');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('customer_device_tokens');
        Schema::dropIfExists('identity_verification_records');
        Schema::dropIfExists('sms_logs');
        Schema::dropIfExists('integration_logs');
    }
};

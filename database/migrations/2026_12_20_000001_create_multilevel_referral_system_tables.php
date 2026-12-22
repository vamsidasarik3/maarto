<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'referred_by')) {
                $table->foreignId('referred_by')
                    ->nullable()
                    ->after('referral_code')
                    ->constrained('users')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'referral_registered_at')) {
                $table->timestamp('referral_registered_at')
                    ->nullable()
                    ->after('referred_by');
            }
        });

        if (! Schema::hasTable('referral_settings')) {
            Schema::create('referral_settings', function (Blueprint $table) {
                $table->id();
                $table->boolean('is_enabled')->default(true);
                $table->string('referral_code_prefix', 16)->default('MAARTO');
                $table->unsignedTinyInteger('maximum_levels')->default(3);
                $table->string('commission_trigger', 30)->default('registration');
                $table->boolean('allow_direct_commission')->default(true);
                $table->boolean('allow_multilevel_commission')->default(true);
                $table->boolean('allow_referral_checkout_benefit')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('referral_commission_rules')) {
            Schema::create('referral_commission_rules', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('level')->unique();
                $table->string('commission_type', 20)->default('fixed');
                $table->decimal('commission_value', 10, 2)->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('referral_relationships')) {
            Schema::create('referral_relationships', function (Blueprint $table) {
                $table->id();
                $table->foreignId('referrer_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('level')->default(1);
                $table->timestamp('created_at')->nullable();

                $table->index(['referrer_user_id', 'level']);
            });
        }

        if (! Schema::hasTable('referral_tree')) {
            Schema::create('referral_tree', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ancestor_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('descendant_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedTinyInteger('depth');
                $table->timestamp('created_at')->nullable();

                $table->unique(['ancestor_id', 'descendant_id'], 'uniq_referral_tree_pair');
                $table->index(['ancestor_id', 'depth']);
                $table->index(['descendant_id', 'depth']);
            });
        }

        if (! Schema::hasTable('referral_commissions')) {
            Schema::create('referral_commissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('beneficiary_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('referred_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('referral_relationship_id')->nullable()->constrained('referral_relationships')->nullOnDelete();
                $table->unsignedTinyInteger('level');
                $table->string('commission_type', 20)->default('fixed');
                $table->decimal('commission_amount', 10, 2)->default(0);
                $table->string('status', 20)->default('pending');
                $table->foreignId('wallet_transaction_id')->nullable()->constrained('wallet_transactions')->nullOnDelete();
                $table->timestamp('credited_at')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->string('reversal_reason', 500)->nullable();
                $table->foreignId('reversed_by_admin_id')->nullable()->constrained('admin_users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['beneficiary_user_id', 'referred_user_id', 'level'], 'uniq_ref_comm_beneficiary_referred_level');
                $table->index(['beneficiary_user_id', 'status']);
                $table->index(['referred_user_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_commissions');
        Schema::dropIfExists('referral_tree');
        Schema::dropIfExists('referral_relationships');
        Schema::dropIfExists('referral_commission_rules');
        Schema::dropIfExists('referral_settings');

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'referral_registered_at')) {
                $table->dropColumn('referral_registered_at');
            }
            if (Schema::hasColumn('users', 'referred_by')) {
                $table->dropConstrainedForeignId('referred_by');
            }
        });
    }
};

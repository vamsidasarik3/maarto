<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // R003: Composite uniqueness prevents duplicate wallet credits/debits/refunds/reversals
        // for the same (reference, type, category) while preserving historical NULL references
        // and allowing distinct debit vs refund entries tied to the same order number.
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->unique(['reference', 'type', 'category'], 'uniq_wallet_txn_ref_type_cat');
        });

        // R004: Secure hashed confirmation token + expiry for guest event confirmation links.
        Schema::table('event_requests', function (Blueprint $table) {
            $table->string('confirmation_token_hash', 64)->nullable()->unique('uniq_event_req_confirm_token_hash')->after('request_number');
            $table->timestamp('confirmation_token_expires_at')->nullable()->after('confirmation_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('event_requests', function (Blueprint $table) {
            $table->dropUnique('uniq_event_req_confirm_token_hash');
            $table->dropColumn(['confirmation_token_hash', 'confirmation_token_expires_at']);
        });

        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->dropUnique('uniq_wallet_txn_ref_type_cat');
        });
    }
};

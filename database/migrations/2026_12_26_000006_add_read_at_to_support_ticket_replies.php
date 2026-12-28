<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('support_ticket_replies') && ! Schema::hasColumn('support_ticket_replies', 'read_at')) {
            Schema::table('support_ticket_replies', function (Blueprint $table) {
                $table->timestamp('read_at')->nullable()->after('message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('support_ticket_replies') && Schema::hasColumn('support_ticket_replies', 'read_at')) {
            Schema::table('support_ticket_replies', function (Blueprint $table) {
                $table->dropColumn('read_at');
            });
        }
    }
};

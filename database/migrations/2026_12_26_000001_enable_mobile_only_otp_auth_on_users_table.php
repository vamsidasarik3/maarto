<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Allow mobile-number-only accounts without forcing a fake email address.
        Schema::table('users', function (Blueprint $table) {
            $table->string('email', 255)->nullable()->change();
        });

        // 2. Clean up legacy synthetic placeholder emails safely without touching real emails.
        DB::table('users')
            ->where('email', 'like', '%@phone.maarto.local')
            ->update(['email' => null]);

        // 3. Enforce unique mobile numbers safely ONLY when no existing duplicates are present.
        $hasDupes = DB::table('users')
            ->select('phone', DB::raw('COUNT(*) as cnt'))
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->groupBy('phone')
            ->having('cnt', '>', 1)
            ->exists();

        $indexNames = collect(Schema::getIndexes('users'))->pluck('name')->all();

        if (! $hasDupes && ! in_array('users_phone_unique', $indexNames, true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->unique('phone', 'users_phone_unique');
            });
        }
    }

    public function down(): void
    {
        $indexNames = collect(Schema::getIndexes('users'))->pluck('name')->all();

        if (in_array('users_phone_unique', $indexNames, true)) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropUnique('users_phone_unique');
            });
        }
        // Keep email nullable on rollback to avoid failing if mobile-only users already exist.
    }
};

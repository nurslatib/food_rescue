<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Кто из админов и когда заблокировал пользователя последним (правило 8:
 * блокировка только ручная). После разблокировки метки остаются как история.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestampTz('blocked_at')->nullable()->after('blocked_until');
            $table->foreignId('blocked_by')->nullable()->after('blocked_at')->constrained('users');
        });

        // Старые блокировки ставили только сиды: автора нет, время — ближайшее известное.
        DB::table('users')->whereNotNull('blocked_until')->update(['blocked_at' => DB::raw('updated_at')]);

        // Заблокированный пользователь всегда с меткой времени блокировки. Автор
        // может быть неизвестен только у блокировок, сделанных до этой миграции.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_blocked_at_check
            CHECK ((blocked_until IS NULL OR blocked_at IS NOT NULL)
                AND (blocked_by IS NULL OR blocked_at IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_blocked_at_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('blocked_by');
            $table->dropColumn('blocked_at');
        });
    }
};

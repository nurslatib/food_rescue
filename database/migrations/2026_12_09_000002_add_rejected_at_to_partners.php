<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Когда заявку отклонили (последний раз). Если админ потом одобрит её,
 * метка остаётся как история, рядом с approved_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->timestampTz('rejected_at')->nullable()->after('approved_at');
        });

        // Точного времени нет; ближайшее известное — последнее изменение строки.
        DB::table('partners')->where('status', 'rejected')->update(['rejected_at' => DB::raw('updated_at')]);

        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_rejected_at_check
            CHECK (status <> 'rejected' OR rejected_at IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_rejected_at_check');

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn('rejected_at');
        });
    }
};

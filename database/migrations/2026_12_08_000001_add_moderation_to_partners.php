<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Модерация заведений (правило 11): статус rejected и метки одобрения
 * и приостановки — по ним админ и витрина видят, когда что случилось.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('partners', function (Blueprint $table) {
            $table->timestampTz('approved_at')->nullable()->after('status');
            $table->timestampTz('suspended_at')->nullable()->after('approved_at');
        });

        // Точного времени одобрения у старых заведений нет. Ближайшее, что известно, —
        // время создания: в MVP до этой миграции заведения одобряли только сиды.
        DB::table('partners')->whereIn('status', ['active', 'suspended'])
            ->update(['approved_at' => DB::raw('created_at')]);
        DB::table('partners')->where('status', 'suspended')
            ->update(['suspended_at' => DB::raw('updated_at')]);

        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_status_check
            CHECK (status IN ('pending', 'active', 'rejected', 'suspended'))");

        // Приостановить можно только одобренное заведение, поэтому у active
        // и suspended метка одобрения есть всегда.
        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_approved_at_check
            CHECK (status NOT IN ('active', 'suspended') OR approved_at IS NOT NULL)");

        DB::statement("ALTER TABLE partners ADD CONSTRAINT partners_suspended_at_check
            CHECK (status <> 'suspended' OR suspended_at IS NOT NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_suspended_at_check');
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_approved_at_check');
        DB::statement('ALTER TABLE partners DROP CONSTRAINT partners_status_check');

        Schema::table('partners', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'suspended_at']);
        });
    }
};

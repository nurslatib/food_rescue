<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Разбор спора админом (правило 9): кто и когда решил. По dispute_resolved_at
 * комиссия по спору попадает в финансовый отчёт за месяц разбора.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->timestampTz('dispute_resolved_at')->nullable()->after('dispute_reason');
            $table->foreignId('dispute_resolved_by')->nullable()->after('dispute_resolved_at')->constrained('users');
        });

        // Время и автор разбора записываются вместе. Разобрать можно только
        // открытый спор, и после разбора бронь уже не disputed.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_dispute_resolved_check
            CHECK ((dispute_resolved_at IS NULL) = (dispute_resolved_by IS NULL)
                AND (dispute_resolved_at IS NULL
                    OR (disputed_at IS NOT NULL AND status IN ('picked_up', 'no_show', 'cancelled'))))");

        // «Заказ не выдан» бывает только как исход спора, который разобрал админ.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_not_given_check
            CHECK (cancel_reason_code IS DISTINCT FROM 'not_given'
                OR (cancelled_by = 'partner' AND dispute_resolved_at IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_not_given_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_dispute_resolved_check');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispute_resolved_by');
            $table->dropColumn('dispute_resolved_at');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Кто и почему отменил бронь (правило 6) и спор после no-show (правило 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('cancelled_by', 10)->nullable()->after('cancelled_at');
            $table->string('cancel_reason_code', 20)->nullable()->after('cancelled_by');
            $table->string('cancel_reason', 200)->nullable()->after('cancel_reason_code');
            $table->timestampTz('disputed_at')->nullable()->after('no_show_at');
            $table->string('dispute_reason', 20)->nullable()->after('disputed_at');
        });

        // До этой миграции отменять бронь мог только покупатель.
        DB::table('reservations')->where('status', 'cancelled')->update(['cancelled_by' => 'buyer']);

        // У отменённой брони всегда известно, кто отменил, а у неотменённой — нет.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_cancelled_by_check
            CHECK ((status = 'cancelled') = (cancelled_by IS NOT NULL))");

        // Заведение отменяет только с причиной.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_partner_cancel_reason_check
            CHECK (cancelled_by IS DISTINCT FROM 'partner' OR cancel_reason_code IS NOT NULL)");

        // Причина «другое» — только со своим текстом.
        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_other_reason_text_check
            CHECK (cancel_reason_code IS DISTINCT FROM 'other' OR cancel_reason IS NOT NULL)");

        DB::statement("ALTER TABLE reservations ADD CONSTRAINT reservations_dispute_check
            CHECK (status <> 'disputed' OR (disputed_at IS NOT NULL AND dispute_reason IS NOT NULL))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_dispute_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_other_reason_text_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_partner_cancel_reason_check');
        DB::statement('ALTER TABLE reservations DROP CONSTRAINT reservations_cancelled_by_check');

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['cancelled_by', 'cancel_reason_code', 'cancel_reason', 'disputed_at', 'dispute_reason']);
        });
    }
};

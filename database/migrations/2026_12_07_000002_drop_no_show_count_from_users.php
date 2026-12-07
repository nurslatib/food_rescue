<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Счётчик no-show за всё время не нужен: правило «за 30 дней» считается
 * по reservations.no_show_at, а автоматической блокировки нет (правило 8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('no_show_count');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('no_show_count')->default(0)->after('locale');
        });
    }
};

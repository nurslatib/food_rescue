<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Значение по умолчанию для ставки комиссии бралось из конфига в момент миграции
 * и потом расходилось бы с config/foodrescue.php. Теперь ставку всегда задаёт код
 * (SubmitPartnerApplication) из конфига, а база требует, чтобы её передали явно.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE partners ALTER COLUMN commission_rate_bp DROP DEFAULT');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE partners ALTER COLUMN commission_rate_bp SET DEFAULT '
            .(int) config('foodrescue.commission.default_rate_bp'));
    }
};

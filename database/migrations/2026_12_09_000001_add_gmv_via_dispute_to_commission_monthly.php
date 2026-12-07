<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * gmv_via_dispute — сумма total_price выдач, подтверждённых админом по спору
 * (dispute_resolved_at IS NOT NULL). Нужна отчёту заведения, чтобы разделить
 * сумму выдач по коду и по спорам.
 *
 * Колонка дописана в конец: CREATE OR REPLACE VIEW разрешает добавлять колонки
 * только после существующих. Запрос представления пишется с ней последней.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW commission_monthly AS
            SELECT
                NULL::date   AS month,
                NULL::bigint AS partner_id,
                NULL::bigint AS pickups,
                NULL::bigint AS gmv,
                NULL::bigint AS commission,
                NULL::bigint AS pickups_via_dispute,
                NULL::bigint AS commission_via_dispute,
                NULL::bigint AS gmv_via_dispute
            WHERE false
            SQL);
    }

    /**
     * Убрать колонку через OR REPLACE нельзя — пересоздаём заготовку без неё.
     */
    public function down(): void
    {
        DB::statement('DROP VIEW commission_monthly');
        DB::statement(<<<'SQL'
            CREATE VIEW commission_monthly AS
            SELECT
                NULL::date   AS month,
                NULL::bigint AS partner_id,
                NULL::bigint AS pickups,
                NULL::bigint AS gmv,
                NULL::bigint AS commission,
                NULL::bigint AS pickups_via_dispute,
                NULL::bigint AS commission_via_dispute
            WHERE false
            SQL);
    }
};

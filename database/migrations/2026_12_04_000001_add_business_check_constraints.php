<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Дополнительные CHECK-ограничения: последняя линия защиты, если данные
 * попадут в базу в обход форм и Actions (сиды, tinker, будущий код).
 * Остаток в пределах 0..quantity_total, price < original_price и
 * reservations.quantity > 0 уже проверяются в миграциях create_*.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Партнёр без заведения ломает кабинет: у сотрудника всегда есть partner_id.
        // Обратное не требуем: partner_id у другой роли ничего не открывает.
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_partner_has_partner_id_check
            CHECK (role <> 'partner' OR partner_id IS NOT NULL)");

        // unsignedInteger в PostgreSQL — обычный integer, отрицательные значения он пропускает.
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_price_positive_check
            CHECK (price > 0)');

        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_quantity_total_positive_check
            CHECK (quantity_total > 0)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_quantity_total_positive_check');
        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_price_positive_check');
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_partner_has_partner_id_check');
    }
};

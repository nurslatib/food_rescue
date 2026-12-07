<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Заготовки SQL-представлений для метрик и отчёта по комиссии.
 *
 * Здесь только «форма»: имена колонок и типы, а строк нет (WHERE false).
 * Страницы метрик и отчётов уже читают эти представления и на заготовках
 * показывают нули. Настоящие запросы пишутся отдельной миграцией через
 * CREATE OR REPLACE VIEW — PostgreSQL разрешает это, только если имена, порядок
 * и типы колонок совпадают с заготовкой. Поэтому все счётчики и суммы здесь
 * bigint: это тип, который возвращают count() и sum() по integer-колонкам.
 * Имена удобно задать списком: CREATE OR REPLACE VIEW commission_monthly
 * (month, partner_id, ...) AS SELECT ... — тогда псевдонимы в SELECT не нужны.
 *
 * Общие правила для запросов:
 * - день события — только (ts AT TIME ZONE 'Asia/Bishkek')::date, а месяц —
 *   date_trunc('month', ts AT TIME ZONE 'Asia/Bishkek')::date. Не ts::date:
 *   он зависит от часового пояса сессии, а представления читает и Power BI
 *   с другим поясом;
 * - деньги — в тыйынах;
 * - пороги из config/foodrescue.php (3 дня публикаций, 2 выдачи, окна 7 и 30
 *   дней) в SQL не вшиваются: их применяет страница при чтении.
 *
 * Перед созданием — DROP VIEW IF EXISTS: migrate:fresh удаляет таблицы, но не
 * представления, а заготовки ни от каких таблиц не зависят и после него остаются
 * в базе — возможно, уже с колонками из следующих миграций.
 *
 * Ожидаемые числа на тестовом наборе данных — tests/Feature/Metrics/MetricsViewsSpecTest.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * metrics_partner_daily — одна строка на заведение и день.
         * День — дата pickup_start офера по Бишкеку: брони и выдачи относятся
         * к дню офера, поэтому «выдано / забронировано» считается по одним
         * и тем же оферам.
         *
         * offers_published                 оферов с pickup_start в этот день, все статусы
         * units_published                  сумма quantity_total этих оферов
         * reservations                     брони на эти оферы, кроме отменённых покупателем
         *                                  (отменённые заведением и not_given — входят)
         * units_reserved                   сумма quantity этих броней
         * picked_up / units_picked_up      брони сейчас в picked_up / сумма их quantity
         * no_show                          брони сейчас в no_show
         * disputes_opened                  брони с disputed_at IS NOT NULL (и разобранные)
         * disputes_open                    брони сейчас в disputed
         * cancelled_by_partner             cancelled_by = 'partner', кроме not_given
         * cancelled_by_partner_after_start то же и cancelled_at >= pickup_start офера
         * not_given                        cancel_reason_code = 'not_given' (исход спора)
         * gmv / commission                 сумма total_price / commission_amount выданных броней
         */
        DB::statement('DROP VIEW IF EXISTS metrics_partner_daily');
        DB::statement(<<<'SQL'
            CREATE VIEW metrics_partner_daily AS
            SELECT
                NULL::date   AS day,
                NULL::bigint AS partner_id,
                NULL::bigint AS offers_published,
                NULL::bigint AS units_published,
                NULL::bigint AS reservations,
                NULL::bigint AS units_reserved,
                NULL::bigint AS picked_up,
                NULL::bigint AS units_picked_up,
                NULL::bigint AS no_show,
                NULL::bigint AS disputes_opened,
                NULL::bigint AS disputes_open,
                NULL::bigint AS cancelled_by_partner,
                NULL::bigint AS cancelled_by_partner_after_start,
                NULL::bigint AS not_given,
                NULL::bigint AS gmv,
                NULL::bigint AS commission
            WHERE false
            SQL);

        /*
         * metrics_partner_publish_days — дни, когда заведение публиковало оферы:
         * день — дата offers.created_at по Бишкеку, offers — сколько оферов.
         * Активное заведение — не меньше metrics.active_partner_days таких дней
         * за metrics.active_partner_period_days дней до конца периода.
         */
        DB::statement('DROP VIEW IF EXISTS metrics_partner_publish_days');
        DB::statement(<<<'SQL'
            CREATE VIEW metrics_partner_publish_days AS
            SELECT
                NULL::bigint AS partner_id,
                NULL::date   AS day,
                NULL::bigint AS offers
            WHERE false
            SQL);

        /*
         * metrics_buyer_daily_pickups — выдачи покупателя по дням:
         * день — дата picked_up_at по Бишкеку, pickups — сколько броней выдано.
         * Повторный покупатель — не меньше metrics.repeat_buyer_pickups выдач
         * за metrics.repeat_buyer_period_days дней до конца периода.
         */
        DB::statement('DROP VIEW IF EXISTS metrics_buyer_daily_pickups');
        DB::statement(<<<'SQL'
            CREATE VIEW metrics_buyer_daily_pickups AS
            SELECT
                NULL::bigint AS user_id,
                NULL::date   AS day,
                NULL::bigint AS pickups
            WHERE false
            SQL);

        /*
         * commission_monthly — финансовый отчёт: одна строка на месяц и заведение,
         * только брони в picked_up. Месяц — учётная дата
         * COALESCE(dispute_resolved_at, picked_up_at) по Бишкеку, 1-е число:
         * выдача, подтверждённая админом по спору, попадает в месяц разбора,
         * и закрытый месяц задним числом не меняется.
         *
         * pickups / gmv / commission       выдачи, сумма total_price, сумма commission_amount
         * pickups_via_dispute              из них подтверждённые по спору (dispute_resolved_at IS NOT NULL)
         * commission_via_dispute           комиссия по ним
         * gmv_via_dispute                  сумма total_price по ним (добавлена миграцией
         *                                  add_gmv_via_dispute_to_commission_monthly)
         */
        DB::statement('DROP VIEW IF EXISTS commission_monthly');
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

    public function down(): void
    {
        DB::statement('DROP VIEW commission_monthly');
        DB::statement('DROP VIEW metrics_buyer_daily_pickups');
        DB::statement('DROP VIEW metrics_partner_publish_days');
        DB::statement('DROP VIEW metrics_partner_daily');
    }
};

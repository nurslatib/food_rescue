<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Настоящие запросы четырёх представлений вместо заготовок (create_metrics_views).
 *
 * CREATE OR REPLACE VIEW требует тех же имён, порядка и типов колонок, что у
 * заготовки. Имена заданы списком после имени представления, типы совпадают сами:
 * count() и sum() по smallint/integer возвращают bigint.
 *
 * Общие приёмы:
 * - день — (ts AT TIME ZONE 'Asia/Bishkek')::date. timestamptz, переведённый в
 *   конкретный пояс, даёт местное время без пояса, и результат не зависит от
 *   пояса сессии (Power BI читает в UTC). ts::date зависел бы от него;
 * - count(*) FILTER (WHERE ...) — счётчик по условию внутри одной группировки:
 *   один проход по таблице вместо нескольких подзапросов;
 * - COALESCE(sum(...), 0): sum по пустому набору — NULL, а странице нужен 0;
 * - сравнения статусов — с литералами-строками enum'ов; пользовательских данных
 *   в SQL нет, конкатенации тоже.
 *
 * Ожидаемые числа — tests/Feature/Metrics/MetricsViewsSpecTest.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * metrics_partner_daily — заведение × день офера.
         *
         * Оферы и брони агрегируются ОТДЕЛЬНО и только потом соединяются.
         * Если сначала соединить offers с reservations, строка офера повторится
         * столько раз, сколько у него броней, и sum(quantity_total) умножится
         * (офер на 6 шт. с пятью бронями дал бы 30). А офер без броней при
         * INNER JOIN пропал бы из «опубликовано» — поэтому LEFT JOIN от оферов.
         *
         * День брони — день её офера, а не reserved_at: так «выдано / забронировано»
         * и «забронировано / опубликовано» считаются по одним и тем же оферам.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_partner_daily (
                day, partner_id,
                offers_published, units_published,
                reservations, units_reserved,
                picked_up, units_picked_up,
                no_show, disputes_opened, disputes_open,
                cancelled_by_partner, cancelled_by_partner_after_start, not_given,
                gmv, commission
            ) AS
            WITH offer_days AS (
                -- Публикации: один офер — одна строка, все статусы
                -- (и отменённые, и распроданные: они были опубликованы).
                SELECT
                    o.partner_id,
                    (o.pickup_start AT TIME ZONE 'Asia/Bishkek')::date AS day,
                    count(*)              AS offers_published,
                    sum(o.quantity_total) AS units_published
                FROM offers o
                GROUP BY 1, 2
            ),
            reservation_days AS (
                -- Брони, отнесённые к дню своего офера. Каждая бронь — одна строка,
                -- офер здесь только источник дня и времени начала окна.
                SELECT
                    o.partner_id,
                    (o.pickup_start AT TIME ZONE 'Asia/Bishkek')::date AS day,

                    -- «Забронировано»: всё, кроме отменённых покупателем. Отмену
                    -- покупателем считаем передумыванием — штука вернулась в офер.
                    -- Отменённые заведением (в т.ч. not_given) входят: покупатель
                    -- бронь сделал, сорвало её заведение, и это видно в надёжности.
                    count(*) FILTER (WHERE r.cancelled_by IS DISTINCT FROM 'buyer') AS reservations,
                    COALESCE(sum(r.quantity) FILTER (WHERE r.cancelled_by IS DISTINCT FROM 'buyer'), 0) AS units_reserved,

                    -- Текущий статус: выдача по спору (r7) тоже picked_up и учитывается
                    -- в дне офера, когда выдача и должна была случиться.
                    count(*) FILTER (WHERE r.status = 'picked_up') AS picked_up,
                    COALESCE(sum(r.quantity) FILTER (WHERE r.status = 'picked_up'), 0) AS units_picked_up,

                    -- Неявки, которые остались неявками. Открытый спор — уже disputed,
                    -- а спор с исходом «не получено» вернётся сюда со статусом no_show.
                    count(*) FILTER (WHERE r.status = 'no_show') AS no_show,

                    -- Сколько споров открывали вообще: disputed_at остаётся и после
                    -- разбора, при любом исходе.
                    count(*) FILTER (WHERE r.disputed_at IS NOT NULL) AS disputes_opened,
                    -- Сколько ждут админа прямо сейчас.
                    count(*) FILTER (WHERE r.status = 'disputed') AS disputes_open,

                    -- Отмены заведением по его же причине. not_given — решение админа
                    -- по спору, а не действие заведения, поэтому идёт отдельной колонкой.
                    count(*) FILTER (
                        WHERE r.status = 'cancelled'
                          AND r.cancelled_by = 'partner'
                          AND r.cancel_reason_code IS DISTINCT FROM 'not_given'
                    ) AS cancelled_by_partner,
                    -- То же, но после начала окна: покупатель мог уже прийти и заплатить,
                    -- а заведение вместо кода отменило бронь — подозрительный случай.
                    count(*) FILTER (
                        WHERE r.status = 'cancelled'
                          AND r.cancelled_by = 'partner'
                          AND r.cancel_reason_code IS DISTINCT FROM 'not_given'
                          AND r.cancelled_at >= o.pickup_start
                    ) AS cancelled_by_partner_after_start,
                    count(*) FILTER (WHERE r.cancel_reason_code = 'not_given') AS not_given,

                    -- Деньги — только по выданным броням: оплата на месте, без выдачи
                    -- денег нет. Комиссия — уже посчитанная при выдаче сумма, ставку
                    -- заново не применяем: она могла с тех пор измениться.
                    COALESCE(sum(r.total_price) FILTER (WHERE r.status = 'picked_up'), 0) AS gmv,
                    COALESCE(sum(r.commission_amount) FILTER (WHERE r.status = 'picked_up'), 0) AS commission
                FROM reservations r
                JOIN offers o ON o.id = r.offer_id
                GROUP BY 1, 2
            )
            SELECT
                od.day,
                od.partner_id,
                od.offers_published,
                od.units_published,
                -- День без броней — нули, а не NULL.
                COALESCE(rd.reservations, 0),
                COALESCE(rd.units_reserved, 0),
                COALESCE(rd.picked_up, 0),
                COALESCE(rd.units_picked_up, 0),
                COALESCE(rd.no_show, 0),
                COALESCE(rd.disputes_opened, 0),
                COALESCE(rd.disputes_open, 0),
                COALESCE(rd.cancelled_by_partner, 0),
                COALESCE(rd.cancelled_by_partner_after_start, 0),
                COALESCE(rd.not_given, 0),
                COALESCE(rd.gmv, 0),
                COALESCE(rd.commission, 0)
            FROM offer_days od
            -- У брони всегда есть офер, поэтому дней «с бронями, но без оферов»
            -- не бывает и LEFT JOIN от оферов ничего не теряет.
            LEFT JOIN reservation_days rd
                ON rd.partner_id = od.partner_id AND rd.day = od.day
            SQL);

        /*
         * metrics_partner_publish_days — в какие дни заведение публиковало оферы.
         * День — created_at (когда опубликовали), а не pickup_start: «активное
         * заведение» — то, которое заходит и публикует, даже если окно выдачи
         * начнётся после полуночи. Порог (3 дня за 7) применяет страница.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_partner_publish_days (partner_id, day, offers) AS
            SELECT
                o.partner_id,
                (o.created_at AT TIME ZONE 'Asia/Bishkek')::date,
                count(*)
            FROM offers o
            GROUP BY 1, 2
            SQL);

        /*
         * metrics_buyer_daily_pickups — сколько броней покупатель получил за день.
         * Только picked_up, день — picked_up_at. У выдачи по спору picked_up_at —
         * конец окна офера (время события, не время решения админа), поэтому она
         * попадает в день, когда покупатель действительно забрал заказ.
         * Порог «повторного покупателя» (2 выдачи за 30 дней) применяет страница.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_buyer_daily_pickups (user_id, day, pickups) AS
            SELECT
                r.user_id,
                (r.picked_up_at AT TIME ZONE 'Asia/Bishkek')::date,
                count(*)
            FROM reservations r
            WHERE r.status = 'picked_up'
            GROUP BY 1, 2
            SQL);

        /*
         * commission_monthly — финансовый отчёт: заведение × учётный месяц,
         * только выданные брони.
         *
         * Учётная дата — COALESCE(dispute_resolved_at, picked_up_at): выдача по
         * коду учитывается в момент выдачи, а подтверждённая админом по спору — в
         * момент разбора. Так отчёт за закрытый месяц не меняется задним числом:
         * спор, разобранный 2 декабря, не дописывает строку в уже отправленный
         * ноябрьский отчёт, а попадает в декабрьский.
         *
         * Месяц — 1-е число по Бишкеку: date_trunc по местному времени, а не по UTC,
         * иначе выдача в 00:40 1 декабря (в UTC — ещё 30 ноября) ушла бы в ноябрь.
         */
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW commission_monthly (
                month, partner_id,
                pickups, gmv, commission,
                pickups_via_dispute, commission_via_dispute, gmv_via_dispute
            ) AS
            SELECT
                date_trunc('month', COALESCE(r.dispute_resolved_at, r.picked_up_at) AT TIME ZONE 'Asia/Bishkek')::date,
                o.partner_id,

                -- Все выдачи месяца: и по коду, и по спору.
                count(*),
                COALESCE(sum(r.total_price), 0),
                -- Комиссия, зафиксированная в брони при выдаче (по ставке на тот момент).
                COALESCE(sum(r.commission_amount), 0),

                -- Из них подтверждённые админом: отчёт заведения показывает их
                -- отдельной строкой, чтобы было видно, откуда взялась выдача без кода.
                count(*) FILTER (WHERE r.dispute_resolved_at IS NOT NULL),
                COALESCE(sum(r.commission_amount) FILTER (WHERE r.dispute_resolved_at IS NOT NULL), 0),
                COALESCE(sum(r.total_price) FILTER (WHERE r.dispute_resolved_at IS NOT NULL), 0)
            FROM reservations r
            JOIN offers o ON o.id = r.offer_id
            WHERE r.status = 'picked_up'
            GROUP BY 1, 2
            SQL);
    }

    /**
     * Возвращаем заготовки без строк — с теми же колонками, поэтому хватает OR REPLACE.
     */
    public function down(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_partner_daily AS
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

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_partner_publish_days AS
            SELECT NULL::bigint AS partner_id, NULL::date AS day, NULL::bigint AS offers
            WHERE false
            SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE VIEW metrics_buyer_daily_pickups AS
            SELECT NULL::bigint AS user_id, NULL::date AS day, NULL::bigint AS pickups
            WHERE false
            SQL);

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
};

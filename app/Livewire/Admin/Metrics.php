<?php

namespace App\Livewire\Admin;

use App\Models\Partner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Метрики за период. Читает SQL-представления (миграция create_metrics_views):
 * здесь только суммы за период и пороги из конфига.
 *
 * Доли считаются из сумм за период (sum(units_reserved) / sum(units_published)),
 * а не как среднее дневных долей: день с одним офером не должен весить
 * столько же, сколько день с сотней.
 */
#[Title('Метрики')]
class Metrics extends Component
{
    // Период — дни по Бишкеку, включительно. По умолчанию — последние 30 дней.
    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('viewReports', Partner::class);

        [$from, $to] = $this->period();
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    /**
     * Границы периода. Неверные даты или перевёрнутый период — последние 30 дней,
     * чтобы испорченная ссылка не роняла страницу.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    #[Computed]
    public function period(): array
    {
        $from = self::date($this->from);
        $to = self::date($this->to);

        if ($from === null || $to === null || $from->greaterThan($to)) {
            return [today()->subDays(29), today()];
        }

        return [$from, $to];
    }

    /**
     * Суммы metrics_partner_daily за период по всем заведениям.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function totals(): array
    {
        $row = $this->daily()
            ->selectRaw('coalesce(sum(offers_published), 0) as offers_published')
            ->selectRaw('coalesce(sum(units_published), 0) as units_published')
            ->selectRaw('coalesce(sum(reservations), 0) as reservations')
            ->selectRaw('coalesce(sum(units_reserved), 0) as units_reserved')
            ->selectRaw('coalesce(sum(picked_up), 0) as picked_up')
            ->selectRaw('coalesce(sum(units_picked_up), 0) as units_picked_up')
            ->selectRaw('coalesce(sum(no_show), 0) as no_show')
            ->selectRaw('coalesce(sum(gmv), 0) as gmv')
            ->selectRaw('coalesce(sum(commission), 0) as commission')
            ->first();

        return array_map(intval(...), (array) $row);
    }

    /**
     * Активные заведения: публиковали оферы не меньше active_partner_days
     * разных дней за active_partner_period_days дней, заканчивающихся концом периода.
     */
    #[Computed]
    public function activePartners(): int
    {
        $to = $this->period()[1];
        $days = config('foodrescue.metrics.active_partner_period_days');

        $partners = DB::table('metrics_partner_publish_days')
            ->whereBetween('day', [$to->subDays($days - 1)->toDateString(), $to->toDateString()])
            ->groupBy('partner_id')
            ->havingRaw('count(distinct day) >= ?', [config('foodrescue.metrics.active_partner_days')])
            ->select('partner_id');

        return DB::query()->fromSub($partners, 'p')->count();
    }

    /**
     * Повторные покупатели: не меньше repeat_buyer_pickups выдач
     * за repeat_buyer_period_days дней, заканчивающихся концом периода.
     */
    #[Computed]
    public function repeatBuyers(): int
    {
        $to = $this->period()[1];
        $days = config('foodrescue.metrics.repeat_buyer_period_days');

        $buyers = DB::table('metrics_buyer_daily_pickups')
            ->whereBetween('day', [$to->subDays($days - 1)->toDateString(), $to->toDateString()])
            ->groupBy('user_id')
            ->havingRaw('sum(pickups) >= ?', [config('foodrescue.metrics.repeat_buyer_pickups')])
            ->select('user_id');

        return DB::query()->fromSub($buyers, 'b')->count();
    }

    /**
     * Надёжность заведений за период: доли неявок, споров и отмен заведением
     * от его броней. Отмены после начала окна выдачи — отдельно: так заведение
     * может взять деньги и вместо кода отменить бронь, и тогда нет ни комиссии,
     * ни спора. Сверху — заведения с наибольшим числом броней.
     *
     * @return Collection<int, \stdClass>
     */
    #[Computed]
    public function reliability(): Collection
    {
        return $this->daily()
            ->join('partners as p', 'p.id', '=', 'm.partner_id')
            ->groupBy('m.partner_id', 'p.name')
            ->select('m.partner_id', 'p.name')
            ->selectRaw('sum(m.reservations) as reservations')
            ->selectRaw('sum(m.picked_up) as picked_up')
            ->selectRaw('sum(m.no_show) as no_show')
            ->selectRaw('sum(m.disputes_opened) as disputes_opened')
            ->selectRaw('sum(m.cancelled_by_partner) as cancelled_by_partner')
            ->selectRaw('sum(m.cancelled_by_partner_after_start) as cancelled_by_partner_after_start')
            ->selectRaw('sum(m.not_given) as not_given')
            ->orderByDesc('reservations')
            ->orderBy('p.name')
            ->get();
    }

    private function daily(): Builder
    {
        [$from, $to] = $this->period();

        return DB::table('metrics_partner_daily as m')
            ->whereBetween('m.day', [$from->toDateString(), $to->toDateString()]);
    }

    private static function date(string $value): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        // createFromFormat «исправляет» 2026-02-31 в 3 марта — такие даты не принимаем.
        return $date !== null && $date->format('Y-m-d') === $value ? $date : null;
    }
}

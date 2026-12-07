<?php

namespace App\Livewire\Admin;

use App\Models\Partner;
use App\Support\ReportMonth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Отчёт по комиссии за месяц по каждому заведению. Читает представление
 * commission_monthly: месяц там — учётная дата, выдача по спору попадает
 * в месяц разбора.
 */
#[Title('Комиссия')]
class Commission extends Component
{
    #[Url]
    public string $month = '';

    public function mount(): void
    {
        $this->authorize('viewReports', Partner::class);

        $this->month = ReportMonth::parse($this->month)->format('Y-m');
    }

    #[Computed]
    public function monthStart(): CarbonImmutable
    {
        return ReportMonth::parse($this->month);
    }

    /**
     * @return Collection<int, \stdClass>
     */
    #[Computed]
    public function rows(): Collection
    {
        return self::query($this->monthStart())->get();
    }

    /**
     * Строки отчёта с названием заведения. Общий запрос для экрана и CSV.
     */
    public static function query(CarbonImmutable $month): Builder
    {
        return DB::table('commission_monthly as c')
            ->join('partners as p', 'p.id', '=', 'c.partner_id')
            ->where('c.month', $month->toDateString())
            ->orderBy('p.name')
            ->select('c.*', 'p.name as partner_name', 'p.commission_rate_bp');
    }
}

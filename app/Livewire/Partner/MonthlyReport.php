<?php

namespace App\Livewire\Partner;

use App\Models\Partner;
use App\Support\ReportMonth;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Отчёт заведения за месяц: сколько выдано, на какую сумму, комиссия.
 * Те же цифры, что у админа (представление commission_monthly), но только
 * своё заведение. Выдачи, подтверждённые админом по спору, — отдельной строкой:
 * они относятся к месяцу разбора, и заведению важно понимать, откуда они.
 */
#[Title('Отчёт за месяц')]
class MonthlyReport extends Component
{
    #[Url]
    public string $month = '';

    public function mount(): void
    {
        $this->month = ReportMonth::parse($this->month)->format('Y-m');
    }

    #[Computed]
    public function partner(): Partner
    {
        return Auth::user()->partner;
    }

    #[Computed]
    public function monthStart(): CarbonImmutable
    {
        return ReportMonth::parse($this->month);
    }

    /**
     * Строка представления за месяц или нули, если выдач не было.
     *
     * @return array{pickups: int, gmv: int, commission: int, pickups_via_dispute: int, commission_via_dispute: int, gmv_via_dispute: int}
     */
    #[Computed]
    public function totals(): array
    {
        $row = DB::table('commission_monthly')
            ->where('partner_id', $this->partner()->id)
            ->where('month', $this->monthStart()->toDateString())
            ->first();

        return [
            'pickups' => (int) ($row->pickups ?? 0),
            'gmv' => (int) ($row->gmv ?? 0),
            'commission' => (int) ($row->commission ?? 0),
            'pickups_via_dispute' => (int) ($row->pickups_via_dispute ?? 0),
            'commission_via_dispute' => (int) ($row->commission_via_dispute ?? 0),
            'gmv_via_dispute' => (int) ($row->gmv_via_dispute ?? 0),
        ];
    }
}

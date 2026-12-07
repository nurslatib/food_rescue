<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\Commission;
use App\Models\Partner;
use App\Support\Money;
use App\Support\Percent;
use App\Support\ReportMonth;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Отчёт по комиссии за месяц в CSV для Excel с русской локалью:
 * разделитель «;», в начале файла пометка UTF-8 (BOM), суммы вида «1234,50».
 */
class CommissionCsvController extends Controller
{
    public function __invoke(string $month): StreamedResponse
    {
        Gate::authorize('viewReports', Partner::class);

        $monthStart = ReportMonth::parse($month);
        $rows = Commission::query($monthStart)->get();

        return response()->streamDownload(function () use ($rows, $monthStart) {
            // php://output открывается всегда; проверка — для статического анализа.
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('Не удалось открыть php://output.');
            fwrite($out, "\u{FEFF}");

            fputcsv($out, [
                __('Месяц'), __('ID заведения'), __('Заведение'), __('Ставка, %'),
                __('Выдач'), __('Сумма выдач, сом'), __('Комиссия, сом'),
                __('Выдач по спорам'), __('Сумма выдач по спорам, сом'), __('Комиссия по спорам, сом'),
            ], ';', escape: '');

            foreach ($rows as $row) {
                fputcsv($out, [
                    $monthStart->format('Y-m'),
                    $row->partner_id,
                    self::text($row->partner_name),
                    Percent::fromBasisPoints((int) $row->commission_rate_bp),
                    $row->pickups,
                    Money::forCsv((int) $row->gmv),
                    Money::forCsv((int) $row->commission),
                    $row->pickups_via_dispute,
                    Money::forCsv((int) $row->gmv_via_dispute),
                    Money::forCsv((int) $row->commission_via_dispute),
                ], ';', escape: '');
            }

            fclose($out);
        }, 'commission-'.$monthStart->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Защита от формул в ячейках: текст, который начинается с = + - @ (или
     * с табуляции и перевода строки), Excel может выполнить как формулу.
     * Апостроф в начале заставляет считать ячейку текстом.
     */
    public static function text(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}

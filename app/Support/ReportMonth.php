<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Месяц отчёта в адресе страницы: «2026-12». Неверное значение — текущий месяц,
 * чтобы испорченная ссылка не роняла страницу.
 */
class ReportMonth
{
    /**
     * 1-е число месяца в таймзоне приложения.
     */
    public static function parse(?string $month): CarbonImmutable
    {
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return CarbonImmutable::createFromFormat('!Y-m', $month);
        }

        return CarbonImmutable::now()->startOfMonth();
    }
}

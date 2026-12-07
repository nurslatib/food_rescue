<?php

namespace App\Support;

/**
 * Проценты для экрана. float здесь только для вывода, к деньгам он отношения не имеет.
 */
class Percent
{
    /**
     * Доля в процентах: 1 из 8 → «12,5 %». Если делить не на что — «—»,
     * а не 0 %: «нет данных» и «ноль» — разные вещи.
     */
    public static function of(int $part, int $whole): string
    {
        if ($whole === 0) {
            return '—';
        }

        return number_format($part * 100 / $whole, 1, ',', '')."\u{00A0}%";
    }

    /**
     * Ставка комиссии: 1200 б. п. → «12», 1250 → «12,5».
     */
    public static function fromBasisPoints(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',');
    }
}

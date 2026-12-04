<?php

namespace App\Support;

/**
 * Расстояние для витрины. Здесь float допустим: это не деньги,
 * а приблизительная величина для сортировки и подписи.
 */
class Distance
{
    /**
     * 0.348 → «350 м», 1.24 → «1,2 км», 12.6 → «13 км».
     */
    public static function format(float $km): string
    {
        if ($km < 1) {
            // Округляем до 10 метров: точнее всё равно не знаем, где стоит покупатель.
            $meters = max(10, (int) round($km * 100) * 10);

            return $meters."\u{00A0}".__('м');
        }

        $text = $km < 10
            ? str_replace('.', ',', (string) round($km, 1))
            : (string) (int) round($km);

        return $text."\u{00A0}".__('км');
    }
}

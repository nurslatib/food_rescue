<?php

namespace App\Support;

/**
 * Деньги в приложении хранятся целыми числами в тыйынах (1 сом = 100 тыйын).
 * Этот класс — единственное место, где тыйыны превращаются в текст для экрана.
 */
class Money
{
    /**
     * 15050 → «150,50 сом», 15000 → «150 сом», 125000 → «1 250 сом».
     */
    public static function format(int $tyiyn): string
    {
        $sign = $tyiyn < 0 ? '-' : '';
        $tyiyn = abs($tyiyn);

        // Делим целочисленно, чтобы не связываться с float и его округлением.
        $som = intdiv($tyiyn, 100);
        $rest = $tyiyn % 100;

        $text = $sign.self::groupThousands($som);

        if ($rest > 0) {
            $text .= ','.str_pad((string) $rest, 2, '0', STR_PAD_LEFT);
        }

        return $text."\u{00A0}".__('сом');
    }

    /**
     * Сумма из поля формы в тыйыны: «150» → 15000, «150,5» → 15050, «1 250.75» → 125075.
     * Возвращает null, если строка не похожа на сумму. Строку разбираем
     * сами, без float: (float) «0,29» * 100 даёт 28.999…, а не 29.
     */
    public static function parse(?string $input): ?int
    {
        // Пробелы (в том числе неразрывные) разрешаем как разделители тысяч.
        $input = preg_replace('/[\s\x{00A0}]+/u', '', (string) $input);

        if (! preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/', $input, $matches)) {
            return null;
        }

        $som = (int) $matches[1];
        $tyiyn = (int) str_pad($matches[2] ?? '0', 2, '0');

        return $som * 100 + $tyiyn;
    }

    /**
     * Тыйыны в значение для поля формы: 15000 → «150», 15050 → «150,50».
     * В отличие от format(), без пробелов и «сом», чтобы parse() понял его обратно.
     */
    public static function toInput(int $tyiyn): string
    {
        $rest = $tyiyn % 100;

        return intdiv($tyiyn, 100).($rest > 0 ? ','.str_pad((string) $rest, 2, '0', STR_PAD_LEFT) : '');
    }

    /**
     * Сумма для CSV: 123450 → «1234,50». Всегда два знака после запятой
     * и без пробелов — так русский Excel распознаёт ячейку как число.
     */
    public static function forCsv(int $tyiyn): string
    {
        $sign = $tyiyn < 0 ? '-' : '';
        $tyiyn = abs($tyiyn);

        return $sign.intdiv($tyiyn, 100).','.str_pad((string) ($tyiyn % 100), 2, '0', STR_PAD_LEFT);
    }

    /**
     * 1250 → «1 250». Разделитель — неразрывный пробел, чтобы сумма не переносилась.
     */
    private static function groupThousands(int $number): string
    {
        $digits = (string) $number;
        $groups = [];

        while (strlen($digits) > 3) {
            array_unshift($groups, substr($digits, -3));
            $digits = substr($digits, 0, -3);
        }

        array_unshift($groups, $digits);

        return implode("\u{00A0}", $groups);
    }
}

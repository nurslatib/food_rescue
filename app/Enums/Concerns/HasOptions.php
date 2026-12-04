<?php

namespace App\Enums\Concerns;

/**
 * Варианты для <select>: значение => подпись на языке интерфейса.
 * Enum должен иметь метод label().
 */
trait HasOptions
{
    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}

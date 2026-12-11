<?php

namespace App\Support;

/**
 * Границы Бишкека с запасом (config foodrescue.map.bounds). Координаты приходят
 * из браузера: за городом расстояние до заведений бессмысленно.
 */
class CityBounds
{
    public static function contains(float $lat, float $lng): bool
    {
        $bounds = config('foodrescue.map.bounds');

        return $lat >= $bounds['south'] && $lat <= $bounds['north']
            && $lng >= $bounds['west'] && $lng <= $bounds['east'];
    }
}

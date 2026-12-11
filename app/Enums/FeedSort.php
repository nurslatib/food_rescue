<?php

namespace App\Enums;

use App\Models\Offer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Сортировка ленты. Значение приходит из URL, поэтому принимаем только
 * известные варианты: всё остальное — сортировка по умолчанию.
 */
enum FeedSort: string
{
    case Soonest = 'soonest';
    case Discount = 'discount';
    case Nearest = 'nearest';

    /**
     * По умолчанию: с координатами покупателя — ближайшие, без них — по времени выдачи
     * (расстояние от центра города покупателю ничего не говорит).
     */
    public static function default(bool $located): self
    {
        return $located ? self::Nearest : self::Soonest;
    }

    /**
     * Значение из URL → сортировка. Неизвестное значение и «ближайшие»
     * без координат превращаются в сортировку по умолчанию.
     */
    public static function fromInput(?string $value, bool $located): self
    {
        $sort = self::tryFrom((string) $value);

        if ($sort === null || ($sort === self::Nearest && ! $located)) {
            return self::default($located);
        }

        return $sort;
    }

    /**
     * Варианты для select. «Ближайшие» — только когда есть координаты.
     *
     * @return array<string, string>
     */
    public static function options(bool $located): array
    {
        $cases = $located ? self::cases() : [self::Soonest, self::Discount];

        return collect($cases)->mapWithKeys(fn (self $sort) => [$sort->value => $sort->label()])->all();
    }

    public function label(): string
    {
        return match ($this) {
            self::Soonest => __('Сначала скоро'),
            self::Discount => __('Сначала большая скидка'),
            self::Nearest => __('Сначала ближайшие'),
        };
    }

    /**
     * Порядок в запросе. Последний ключ — id: при равных значениях порядок
     * не прыгает между запросами. Нужна колонка distance_km (скоуп withDistanceFrom).
     *
     * @param  Builder<Offer>  $query
     */
    public function apply(Builder $query): void
    {
        match ($this) {
            self::Soonest => $query->orderBy('offers.pickup_start'),
            // Скидка в долях, numeric — точная арифметика без float.
            self::Discount => $query->orderByRaw('(offers.original_price - offers.price)::numeric / offers.original_price desc'),
            self::Nearest => $query->orderBy('distance_km'),
        };

        $query->orderBy('offers.id');
    }
}

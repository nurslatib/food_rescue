<?php

namespace App\Models;

use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use Carbon\CarbonImmutable;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Предложение заведения: сюрприз-бокс или конкретный товар.
 * Цены — в тыйынах.
 *
 * @property int $id
 * @property int $partner_id
 * @property OfferKind $kind
 * @property string $title
 * @property string|null $description
 * @property int $original_price
 * @property int $price
 * @property int $quantity_total
 * @property int $quantity_available
 * @property CarbonImmutable $pickup_start
 * @property CarbonImmutable $pickup_end
 * @property CarbonImmutable|null $best_before
 * @property OfferStatus $status
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
// partner_id, quantity_available и статус выставляют Actions, а не форма.
#[Fillable([
    'kind', 'title', 'description', 'original_price', 'price',
    'quantity_total', 'pickup_start', 'pickup_end', 'best_before',
])]
class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => OfferKind::class,
            'status' => OfferStatus::class,
            'original_price' => 'integer',
            'price' => 'integer',
            'quantity_total' => 'integer',
            'quantity_available' => 'integer',
            'pickup_start' => 'datetime',
            'pickup_end' => 'datetime',
            'best_before' => 'date',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * Снять с продажи можно, пока офер продаётся (или распродан) и окно выдачи не закончилось.
     */
    public function isCancellable(): bool
    {
        return in_array($this->status, [OfferStatus::Active, OfferStatus::SoldOut], true)
            && $this->pickup_end->isFuture();
    }

    /**
     * Скидка в процентах для витрины, округлённая вниз:
     * лучше показать 33%, чем пообещать 34%.
     */
    public function discountPercent(): int
    {
        return intdiv(($this->original_price - $this->price) * 100, $this->original_price);
    }
}

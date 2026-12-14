<?php

namespace App\Models;

use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Enums\PartnerStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Предложение заведения: сюрприз-бокс или конкретный товар.
 * Цены — в тыйынах.
 *
 * @property int $id
 * @property int $partner_id
 * @property int|null $product_id
 * @property OfferKind $kind
 * @property string $title
 * @property string|null $description
 * @property string|null $image_path
 * @property string|null $thumb_path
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
// partner_id, product_id, фото, quantity_available и статус выставляют Actions, а не форма.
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
     * Товар каталога, из которого создан офер. Только для оферов-товаров,
     * и не у всех: старые item-оферы созданы до каталога.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        // chaperone(): у загруженных броней сразу проставляется обратная связь offer,
        // и политика viewBuyerPhone не делает отдельный запрос на каждую бронь.
        return $this->hasMany(Reservation::class)->chaperone();
    }

    /**
     * Оферы, которые покупатель может забронировать прямо сейчас:
     * активные, с остатком, окно не закончилось, срок годности не истёк,
     * заведение одобрено. То же правило для одного офера — isReservable() ниже:
     * меняете одно — меняйте и другое (их согласованность проверяет тест).
     *
     * @param  Builder<Offer>  $query
     */
    #[Scope]
    protected function visibleToBuyers(Builder $query): void
    {
        $query->where('offers.status', OfferStatus::Active)
            ->where('offers.quantity_available', '>', 0)
            ->where('offers.pickup_end', '>', now())
            ->where(fn (Builder $query) => $query
                ->where('offers.kind', '!=', OfferKind::Item)
                ->orWhere('offers.best_before', '>=', today()->toDateString()))
            ->whereRelation('partner', 'status', PartnerStatus::Active);
    }

    /**
     * Можно ли забронировать этот офер прямо сейчас. Правило то же, что
     * в скоупе visibleToBuyers(). Окончательно его проверяет ReserveOffer
     * под блокировкой строки. Нужна загруженная связь partner.
     */
    public function isReservable(): bool
    {
        return $this->status === OfferStatus::Active
            && $this->quantity_available > 0
            && $this->pickup_end->isFuture()
            // Товар с истёкшим сроком не продаём ни при каких условиях.
            && ($this->kind !== OfferKind::Item || ! $this->best_before->lessThan(today()))
            && $this->partner->isActive();
    }

    /**
     * Добавляет колонку distance_km — расстояние до заведения по формуле
     * гаверсинуса (радиус Земли 6371 км). Координаты передаются параметрами,
     * а не вклеиваются в SQL, поэтому подставить в запрос чужой код нельзя.
     *
     * @param  Builder<Offer>  $query
     */
    #[Scope]
    protected function withDistanceFrom(Builder $query, float $lat, float $lng): void
    {
        $query->join('partners', 'partners.id', '=', 'offers.partner_id')
            ->select('offers.*')
            ->selectRaw(
                '2 * 6371 * asin(sqrt('
                .'power(sin(radians(partners.lat - ?) / 2), 2)'
                .' + cos(radians(?)) * cos(radians(partners.lat))'
                .' * power(sin(radians(partners.lng - ?) / 2), 2)'
                .')) as distance_km',
                [$lat, $lat, $lng],
            );
    }

    /**
     * «Осталось мало»: 0 < остаток <= low_stock_threshold. Тогда остаток
     * выделяется красным — и бейджем в ленте, и иконкой на странице.
     */
    public function isLowStock(): bool
    {
        return $this->quantity_available > 0
            && $this->quantity_available <= config('foodrescue.low_stock_threshold');
    }

    /**
     * Можно ли забрать прямо сейчас: pickup_start <= now < pickup_end.
     * То же условие, что у фильтра «Забрать сейчас» в ленте.
     */
    public function isPickupNow(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->pickup_start->lessThanOrEqualTo($now) && $this->pickup_end->greaterThan($now);
    }

    /**
     * Подпись окна выдачи — одна для ленты, страницы предложения и «Моих броней»:
     * - окно уже идёт: «Сейчас · до 21:00», «Сейчас · до 17:11 завтра»;
     * - окно в один день: «Сегодня 19:00–21:00», «Завтра 09:00–10:00», «16 декабря 19:00–21:00»;
     * - окно переходит через полночь: «13 дек 17:11 – 14 дек 17:11» — обе даты,
     *   иначе «Сегодня 17:11–17:11» читалось бы как пустое окно.
     */
    public function pickupWindowLabel(?CarbonInterface $now = null): string
    {
        $now ??= now();

        if ($this->isPickupNow($now)) {
            return __('Сейчас · до :time', ['time' => $this->pickupEndLabel($now)]);
        }

        if (! $this->pickup_start->isSameDay($this->pickup_end)) {
            return $this->pickup_start->translatedFormat('j M H:i').' – '.$this->pickup_end->translatedFormat('j M H:i');
        }

        $time = $this->pickup_start->format('H:i').'–'.$this->pickup_end->format('H:i');

        return match (true) {
            $this->pickup_start->isSameDay($now) => __('Сегодня :time', ['time' => $time]),
            $this->pickup_start->isSameDay($now->copy()->addDay()) => __('Завтра :time', ['time' => $time]),
            default => $this->pickup_start->translatedFormat('j F').' '.$time,
        };
    }

    /**
     * Конец окна для фразы «до …»: «21:00», «17:11 завтра», «17:11, 16 дек».
     * День добавляем, только если окно кончается не сегодня.
     */
    public function pickupEndLabel(?CarbonInterface $now = null): string
    {
        $now ??= now();
        $time = $this->pickup_end->format('H:i');

        return match (true) {
            $this->pickup_end->isSameDay($now) => $time,
            $this->pickup_end->isSameDay($now->copy()->addDay()) => __(':time завтра', ['time' => $time]),
            default => $time.', '.$this->pickup_end->translatedFormat('j M'),
        };
    }

    /**
     * Остановить продажу можно, только пока офер продаётся и окно выдачи не закончилось.
     * Распроданный — нельзя: из ленты он и так скрыт, а sold_out — финальный статус
     * «всё разобрали», и cancelled исказил бы метрики.
     */
    public function canStopSales(): bool
    {
        return $this->status === OfferStatus::Active
            && $this->pickup_end->isFuture();
    }

    /**
     * Фото для карточки офера: снимок фото товара, иначе картинка по типу заведения.
     * У сюрприз-бокса всегда картинка по типу: состав заранее неизвестен,
     * фото конкретного товара обманывало бы покупателя. Нужна загруженная связь partner.
     */
    public function imageUrl(): string
    {
        return $this->photoUrl($this->image_path) ?? $this->partner->type->defaultImageUrl();
    }

    /**
     * Миниатюра для ленты — по тем же правилам, что imageUrl().
     */
    public function thumbUrl(): string
    {
        return $this->photoUrl($this->thumb_path) ?? $this->partner->type->defaultImageUrl();
    }

    /**
     * Alt-текст: для фото — название офера. Картинка по умолчанию — декоративная иконка
     * типа, тип и так написан рядом текстом, поэтому alt пустой: читалка экрана её пропустит.
     */
    public function imageAlt(): string
    {
        return $this->hasPhoto() ? $this->title : '';
    }

    public function hasPhoto(): bool
    {
        return $this->kind === OfferKind::Item && $this->image_path !== null;
    }

    private function photoUrl(?string $path): ?string
    {
        if (! $this->hasPhoto() || $path === null) {
            return null;
        }

        return Storage::disk(config('foodrescue.media.disk'))->url($path);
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

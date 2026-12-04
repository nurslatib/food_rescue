<?php

namespace App\Livewire;

use App\Enums\District;
use App\Enums\PartnerType;
use App\Models\Offer;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Лента оферов для покупателей и гостей, отсортированная по расстоянию.
 * Фильтры живут в URL, чтобы ссылкой с фильтрами можно было поделиться.
 */
#[Title('Предложения')]
#[Layout('layouts::public')]
class Feed extends Component
{
    #[Url]
    public string $type = '';

    #[Url]
    public string $district = '';

    #[Url(as: 'now')]
    public bool $pickupNow = false;

    #[Url]
    public string $view = 'list';

    // Координаты покупателя. Пока браузер их не дал — центр Бишкека.
    // #[Locked]: с клиента их напрямую не поменять, только через setLocation() с проверкой.
    #[Locked]
    public float $lat;

    #[Locked]
    public float $lng;

    #[Locked]
    public bool $located = false;

    public function mount(): void
    {
        $this->lat = config('foodrescue.map.default_lat');
        $this->lng = config('foodrescue.map.default_lng');
    }

    /**
     * Вызывается из браузера, когда пользователь разрешил геолокацию.
     * Значения приходят от клиента, поэтому проверяем их. Если точка вне
     * Бишкека (с запасом), расстояние до заведений бессмысленно — считаем от центра.
     */
    public function setLocation(float $lat, float $lng): void
    {
        $bounds = config('foodrescue.map.bounds');

        $inCity = $lat >= $bounds['south'] && $lat <= $bounds['north']
            && $lng >= $bounds['west'] && $lng <= $bounds['east'];

        $this->lat = $inCity ? $lat : config('foodrescue.map.default_lat');
        $this->lng = $inCity ? $lng : config('foodrescue.map.default_lng');
        $this->located = $inCity;
    }

    /**
     * @return Collection<int, Offer>
     */
    #[Computed]
    public function offers(): Collection
    {
        return Offer::query()
            ->visibleToBuyers()
            ->withDistanceFrom($this->lat, $this->lng)
            ->with('partner')
            ->when(PartnerType::tryFrom($this->type), fn ($query, $type) => $query->where('partners.type', $type))
            ->when(District::tryFrom($this->district), fn ($query, $district) => $query->where('partners.district', $district))
            ->when($this->pickupNow, fn ($query) => $query->where('offers.pickup_start', '<=', now()))
            ->orderBy('distance_km')
            ->limit(config('foodrescue.feed.limit'))
            ->get();
    }

    /**
     * Точки для карты. Текст подписей экранирует JS (textContent), здесь только данные.
     *
     * @return list<array<string, mixed>>
     */
    public function mapPoints(): array
    {
        return $this->offers
            ->map(fn (Offer $offer) => [
                'lat' => $offer->partner->lat,
                'lng' => $offer->partner->lng,
                'partner' => $offer->partner->name,
                'title' => $offer->title,
                'price' => Money::format($offer->price),
                'url' => route('offers.show', $offer),
            ])
            ->values()
            ->all();
    }

    public function resetFilters(): void
    {
        $this->reset('type', 'district', 'pickupNow');
    }

    /**
     * @return array<string, string>
     */
    public function types(): array
    {
        return collect(PartnerType::cases())->mapWithKeys(fn (PartnerType $t) => [$t->value => $t->label()])->all();
    }

    /**
     * @return array<string, string>
     */
    public function districts(): array
    {
        return collect(District::cases())->mapWithKeys(fn (District $d) => [$d->value => $d->label()])->all();
    }
}

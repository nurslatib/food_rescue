<?php

namespace App\Livewire;

use App\Enums\District;
use App\Enums\FeedSort;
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
 * Лента оферов для покупателей и гостей. Фильтры и сортировка живут в URL,
 * чтобы ссылкой с ними можно было поделиться; значения из URL проверяем.
 * Сортировка по умолчанию — FeedSort::default(): с координатами ближайшие, без них — по времени.
 *
 * @property-read Collection<int, Offer> $offers вычисляемое свойство, см. offers()
 */
#[Title('Предложения')]
#[Layout('layouts::buyer')]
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

    // Пусто — сортировка по умолчанию (зависит от того, есть ли координаты).
    #[Url]
    public string $sort = '';

    // Координаты покупателя. Пока браузер их не дал — центр Бишкека.
    // #[Locked]: с клиента их напрямую не поменять, только через setLocation() с проверкой.
    #[Locked]
    public float $lat;

    #[Locked]
    public float $lng;

    #[Locked]
    public bool $located = false;

    // Геолокацию дали, но точка вне Бишкека: сортируем от центра и говорим об этом.
    #[Locked]
    public bool $outsideCity = false;

    public function mount(): void
    {
        $this->lat = config('foodrescue.map.default_lat');
        $this->lng = config('foodrescue.map.default_lng');

        $this->normalizeFilters();
    }

    /**
     * Любое свойство из URL или от клиента — снова через проверку.
     */
    public function updated(): void
    {
        $this->normalizeFilters();
    }

    /**
     * Фильтры из URL: неизвестные значения сбрасываем, а не передаём в запрос.
     */
    private function normalizeFilters(): void
    {
        $this->type = PartnerType::tryFrom($this->type)->value ?? '';
        $this->district = District::tryFrom($this->district)->value ?? '';
        $this->view = in_array($this->view, ['list', 'map'], true) ? $this->view : 'list';
        $this->sort = FeedSort::tryFrom($this->sort)->value ?? '';
    }

    /**
     * Действующая сортировка: «ближайшие» без координат превращаются в сортировку по умолчанию.
     */
    public function sortOrder(): FeedSort
    {
        return FeedSort::fromInput($this->sort, $this->located);
    }

    /**
     * Фильтры ленты для ссылок: карточка передаёт их на страницу предложения,
     * чтобы «← Все предложения» вернул ленту в том же виде.
     *
     * @return array<string, string>
     */
    public function filterQuery(): array
    {
        return array_filter([
            'type' => $this->type,
            'district' => $this->district,
            'now' => $this->pickupNow ? '1' : '',
            'sort' => $this->sort,
            'view' => $this->view === 'list' ? '' : $this->view,
        ]);
    }

    /**
     * То же, что filterQuery(), но из чужих данных (адресная строка страницы предложения):
     * только известные ключи и значения.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, string>
     */
    public static function sanitizeQuery(array $query): array
    {
        $value = fn (string $key) => is_string($query[$key] ?? null) ? $query[$key] : '';

        return array_filter([
            'type' => PartnerType::tryFrom($value('type'))->value ?? '',
            'district' => District::tryFrom($value('district'))->value ?? '',
            'now' => $value('now') === '1' ? '1' : '',
            'sort' => FeedSort::tryFrom($value('sort'))->value ?? '',
            'view' => $value('view') === 'map' ? 'map' : '',
        ]);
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
        $this->outsideCity = ! $inCity;
    }

    /**
     * @return Collection<int, Offer>
     */
    #[Computed]
    public function offers(): Collection
    {
        $query = Offer::query()
            ->visibleToBuyers()
            ->withDistanceFrom($this->lat, $this->lng)
            ->with('partner')
            ->when(PartnerType::tryFrom($this->type), fn ($query, $type) => $query->where('partners.type', $type))
            ->when(District::tryFrom($this->district), fn ($query, $district) => $query->where('partners.district', $district))
            // «Забрать сейчас»: pickup_start <= now < pickup_end. Вторую половину уже даёт visibleToBuyers().
            ->when($this->pickupNow, fn ($query) => $query->where('offers.pickup_start', '<=', now()));

        $this->sortOrder()->apply($query);

        return $query->limit(config('foodrescue.feed.limit'))->get();
    }

    /**
     * Точки для карты. Текст подписей экранирует JS (textContent), здесь только данные.
     *
     * @return array<int, array<string, mixed>>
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
        $this->reset('type', 'district', 'pickupNow', 'sort');
    }
}

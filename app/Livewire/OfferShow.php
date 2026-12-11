<?php

namespace App\Livewire;

use App\Actions\Reservations\ReserveOffer;
use App\Enums\ReserveBlockReason;
use App\Livewire\Concerns\RateLimitsActions;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use App\Support\CityBounds;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

// immersive: на телефоне без шапки и нижнего меню — у страницы своя кнопка «Назад» и панель брони.
#[Layout('layouts::buyer', ['immersive' => true])]
class OfferShow extends Component
{
    use RateLimitsActions;

    public Offer $offer;

    public int $quantity = 1;

    /**
     * Фильтры ленты, с которых пришёл покупатель: «← Все предложения» вернёт их.
     *
     * @var array<string, string>
     */
    #[Locked]
    public array $back = [];

    // Расстояние до заведения, если браузер дал координаты в Бишкеке. Пишет только setLocation().
    #[Locked]
    public ?float $distanceKm = null;

    public function mount(Offer $offer): void
    {
        $this->offer = $offer->load('partner');

        $this->authorize('view', $this->offer);

        $this->back = Feed::sanitizeQuery(request()->query());
    }

    /**
     * Вызывается из браузера, когда пользователь разрешил геолокацию.
     * Координаты от клиента — проверяем; за городом расстояние не показываем.
     */
    public function setLocation(float $lat, float $lng): void
    {
        $this->distanceKm = CityBounds::contains($lat, $lng)
            ? (float) Offer::query()->withDistanceFrom($lat, $lng)->whereKey($this->offer->id)->value('distance_km')
            : null;
    }

    public function reserve(ReserveOffer $reserveOffer): void
    {
        if (Auth::guest()) {
            // После входа покупатель вернётся сюда же.
            session()->put('url.intended', route('offers.show', $this->offer));
            $this->redirectRoute('login', navigate: true);

            return;
        }

        $this->authorize('reserve', $this->offer);
        $this->rateLimit('reserve', 'reservation');

        $reserveOffer->handle(Auth::user(), $this->offer, $this->quantity);

        session()->flash('status', __('Готово! Покажите код выдачи в заведении.'));

        $this->redirectRoute('reservations.index', navigate: true);
    }

    /**
     * Почему бронировать нельзя (null — можно). Те же проверки, что в ReserveOffer.
     */
    #[Computed]
    public function blockReason(): ?ReserveBlockReason
    {
        /** @var User|null $user */
        $user = Auth::user();

        return app(ReserveOffer::class)->blockReason($user, $this->offer);
    }

    public function maxQuantity(): int
    {
        return max(1, min(config('foodrescue.reservation.max_quantity_per_reservation'), $this->offer->quantity_available));
    }

    /**
     * Сумма на кнопке для каждого количества: «150 сом», «300 сом».
     * Степпер меняет количество без запроса к серверу, поэтому подписи готовим заранее.
     *
     * @return array<int, string>
     */
    public function totalLabels(): array
    {
        return collect(range(1, $this->maxQuantity()))
            ->mapWithKeys(fn (int $n) => [$n => Money::format($this->offer->price * $n)])
            ->all();
    }

    /**
     * «Выдача начнётся через 2 часа» / «Выдача идёт, до 21:00» / «Выдача закончилась».
     */
    public function pickupNote(): string
    {
        return match (true) {
            $this->offer->pickup_start->isFuture() => __('Выдача начнётся :diff', ['diff' => $this->offer->pickup_start->diffForHumans()]),
            $this->offer->pickup_end->isFuture() => __('Выдача идёт, до :time', ['time' => $this->offer->pickup_end->format('H:i')]),
            default => __('Выдача закончилась'),
        };
    }

    /**
     * Строка под кнопкой: до какого времени можно отменить бронь, если сделать её сейчас.
     * Срок считает то же правило, что у готовой брони (Reservation::cancelDeadline).
     */
    public function cancelNote(): string
    {
        $until = Reservation::cancelDeadline($this->offer, CarbonImmutable::now());

        return $until->equalTo($this->offer->pickup_start)
            ? __('Отменить можно до начала выдачи — до :time', ['time' => $until->format('H:i')])
            : __('Отменить можно в первые :minutes мин после брони — до :time', [
                'minutes' => config('foodrescue.reservation.cancel_grace_minutes'),
                'time' => $until->format('H:i'),
            ]);
    }

    /**
     * Ссылка на маршрут в приложении 2GIS. Формат взят из справки 2GIS
     * (https://help.2gis.com/question/developers-launching-2gis-navigation-using-deeplink):
     * dgis://2gis.ru/routeSearch/rsType/<тип>/to/<долгота>,<широта>.
     * Работает только с установленным приложением, веб-варианта в справке нет.
     */
    public function twoGisRouteUrl(): string
    {
        return sprintf(
            'dgis://2gis.ru/routeSearch/rsType/pedestrian/to/%F,%F',
            $this->offer->partner->lng,
            $this->offer->partner->lat,
        );
    }

    /**
     * Точка заведения на openstreetmap.org (параметры mlat/mlon ставят маркер) — для компьютера,
     * где приложения 2GIS нет. Это карта с отметкой, а не построенный маршрут.
     */
    public function osmUrl(): string
    {
        $lat = sprintf('%F', $this->offer->partner->lat);
        $lng = sprintf('%F', $this->offer->partner->lng);

        return "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lng}#map=17/{$lat}/{$lng}";
    }

    public function render(): View
    {
        return view('livewire.offer-show')->title($this->offer->title);
    }
}

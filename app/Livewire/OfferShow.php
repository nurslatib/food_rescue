<?php

namespace App\Livewire;

use App\Actions\Reservations\ReserveOffer;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts::public')]
class OfferShow extends Component
{
    public Offer $offer;

    public int $quantity = 1;

    public function mount(Offer $offer): void
    {
        $this->authorize('view', $offer);

        $this->offer = $offer->load('partner');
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
        $this->ensureNotThrottled();

        $reserveOffer->handle(Auth::user(), $this->offer, $this->quantity);

        session()->flash('status', __('Готово! Покажите код выдачи в заведении.'));

        $this->redirectRoute('reservations.index', navigate: true);
    }

    /**
     * Можно ли бронировать офер сейчас. Окончательно это проверяет ReserveOffer под блокировкой.
     */
    public function isReservable(): bool
    {
        return $this->offer->status === OfferStatus::Active
            && $this->offer->quantity_available > 0
            && $this->offer->pickup_end->isFuture();
    }

    public function maxQuantity(): int
    {
        return min(config('foodrescue.reservation.max_quantity_per_reservation'), $this->offer->quantity_available);
    }

    /**
     * Активная бронь этого офера у текущего покупателя, если есть.
     */
    public function myReservation(): ?Reservation
    {
        if (Auth::guest()) {
            return null;
        }

        return $this->offer->reservations()
            ->where('user_id', Auth::id())
            ->where('status', ReservationStatus::Reserved)
            ->first();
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

    public function render(): View
    {
        return view('livewire.offer-show')->title($this->offer->title);
    }

    private function ensureNotThrottled(): void
    {
        $key = 'reserve:'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, config('foodrescue.rate_limits.reserve'))) {
            throw ValidationException::withMessages([
                'reservation' => __('Слишком много попыток. Повторите через :seconds с.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        RateLimiter::hit($key, 60);
    }
}

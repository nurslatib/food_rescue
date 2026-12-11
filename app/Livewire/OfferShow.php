<?php

namespace App\Livewire;

use App\Actions\Reservations\ReserveOffer;
use App\Livewire\Concerns\RateLimitsActions;
use App\Models\Offer;
use App\Models\Reservation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

// immersive: на телефоне без шапки и нижнего меню — у страницы своя кнопка «Назад» и панель брони.
#[Layout('layouts::buyer', ['immersive' => true])]
class OfferShow extends Component
{
    use RateLimitsActions;

    public Offer $offer;

    public int $quantity = 1;

    public function mount(Offer $offer): void
    {
        $this->offer = $offer->load('partner');

        $this->authorize('view', $this->offer);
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
     * Можно ли бронировать офер сейчас. Окончательно это проверяет ReserveOffer под блокировкой.
     */
    public function isReservable(): bool
    {
        return $this->offer->isReservable();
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
            ->active()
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
}

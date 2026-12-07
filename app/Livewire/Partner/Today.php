<?php

namespace App\Livewire\Partner;

use App\Actions\Offers\StopOfferSales;
use App\Actions\Reservations\CancelReservationByPartner;
use App\Enums\CancelReasonCode;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Сегодня')]
class Today extends Component
{
    // Бронь, которую отменяем в окне с причиной. #[Locked]: id выбирает сервер
    // в startCancel() после проверки прав, клиент его подменить не может.
    #[Locked]
    public ?int $cancellingId = null;

    public string $reasonCode = '';

    public string $reasonText = '';

    #[Computed]
    public function partner(): Partner
    {
        return Auth::user()->partner;
    }

    /**
     * Оферы, которые выдаются сегодня или позже. Все активные сюда тоже
     * попадают: окно выдачи не длиннее суток, так что они не старше сегодня.
     *
     * @return Collection<int, Offer>
     */
    #[Computed]
    public function offers(): Collection
    {
        return $this->partner()->offers()
            ->where('pickup_end', '>=', today())
            ->with(['reservations' => fn ($query) => $query->with('user')->latest('reserved_at')])
            ->orderBy('pickup_start')
            ->get();
    }

    public function stopSales(int $offerId, StopOfferSales $stopOfferSales): void
    {
        $offer = Offer::findOrFail($offerId);

        $this->authorize('stopSales', $offer);

        $stopOfferSales->handle($offer);

        Flux::toast(variant: 'success', text: __('Продажа остановлена.'));
    }

    public function startCancel(int $reservationId): void
    {
        $reservation = Reservation::findOrFail($reservationId);

        $this->authorize('cancelByPartner', $reservation);

        $this->cancellingId = $reservation->id;
        $this->reset('reasonCode', 'reasonText');
        $this->resetValidation();

        Flux::modal('cancel-reservation')->show();
    }

    public function cancelReservation(CancelReservationByPartner $cancel): void
    {
        $reservation = Reservation::findOrFail($this->cancellingId);

        $this->authorize('cancelByPartner', $reservation);

        $this->validate([
            'reasonCode' => ['required', Rule::enum(CancelReasonCode::class)->only(CancelReasonCode::forPartner())],
            'reasonText' => ['nullable', 'string', 'max:200', 'required_if:reasonCode,'.CancelReasonCode::Other->value],
        ], attributes: [
            'reasonCode' => __('причина'),
            'reasonText' => __('текст причины'),
        ]);

        $cancel->handle($reservation, CancelReasonCode::from($this->reasonCode), $this->reasonText);

        $this->reset('cancellingId', 'reasonCode', 'reasonText');
        Flux::modal('cancel-reservation')->close();
        Flux::toast(variant: 'success', text: __('Бронь отменена.'));
    }
}

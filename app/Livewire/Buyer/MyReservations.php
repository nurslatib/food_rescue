<?php

namespace App\Livewire\Buyer;

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\OpenDispute;
use App\Actions\Reviews\SubmitReview;
use App\Enums\DisputeReason;
use App\Models\Reservation;
use App\Queries\BuyerSavings;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Мои брони')]
#[Layout('layouts::buyer')]
class MyReservations extends Component
{
    use WithPagination;

    // Бронь, по которой пишем отзыв. #[Locked]: id выбирает сервер в startReview()
    // после проверки прав, клиент его подменить не может.
    #[Locked]
    public ?int $reviewingId = null;

    public int $rating = 0;

    public string $comment = '';

    /**
     * Активные брони сверху, по времени выдачи.
     *
     * @return Collection<int, Reservation>
     */
    #[Computed]
    public function active(): Collection
    {
        return Auth::user()->reservations()
            ->active()
            ->with('offer.partner')
            ->join('offers', 'offers.id', '=', 'reservations.offer_id')
            ->select('reservations.*')
            ->orderBy('offers.pickup_start')
            ->get();
    }

    /**
     * Прошлые брони: всё, что не активно, — выданные, отменённые, пропущенные
     * и reserved, срок которых уже прошёл. По 20 на страницу; id — второй ключ,
     * чтобы порядок не прыгал между страницами.
     *
     * @return LengthAwarePaginator<int, Reservation>
     */
    #[Computed]
    public function past(): LengthAwarePaginator
    {
        return Auth::user()->reservations()
            ->whereNot(fn (Builder $query) => $query->active())
            ->with(['offer.partner', 'review'])
            ->latest('reserved_at')
            ->latest('id')
            ->paginate(20);
    }

    /**
     * «Вы спасли N боксов и сэкономили X сом».
     *
     * @return array{boxes: int, saved: int}
     */
    #[Computed]
    public function savings(): array
    {
        return BuyerSavings::for(Auth::user());
    }

    public function cancel(int $reservationId, CancelReservation $cancelReservation): void
    {
        $reservation = Reservation::findOrFail($reservationId);

        $this->authorize('cancel', $reservation);

        $cancelReservation->handle($reservation);

        Flux::toast(variant: 'success', text: __('Бронь отменена.'));
    }

    public function dispute(int $reservationId, string $reason, OpenDispute $openDispute): void
    {
        $reservation = Reservation::findOrFail($reservationId);

        $this->authorize('dispute', $reservation);

        // Причина приходит из кнопки, но клиент может прислать что угодно.
        $disputeReason = DisputeReason::tryFrom($reason);
        abort_if($disputeReason === null, 422);

        $openDispute->handle($reservation, $disputeReason);

        Flux::toast(variant: 'success', text: __('Спор открыт. Администратор разберётся.'));
    }

    public function startReview(int $reservationId): void
    {
        $reservation = Reservation::findOrFail($reservationId);

        $this->authorize('review', $reservation);

        $this->reviewingId = $reservation->id;
        $this->reset('rating', 'comment');
        $this->resetValidation();

        Flux::modal('review')->show();
    }

    public function submitReview(SubmitReview $submitReview): void
    {
        $reservation = Reservation::findOrFail($this->reviewingId);

        $this->authorize('review', $reservation);

        $this->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], attributes: [
            'rating' => __('оценка'),
            'comment' => __('комментарий'),
        ]);

        $submitReview->handle($reservation, $this->rating, $this->comment);

        $this->reset('reviewingId', 'rating', 'comment');
        Flux::modal('review')->close();
        Flux::toast(variant: 'success', text: __('Спасибо за отзыв!'));
    }
}

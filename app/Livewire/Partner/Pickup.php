<?php

namespace App\Livewire\Partner;

use App\Actions\Reservations\ConfirmPickup;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Выдача заказа по коду. Два шага: сотрудник вводит код и видит, что выдать,
 * затем подтверждает. Код уникален только внутри одного офера, поэтому
 * у заведения изредка находится несколько броней — тогда сотрудник выбирает.
 */
#[Title('Выдача')]
class Pickup extends Component
{
    public string $code = '';

    /**
     * Брони, найденные по последнему верному коду. #[Locked]: из браузера
     * их не подменить, поэтому подтвердить можно только то, что нашёл find().
     *
     * @var array<int, int>
     */
    #[Locked]
    public array $foundIds = [];

    public string $confirmedMessage = '';

    public function find(): void
    {
        $this->foundIds = [];
        $this->confirmedMessage = '';

        $this->ensureNotThrottled();

        // Покупатель может продиктовать код с пробелами: «123 456».
        $this->code = preg_replace('/\D/', '', $this->code);

        $this->validate(['code' => ['required', 'digits:'.config('foodrescue.reservation.pickup_code_length')]]);

        $this->foundIds = Reservation::query()
            ->where('pickup_code', $this->code)
            ->where('status', ReservationStatus::Reserved)
            ->whereRelation('offer', 'partner_id', Auth::user()->partner_id)
            ->pluck('id')
            ->all();

        if ($this->foundIds === []) {
            throw ValidationException::withMessages(['code' => __('Бронь с таким кодом не найдена.')]);
        }
    }

    public function confirm(int $reservationId, ConfirmPickup $confirmPickup): void
    {
        $reservation = Reservation::with(['offer', 'user'])->findOrFail($reservationId);

        $this->authorize('confirmPickup', $reservation);

        abort_unless(in_array($reservation->id, $this->foundIds, true), 404);

        $confirmPickup->handle($reservation, $this->code);

        $this->confirmedMessage = __('Выдано: :name, :title × :quantity, к оплате :total.', [
            'name' => $reservation->user->name,
            'title' => $reservation->offer->title,
            'quantity' => $reservation->quantity,
            'total' => Money::format($reservation->total_price),
        ]);

        $this->reset('code', 'foundIds');
    }

    /**
     * @return Collection<int, Reservation>
     */
    #[Computed]
    public function found(): Collection
    {
        return Reservation::with(['offer', 'user'])->whereKey($this->foundIds)->get();
    }

    /**
     * Ограничиваем попытки на сотрудника, чтобы код нельзя было подобрать перебором.
     * Считаем все попытки, и верные тоже: так проще и честнее для подсчёта.
     */
    private function ensureNotThrottled(): void
    {
        $key = 'pickup-code:'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, config('foodrescue.rate_limits.pickup_code'))) {
            throw ValidationException::withMessages([
                'code' => __('Слишком много попыток. Повторите через :seconds с.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        RateLimiter::hit($key, 60);
    }
}

<?php

namespace App\Livewire\Admin;

use App\Actions\Reservations\ResolveDispute;
use App\Enums\DisputeOutcome;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Разбор споров по no-show (правило 9). Старые споры сверху: их ждут дольше.
 */
#[Title('Споры')]
class Disputes extends Component
{
    public function mount(): void
    {
        $this->authorize('resolveDispute', Reservation::class);
    }

    /**
     * @return Collection<int, Reservation>
     */
    #[Computed]
    public function disputes(): Collection
    {
        return Reservation::where('status', ReservationStatus::Disputed)
            ->with(['offer.partner', 'user'])
            ->oldest('disputed_at')
            ->get();
    }

    public function resolve(int $reservationId, string $outcome, ResolveDispute $resolveDispute): void
    {
        $this->authorize('resolveDispute', Reservation::class);

        $reservation = Reservation::findOrFail($reservationId);

        $resolveDispute->handle($reservation, DisputeOutcome::tryFrom($outcome) ?? abort(422), Auth::user());

        unset($this->disputes);
        Flux::toast(variant: 'success', text: __('Спор разобран.'));
    }
}

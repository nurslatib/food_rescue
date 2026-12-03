<?php

namespace App\Livewire\Partner;

use App\Actions\Offers\CancelOffer;
use App\Models\Offer;
use App\Models\Partner;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Сегодня')]
class Today extends Component
{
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

    public function cancel(int $offerId, CancelOffer $cancelOffer): void
    {
        $offer = Offer::findOrFail($offerId);

        $this->authorize('cancel', $offer);

        $cancelOffer->handle($offer);

        Flux::toast(variant: 'success', text: __('Предложение снято с продажи.'));
    }
}

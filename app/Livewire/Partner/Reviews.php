<?php

namespace App\Livewire\Partner;

use App\Models\Partner;
use App\Models\Review;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Отзывы о заведении (правило 10). Комментарии видит только заведение,
 * и без имени покупателя: так покупатель пишет честнее и не боится,
 * что его узнают при следующем заказе.
 */
#[Title('Отзывы')]
class Reviews extends Component
{
    #[Computed]
    public function partner(): Partner
    {
        return Auth::user()->partner;
    }

    /**
     * Последние 100 отзывов. Пользователя не загружаем вовсе: имя здесь не нужно.
     *
     * @return Collection<int, Review>
     */
    #[Computed]
    public function reviews(): Collection
    {
        return $this->partner()->reviews()
            ->with('reservation.offer')
            ->latest()
            ->limit(100)
            ->get();
    }
}

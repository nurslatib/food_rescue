<?php

namespace App\Livewire\Admin;

use App\Actions\Users\BlockUser;
use App\Actions\Users\ResetUserPasswordByAdmin;
use App\Actions\Users\UnblockUser;
use App\Enums\ReservationStatus;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Пользователи: поиск по телефону, список покупателей с частыми no-show
 * (правило 8), ручная блокировка и сброс пароля.
 */
#[Title('Пользователи')]
class Users extends Component
{
    #[Url]
    public string $phone = '';

    // По умолчанию — те, кому стоит присмотреться к блокировке.
    #[Url]
    public bool $frequentNoShows = true;

    // Временный пароль показываем один раз в окне и сразу забываем (closePassword).
    public ?string $temporaryPassword = null;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    /**
     * No-show считаем по текущему статусу и no_show_at: бронь, которую админ
     * по спору признал выданной или «не выдано заведением», неявкой не считается.
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function users(): Collection
    {
        $noShows = fn (Builder $query) => $query
            ->where('status', ReservationStatus::NoShow)
            ->where('no_show_at', '>=', now()->subDays(config('foodrescue.no_show.window_days')));

        // Ищем по цифрам: «0700 12-34» и «+996 700 12…» найдут один номер.
        // Ведущий 0 — местная запись номера вместо кода страны 996.
        $digits = preg_replace(['/\D/', '/^0/'], '', $this->phone);

        return User::query()
            ->withCount(['reservations as no_shows_count' => $noShows])
            ->when($digits !== '', fn (Builder $query) => $query->where('phone', 'like', '%'.$digits.'%'))
            ->when($this->frequentNoShows, fn (Builder $query) => $query->whereHas(
                'reservations', $noShows, '>=', config('foodrescue.no_show.threshold'),
            ))
            ->orderByDesc('no_shows_count')
            ->orderBy('id')
            ->limit(50)
            ->get();
    }

    public function block(int $userId, BlockUser $block): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('block', $user);

        $block->handle($user, Auth::user());

        unset($this->users);
        Flux::toast(variant: 'success', text: __('Бронирование заблокировано до :date.', ['date' => $user->blocked_until->translatedFormat('j F')]));
    }

    public function unblock(int $userId, UnblockUser $unblock): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('unblock', $user);

        $unblock->handle($user);

        unset($this->users);
        Flux::toast(variant: 'success', text: __('Блокировка снята.'));
    }

    public function resetPassword(int $userId, ResetUserPasswordByAdmin $reset): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('resetPassword', $user);

        $this->temporaryPassword = $reset->handle($user);

        Flux::modal('temporary-password')->show();
    }

    public function closePassword(): void
    {
        $this->temporaryPassword = null;

        Flux::modal('temporary-password')->close();
    }
}

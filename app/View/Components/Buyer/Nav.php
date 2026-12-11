<?php

namespace App\View\Components\Buyer;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

/**
 * Навигация покупателя: шапка (md+, на телефоне — компактная) и нижнее меню телефона.
 * Обе части рисует один компонент, поэтому активные брони считаются одним
 * запросом на страницу, а не отдельно для шапки и для меню.
 */
class Nav extends Component
{
    /** Число активных броней для кружка у «Мои брони». 0 — кружка нет. */
    public int $activeCount = 0;

    /** Видна ли ссылка «Мои брони»: админ не бронирует. */
    public bool $showsReservations;

    /**
     * @param  bool  $immersive  на телефоне без шапки и нижнего меню: страница
     *                           предложения рисует свою кнопку «Назад» и свою панель снизу.
     */
    public function __construct(public bool $immersive = false)
    {
        /** @var User|null $user */
        $user = Auth::user();

        $this->showsReservations = $user === null || ! $user->hasRole(UserRole::Admin);

        if ($user !== null && $this->showsReservations) {
            $this->activeCount = $user->reservations()->active()->count();
        }
    }

    /**
     * Пункты меню. Активный определяется по имени маршрута.
     *
     * @return list<array{route: string, label: string, icon: string, active: bool, count: int}>
     */
    public function items(): array
    {
        $items = [
            ['route' => 'home', 'label' => __('Лента'), 'icon' => 'home', 'active' => request()->routeIs('home', 'offers.show'), 'count' => 0],
        ];

        if ($this->showsReservations) {
            $items[] = ['route' => 'reservations.index', 'label' => __('Мои брони'), 'icon' => 'ticket', 'active' => request()->routeIs('reservations.index'), 'count' => $this->activeCount];
        }

        $items[] = ['route' => 'how-it-works', 'label' => __('Как это работает'), 'icon' => 'question-mark-circle', 'active' => request()->routeIs('how-it-works'), 'count' => 0];

        return $items;
    }

    /**
     * Куда ведёт аватар: профиль, а гостя — на вход.
     */
    public function profileUrl(): string
    {
        return Auth::check() ? route('profile.edit') : route('login');
    }

    public function render(): View
    {
        return view('components.buyer.nav');
    }
}

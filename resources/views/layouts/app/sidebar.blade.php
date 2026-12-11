<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route(auth()->user()->homeRoute()) }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            {{-- Меню зависит от роли. Пункты разделов добавляются по этапам. --}}
            <flux:sidebar.nav>
                @switch(auth()->user()->role)
                    @case(\App\Enums\UserRole::Partner)
                        <flux:sidebar.item icon="calendar-days" :href="route('partner.today')" :current="request()->routeIs('partner.today')" wire:navigate>
                            {{ __('Сегодня') }}
                        </flux:sidebar.item>
                        @can('create', \App\Models\Offer::class)
                            <flux:sidebar.item icon="plus" :href="route('partner.offers.create')" :current="request()->routeIs('partner.offers.create')" wire:navigate>
                                {{ __('Новое предложение') }}
                            </flux:sidebar.item>
                        @endcan
                        <flux:sidebar.item icon="cube" :href="route('partner.products')" :current="request()->routeIs('partner.products*')" wire:navigate>
                            {{ __('Мои товары') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="qr-code" :href="route('partner.pickup')" :current="request()->routeIs('partner.pickup')" wire:navigate>
                            {{ __('Выдача') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="star" :href="route('partner.reviews')" :current="request()->routeIs('partner.reviews')" wire:navigate>
                            {{ __('Отзывы') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="document-chart-bar" :href="route('partner.report')" :current="request()->routeIs('partner.report')" wire:navigate>
                            {{ __('Отчёт за месяц') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="ticket" :href="route('reservations.index')" :current="request()->routeIs('reservations.index')" wire:navigate>
                            {{ __('Мои брони') }}
                        </flux:sidebar.item>
                        @break

                    @case(\App\Enums\UserRole::Admin)
                        <flux:sidebar.item icon="chart-bar" :href="route('admin.dashboard')" :current="request()->routeIs('admin.dashboard')" wire:navigate>
                            {{ __('Метрики') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-storefront" :href="route('admin.partners')" :current="request()->routeIs('admin.partners')" wire:navigate>
                            {{ __('Заведения') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="scale" :href="route('admin.disputes')" :current="request()->routeIs('admin.disputes')" wire:navigate>
                            {{ __('Споры') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="users" :href="route('admin.users')" :current="request()->routeIs('admin.users')" wire:navigate>
                            {{ __('Пользователи') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="banknotes" :href="route('admin.commission')" :current="request()->routeIs('admin.commission')" wire:navigate>
                            {{ __('Комиссия') }}
                        </flux:sidebar.item>
                        @break
                @endswitch

                <flux:sidebar.item icon="shopping-bag" :href="route('home')" :current="request()->routeIs('home')" wire:navigate>
                    {{ __('Предложения') }}
                </flux:sidebar.item>
            </flux:sidebar.nav>

            <flux:spacer />

            <x-locale-switcher class="px-2" />

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ \App\Support\Phone::format(auth()->user()->phone) }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Настройки') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Выйти') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>

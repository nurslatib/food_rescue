{{-- Публичный layout для гостей и покупателей: шапка сверху, без боковой панели (mobile-first).
     $buyerVideo: видео-фон покупателя. Выключен у заявки на подключение заведения —
     это раздел заведения, хотя страница и живёт в этом layout'е.
     Слои без отрицательного z-index: видео z-0, контент z-10, шапка z-20. --}}
@php($buyerVideo ??= true)
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body @class(['min-h-screen', 'bg-white dark:bg-zinc-800' => ! $buyerVideo, 'bg-fr-bg' => $buyerVideo])>
        @if ($buyerVideo)
            <x-buyer.video-background />
        @endif

        <flux:header container @class([
            'border-b border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900' => ! $buyerVideo,
            'relative z-20 border-b border-white/10 bg-zinc-950/75 backdrop-blur-md' => $buyerVideo,
        ])>
            <x-app-logo href="{{ route('home') }}" wire:navigate />

            <flux:spacer />

            <x-locale-switcher class="me-2" />

            @auth
                @if (! auth()->user()->hasRole(\App\Enums\UserRole::Admin))
                    <flux:button :href="route('reservations.index')" variant="ghost" size="sm" icon="ticket" class="me-1" wire:navigate data-test="my-reservations-link">
                        {{ __('Мои брони') }}
                    </flux:button>
                @endif

                <flux:dropdown position="bottom" align="end">
                    <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" data-test="user-menu" />

                    <flux:menu>
                        @if (auth()->user()->homeRoute() !== 'home')
                            <flux:menu.item :href="route(auth()->user()->homeRoute())" icon="briefcase" wire:navigate>
                                {{ __('Кабинет') }}
                            </flux:menu.item>
                        @endif

                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Настройки') }}
                        </flux:menu.item>

                        <flux:menu.separator />

                        <form method="POST" action="{{ route('logout') }}" class="w-full">
                            @csrf
                            <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full cursor-pointer" data-test="logout-button">
                                {{ __('Выйти') }}
                            </flux:menu.item>
                        </form>
                    </flux:menu>
                </flux:dropdown>
            @else
                <flux:button :href="route('login')" variant="ghost" size="sm" wire:navigate>{{ __('Войти') }}</flux:button>
                <flux:button :href="route('register')" variant="primary" size="sm" wire:navigate>{{ __('Регистрация') }}</flux:button>
            @endauth
        </flux:header>

        <flux:main container @class(['relative z-10' => $buyerVideo])>
            @if ($buyerVideo)
                {{-- Плотная панель под контентом: текст читается на любом кадре видео. --}}
                <div class="rounded-2xl bg-zinc-950/75 p-4 backdrop-blur-md sm:p-6">
                    {{ $slot }}
                </div>
            @else
                {{ $slot }}
            @endif
        </flux:main>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>

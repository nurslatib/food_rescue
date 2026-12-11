{{-- Шапка и нижнее меню покупателя. Класс App\View\Components\Buyer\Nav считает брони один раз на обе части. --}}
<header @class([
    'sticky top-0 z-20 border-b border-fr-ink/10 bg-fr-bg/55 backdrop-blur-md',
    'hidden md:block' => $immersive,
])>
    <div class="mx-auto flex h-[60px] max-w-[1200px] items-center gap-4 px-5 md:h-[72px] lg:px-6">
        <x-buyer.logo class="md:hidden" compact />
        <x-buyer.logo class="hidden md:flex" text-class="sr-only lg:not-sr-only" />

        <nav class="hidden h-full items-stretch gap-4 md:ms-2 md:flex lg:ms-6 lg:gap-6" aria-label="{{ __('Основное меню') }}">
            @foreach ($items() as $item)
                <a
                    href="{{ route($item['route']) }}"
                    wire:navigate
                    @if ($item['active']) aria-current="page" @endif
                    data-test="nav-{{ $item['route'] }}"
                    @class([
                        'fr-focus fr-text flex items-center gap-2 border-b-2 px-1 whitespace-nowrap',
                        'border-fr-brand font-bold text-fr-ink' => $item['active'],
                        'border-transparent text-fr-ink-2 hover:text-fr-ink' => ! $item['active'],
                    ])
                >
                    {{ $item['label'] }}
                    @if ($item['count'] > 0)
                        <span class="fr-badge flex size-6 items-center justify-center rounded-full bg-fr-brand text-fr-on-brand" data-test="active-count">{{ $item['count'] }}</span>
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="ms-auto flex items-center gap-2 md:gap-3">
            <x-buyer.locale-switch />

            {{-- Город один, поэтому это подпись, а не кнопка выбора. --}}
            <span class="fr-caption hidden h-11 items-center gap-2 rounded-full border border-fr-ink/15 px-4 text-fr-ink lg:flex">
                <flux:icon name="map-pin" variant="micro" class="text-fr-brand-soft-ink" />
                {{ __('Бишкек') }}
            </span>

            @auth
                <a href="{{ $profileUrl() }}" wire:navigate class="fr-focus fr-h2 flex size-11 items-center justify-center rounded-full bg-fr-line text-fr-ink" aria-label="{{ __('Профиль') }}" data-test="profile-link">
                    {{ mb_substr(auth()->user()->initials(), 0, 1) }}
                </a>
            @else
                <a href="{{ route('login') }}" wire:navigate class="fr-focus fr-caption flex h-11 items-center rounded-full bg-fr-surface px-4 text-fr-ink">
                    {{ __('Войти') }}
                </a>
            @endauth
        </div>
    </div>
</header>

@unless ($immersive)
    {{-- Нижнее меню телефона. На md и шире — шапка, меню скрыто. --}}
    <nav class="fixed inset-x-0 bottom-0 z-30 border-t border-fr-line bg-fr-surface pb-[env(safe-area-inset-bottom)] md:hidden" aria-label="{{ __('Меню') }}" data-test="bottom-nav">
        <div class="flex">
            @foreach ($items() as $item)
                {{-- «Как это работает» на телефоне — ссылкой в ленте, в меню место профиля. --}}
                @continue($item['route'] === 'how-it-works')
                <a
                    href="{{ route($item['route']) }}"
                    wire:navigate
                    @if ($item['active']) aria-current="page" @endif
                    @class([
                        'fr-focus fr-badge flex min-h-16 flex-1 flex-col items-center justify-center gap-1',
                        'text-fr-brand-soft-ink' => $item['active'],
                        'text-fr-muted' => ! $item['active'],
                    ])
                >
                    <span class="relative">
                        <flux:icon :name="$item['icon']" variant="outline" class="size-6" />
                        @if ($item['count'] > 0)
                            <span class="fr-badge absolute -end-3 -top-2 flex size-5 items-center justify-center rounded-full bg-fr-brand text-fr-on-brand">{{ $item['count'] }}</span>
                        @endif
                    </span>
                    {{ $item['label'] }}
                </a>
            @endforeach

            @php($onProfile = request()->routeIs('profile.edit', 'login'))
            <a
                href="{{ $profileUrl() }}"
                wire:navigate
                @if ($onProfile) aria-current="page" @endif
                @class([
                    'fr-focus fr-badge flex min-h-16 flex-1 flex-col items-center justify-center gap-1',
                    'text-fr-brand-soft-ink' => $onProfile,
                    'text-fr-muted' => ! $onProfile,
                ])
            >
                <flux:icon name="user" variant="outline" class="size-6" />
                {{ __('Профиль') }}
            </a>
        </div>
    </nav>
@endunless

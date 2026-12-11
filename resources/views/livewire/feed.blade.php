{{-- Лента покупателя. Браузер спрашивает геолокацию при каждом открытии; на сервере координаты не храним. --}}
<div
    x-data
    x-init="navigator.geolocation?.getCurrentPosition((position) => $wire.setLocation(position.coords.latitude, position.coords.longitude))"
>
    @php($sortOrder = $this->sortOrder())
    @php($select = 'fr-focus fr-caption h-11 w-full min-w-0 appearance-none truncate rounded-xl border border-fr-line bg-fr-surface ps-3 pe-9 text-fr-ink')

    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="fr-h1 text-fr-ink">{{ __('Что спасём сегодня?') }}</h1>
            {{-- Текст прямо на видео — только ink и ink-2. --}}
            <p class="fr-text mt-1 text-fr-ink-2" data-test="feed-count">
                {{ trans_choice(':count предложение в Бишкеке|:count предложения в Бишкеке|:count предложений в Бишкеке', $this->offers->count()) }}
            </p>
        </div>

        {{-- Сортировка, район и вид. На телефоне — одной строкой под заголовком. --}}
        <div class="flex items-center gap-2 lg:gap-3">
            <label class="relative min-w-0 flex-1 lg:w-56 lg:flex-none">
                <span class="sr-only">{{ __('Сортировка') }}</span>
                <select class="{{ $select }}" wire:change="$set('sort', $event.target.value)" data-test="feed-sort">
                    @foreach (\App\Enums\FeedSort::options($located) as $value => $label)
                        <option value="{{ $value }}" @selected($sortOrder->value === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <flux:icon name="chevron-down" variant="micro" class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-fr-muted" />
            </label>

            <label class="relative min-w-0 flex-1 lg:w-44 lg:flex-none">
                <span class="sr-only">{{ __('Район') }}</span>
                <select class="{{ $select }}" wire:model.live="district" data-test="filter-district">
                    <option value="">{{ __('Все районы') }}</option>
                    @foreach (\App\Enums\District::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                <flux:icon name="chevron-down" variant="micro" class="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-fr-muted" />
            </label>

            <div class="flex shrink-0 rounded-xl border border-fr-line bg-fr-surface p-1" role="group" aria-label="{{ __('Вид') }}">
                @foreach (['list' => [__('Список'), 'squares-2x2'], 'map' => [__('Карта'), 'map']] as $value => [$label, $icon])
                    <button
                        type="button"
                        wire:click="$set('view', '{{ $value }}')"
                        aria-pressed="{{ $view === $value ? 'true' : 'false' }}"
                        @class([
                            'fr-focus fr-caption flex h-9 min-w-11 items-center justify-center gap-2 rounded-lg px-2 lg:px-3',
                            'bg-fr-surface-2 text-fr-ink' => $view === $value,
                            'text-fr-muted hover:text-fr-ink' => $view !== $value,
                        ])
                    >
                        <flux:icon :name="$icon" variant="outline" class="size-5" />
                        {{-- На телефоне только иконка, подпись — для читалки экрана. --}}
                        <span class="sr-only lg:not-sr-only">{{ $label }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Чипы: «Забрать сейчас» | «Все» и типы. На телефоне — одна строка с прокруткой. --}}
    <div class="no-scrollbar -mx-5 mt-5 flex items-center gap-2 overflow-x-auto px-5 lg:mx-0 lg:flex-wrap lg:px-0">
        <x-buyer.chip :pressed="$pickupNow" wire:click="$toggle('pickupNow')" data-test="chip-now">
            <flux:icon name="clock" variant="outline" class="size-5" />
            {{ __('Забрать сейчас') }}
        </x-buyer.chip>

        <span class="mx-1 h-7 w-px shrink-0 bg-fr-ink/20" aria-hidden="true"></span>

        <x-buyer.chip :pressed="$type === ''" wire:click="$set('type', '')" data-test="chip-type-all">{{ __('Все') }}</x-buyer.chip>
        @foreach (\App\Enums\PartnerType::cases() as $partnerType)
            <x-buyer.chip :pressed="$type === $partnerType->value" wire:click="$set('type', '{{ $partnerType->value }}')" data-test="chip-type-{{ $partnerType->value }}">
                {{ $partnerType->pluralLabel() }}
            </x-buyer.chip>
        @endforeach
    </div>

    @if ($outsideCity)
        <p class="fr-caption mt-3 text-fr-ink-2">{{ __('Вы вне Бишкека, показываем от центра города.') }}</p>
    @elseif ($located && $sortOrder === \App\Enums\FeedSort::Nearest)
        <p class="fr-caption mt-3 text-fr-ink-2">{{ __('Сортировка по расстоянию от вас.') }}</p>
    @endif

    @if ($this->offers->isEmpty())
        <div class="mt-6 rounded-[20px] border border-fr-line bg-fr-surface p-6 text-center lg:p-10" data-test="feed-empty">
            <p class="fr-card-title text-fr-ink">{{ __('Сейчас нет предложений рядом. Загляните ближе к вечеру') }}</p>
            <button type="button" wire:click="resetFilters" class="fr-focus fr-text mt-4 inline-flex h-11 items-center rounded-xl border border-fr-line px-5 font-bold text-fr-ink hover:border-fr-muted">
                {{ __('Сбросить фильтры') }}
            </button>
        </div>
    @elseif ($view === 'map')
        {{-- wire:key меняется вместе с набором точек: Livewire заменяет блок, и карта рисуется заново. --}}
        <div wire:key="map-{{ md5(json_encode($this->mapPoints())) }}" class="-mx-5 mt-6 md:mx-0">
            <div
                wire:ignore
                x-data="offersMap({ points: @js($this->mapPoints()), center: [@js($lat), @js($lng)], zoom: @js(config('foodrescue.map.default_zoom')), linkText: @js(__('Подробнее')) })"
                class="z-0 h-[60vh] w-full border-y border-fr-line md:rounded-[24px] md:border"
                data-test="offers-map"
            ></div>
        </div>
    @else
        <div class="mt-6 grid grid-cols-1 gap-3 md:grid-cols-2 md:gap-6 lg:grid-cols-3" data-test="offers-list">
            @foreach ($this->offers as $offer)
                <x-buyer.offer-card
                    :offer="$offer"
                    :distance="$located ? $offer->distance_km : null"
                    :href="route('offers.show', ['offer' => $offer, ...$this->filterQuery()])"
                    wire:key="offer-{{ $offer->id }}"
                />
            @endforeach
        </div>
    @endif

    <div class="fr-text mt-10 flex flex-wrap gap-x-6 gap-y-2 text-fr-ink-2">
        {{-- Гостю ссылка тоже видна: после входа он вернётся на заявку. --}}
        @if (auth()->guest() || auth()->user()->can('create', \App\Models\Partner::class))
            <p>
                {{ __('У вас пекарня, кофейня или кафе?') }}
                <a href="{{ route('partner.apply') }}" wire:navigate class="fr-focus rounded font-bold text-fr-ink underline underline-offset-4" data-test="apply-link">{{ __('Подключить заведение') }}</a>
            </p>
        @endif
        {{-- На телефоне «Как это работает» нет в нижнем меню — ссылка здесь. --}}
        <a href="{{ route('how-it-works') }}" wire:navigate class="fr-focus rounded font-bold text-fr-ink underline underline-offset-4 md:hidden">{{ __('Как это работает') }}</a>
    </div>
</div>

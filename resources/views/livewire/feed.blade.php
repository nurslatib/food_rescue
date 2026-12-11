{{-- Браузер спрашивает геолокацию при каждом открытии ленты. На сервере координаты не храним. --}}
<div
    x-data
    x-init="navigator.geolocation?.getCurrentPosition((position) => $wire.setLocation(position.coords.latitude, position.coords.longitude))"
>
    <flux:heading size="xl" level="1">{{ __('Еда со скидкой рядом с вами') }}</flux:heading>
    <flux:subheading class="mt-2">
        {{ __('Пекарни, кофейни и кафе Бишкека продают то, что осталось к концу дня, со скидкой от :percent%.', ['percent' => config('foodrescue.offer.min_discount_percent')]) }}
    </flux:subheading>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4 [&>*]:min-w-0">
        <flux:select wire:model.live="type" :placeholder="__('Все заведения')" data-test="filter-type">
            <flux:select.option value="">{{ __('Все заведения') }}</flux:select.option>
            @foreach (\App\Enums\PartnerType::options() as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model.live="district" :placeholder="__('Все районы')" data-test="filter-district">
            <flux:select.option value="">{{ __('Все районы') }}</flux:select.option>
            @foreach (\App\Enums\District::options() as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:switch wire:model.live="pickupNow" :label="__('Можно забрать сейчас')" class="self-center" />

        <flux:radio.group wire:model.live="view" variant="segmented" class="self-center">
            <flux:radio value="list" :label="__('Список')" icon="list-bullet" />
            <flux:radio value="map" :label="__('Карта')" icon="map" />
        </flux:radio.group>
    </div>

    <flux:text class="mt-3 text-xs">
        @if ($located)
            {{ __('Сортировка по расстоянию от вас.') }}
        @elseif ($outsideCity)
            {{ __('Вы вне Бишкека, показываем от центра города.') }}
        @else
            {{ __('Сортировка по расстоянию от центра Бишкека. Разрешите геолокацию, чтобы видеть ближайшие к вам.') }}
        @endif
    </flux:text>

    @if ($this->offers->isEmpty())
        <flux:callout class="mt-6" icon="shopping-bag" data-test="feed-empty">
            <flux:callout.text>{{ __('Сейчас подходящих предложений нет. Загляните ближе к вечеру.') }}</flux:callout.text>
        </flux:callout>
    @elseif ($view === 'map')
        {{-- wire:key меняется вместе с набором точек: Livewire заменяет блок, и карта рисуется заново. --}}
        <div wire:key="map-{{ md5(json_encode($this->mapPoints())) }}" class="mt-6">
            <div
                wire:ignore
                x-data="offersMap({ points: @js($this->mapPoints()), center: [@js($lat), @js($lng)], zoom: @js(config('foodrescue.map.default_zoom')), linkText: @js(__('Подробнее')) })"
                class="z-0 h-[60vh] w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
                data-test="offers-map"
            ></div>
        </div>
    @else
        <div class="mt-6 grid gap-4 sm:grid-cols-2" data-test="offers-list">
            @foreach ($this->offers as $offer)
                <x-offer-card :offer="$offer" :distance="$located ? $offer->distance_km : null" wire:key="offer-{{ $offer->id }}" />
            @endforeach
        </div>
    @endif

    {{-- Гостю ссылка тоже видна: после входа он вернётся на заявку. --}}
    @if (auth()->guest() || auth()->user()->can('create', \App\Models\Partner::class))
        <flux:text class="mt-10">
            {{ __('У вас пекарня, кофейня или кафе?') }}
            <flux:link :href="route('partner.apply')" wire:navigate data-test="apply-link">{{ __('Подключить заведение') }}</flux:link>
        </flux:text>
    @endif
</div>

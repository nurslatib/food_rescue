<div class="mx-auto max-w-xl">
    <flux:link :href="route('home')" wire:navigate class="text-sm">← {{ __('Все предложения') }}</flux:link>

    {{-- Полное фото (до 1200 px) или картинка по типу заведения. --}}
    <img
        src="{{ $offer->imageUrl() }}"
        alt="{{ $offer->imageAlt() }}"
        width="1200"
        height="900"
        class="mt-4 aspect-4/3 w-full rounded-xl object-cover"
        data-test="offer-image"
    >

    <flux:text class="mt-4">{{ $offer->partner->name }} · {{ $offer->partner->type->label() }} <x-partner-rating :partner="$offer->partner" class="ms-1" /></flux:text>
    <flux:heading size="xl" level="1" class="mt-1">{{ $offer->title }}</flux:heading>

    <div class="mt-4 flex items-baseline gap-3">
        <span class="text-2xl font-semibold">{{ \App\Support\Money::format($offer->price) }}</span>
        <span class="text-zinc-500 dark:text-zinc-400 line-through">{{ \App\Support\Money::format($offer->original_price) }}</span>
        <flux:badge color="green">−{{ $offer->discountPercent() }}%</flux:badge>
    </div>

    @if ($offer->description)
        <flux:text class="mt-4">
            <span class="font-medium">{{ $offer->kind === \App\Enums\OfferKind::SurpriseBox ? __('Примерный состав:') : __('Описание:') }}</span>
            {{ $offer->description }}
        </flux:text>
    @endif

    <dl class="mt-4 space-y-1 text-sm">
        <div>
            <dt class="inline text-zinc-500 dark:text-zinc-400">{{ __('Забрать:') }}</dt>
            <dd class="inline">
                {{ $offer->pickup_start->translatedFormat('j F') }}, {{ $offer->pickup_start->format('H:i') }}–{{ $offer->pickup_end->format('H:i') }}
            </dd>
        </div>
        @if ($offer->best_before)
            <div>
                <dt class="inline text-zinc-500 dark:text-zinc-400">{{ __('Годен до:') }}</dt>
                <dd class="inline">{{ $offer->best_before->translatedFormat('j F') }}</dd>
            </div>
        @endif
        <div>
            <dt class="inline text-zinc-500 dark:text-zinc-400">{{ __('Осталось:') }}</dt>
            <dd class="inline" data-test="quantity-available">{{ $offer->quantity_available }} {{ __('шт.') }}</dd>
        </div>
        <div>
            <dt class="inline text-zinc-500 dark:text-zinc-400">{{ __('Адрес:') }}</dt>
            <dd class="inline">{{ $offer->partner->address }}, {{ $offer->partner->district->label() }}</dd>
        </div>
    </dl>

    <flux:text class="mt-2 text-xs">{{ __('Оплата на месте: наличными или QR заведения.') }}</flux:text>

    {{-- Бронирование --}}
    <div class="mt-6">
        <flux:error name="reservation" class="mb-3" />

        @if ($mine = $this->myReservation())
            <flux:callout icon="ticket" color="blue">
                <flux:callout.text>
                    {{ __('У вас уже есть бронь этого предложения.') }}
                    <flux:link :href="route('reservations.index')" wire:navigate>{{ __('Мои брони') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @elseif (! $this->isReservable())
            <flux:callout icon="clock" data-test="not-reservable">
                <flux:callout.text>{{ $offer->status === \App\Enums\OfferStatus::Active ? __('Забронировать уже нельзя.') : $offer->status->label() }}</flux:callout.text>
            </flux:callout>
        @elseif (auth()->user()?->isBlocked())
            <flux:callout icon="no-symbol" color="red" data-test="buyer-blocked">
                <flux:callout.text>
                    {{ auth()->user()->blockedNotice() }}
                </flux:callout.text>
            </flux:callout>
        @elseif (auth()->check() && auth()->user()->cannot('reserve', $offer))
            <flux:text>{{ auth()->user()->partner_id === $offer->partner_id ? __('Это предложение вашего заведения.') : __('Бронировать могут только покупатели.') }}</flux:text>
        @else
            <form wire:submit="reserve" class="flex items-end gap-3">
                @if ($this->maxQuantity() > 1)
                    <flux:select wire:model="quantity" :label="__('Количество')" class="w-28">
                        @foreach (range(1, $this->maxQuantity()) as $n)
                            <flux:select.option :value="$n">{{ $n }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif

                <flux:button variant="primary" type="submit" class="flex-1" data-test="reserve-button">
                    {{ __('Забронировать') }}
                </flux:button>
            </form>
            <flux:error name="quantity" class="mt-2" />
        @endif
    </div>

    {{-- Карта заведения --}}
    <div class="mt-8 space-y-2">
        <div
            wire:ignore
            x-data="pointMap({ lat: @js($offer->partner->lat), lng: @js($offer->partner->lng), zoom: 16 })"
            class="z-0 h-56 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"
        ></div>

        {{-- Ссылка открывает только приложение 2GIS, поэтому показываем её на телефонах. --}}
        <flux:button :href="$this->twoGisRouteUrl()" size="sm" icon="map" class="md:hidden" data-test="2gis-link">
            {{ __('Маршрут в приложении 2GIS') }}
        </flux:button>
    </div>
</div>

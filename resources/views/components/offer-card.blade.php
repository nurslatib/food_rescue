{{-- Карточка офера в ленте. $distance — км или null, если координаты покупателя неизвестны. --}}
@props(['offer', 'distance' => null])

<a href="{{ route('offers.show', $offer) }}" wire:navigate {{ $attributes->class('block overflow-hidden rounded-xl border border-zinc-200 transition hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500') }}>
    {{-- Миниатюра 400 px: фото товара или картинка по типу заведения. Размеры заданы,
         чтобы лента не «прыгала», пока картинки догружаются (lazy). --}}
    <img
        src="{{ $offer->thumbUrl() }}"
        alt="{{ $offer->imageAlt() }}"
        width="400"
        height="300"
        loading="lazy"
        decoding="async"
        class="h-40 w-full object-cover"
        data-test="offer-thumb"
    >

    <div class="p-4">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <flux:text class="truncate text-xs">{{ $offer->partner->name }} · {{ $offer->partner->type->label() }} <x-partner-rating :partner="$offer->partner" class="ms-1" /></flux:text>
                <flux:heading size="lg" class="mt-1">{{ $offer->title }}</flux:heading>
            </div>
            <flux:badge color="green" size="sm">−{{ $offer->discountPercent() }}%</flux:badge>
        </div>

        <div class="mt-3 flex items-baseline gap-2">
            <span class="text-lg font-semibold">{{ \App\Support\Money::format($offer->price) }}</span>
            <span class="text-sm text-zinc-500 dark:text-zinc-400 line-through">{{ \App\Support\Money::format($offer->original_price) }}</span>
        </div>

        <flux:text class="mt-2 text-sm">
            {{ __('Забрать :from–:to', ['from' => $offer->pickup_start->format('H:i'), 'to' => $offer->pickup_end->format('H:i')]) }}
            @unless ($offer->pickup_start->isToday())
                ({{ $offer->pickup_start->translatedFormat('j F') }})
            @endunless
            · {{ __('осталось :count', ['count' => $offer->quantity_available]) }}
            @if ($distance !== null)
                · {{ \App\Support\Distance::format((float) $distance) }}
            @endif
        </flux:text>

        @if ($offer->isPickupNow())
            <flux:badge color="blue" size="sm" class="mt-2">{{ __('Можно забрать сейчас') }}</flux:badge>
        @endif
    </div>
</a>

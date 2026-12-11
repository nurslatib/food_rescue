{{-- Карточка ленты. Вся карточка — одна ссылка, без вложенных кнопок.
     Бейдж — ровно один, его выбирает App\Enums\OfferBadge. --}}
@props(['offer', 'distance' => null, 'href'])

@php($badge = \App\Enums\OfferBadge::for($offer, now()))

<a
    href="{{ $href }}"
    wire:navigate
    {{ $attributes->class('fr-focus group flex flex-col overflow-hidden rounded-[20px] border border-fr-line bg-fr-surface hover:border-fr-muted') }}
    data-test="offer-card-{{ $offer->id }}"
>
    <div class="relative">
        <x-buyer.offer-image :offer="$offer" class="aspect-[2/1] w-full" />

        @if ($badge)
            <span class="fr-badge absolute start-3 top-3 rounded-full px-3 py-1.5 {{ $badge->classes() }}" data-test="offer-badge">
                {{ $badge->label($offer) }}
            </span>
        @endif
    </div>

    <div class="flex flex-1 flex-col p-4 lg:p-5">
        <div class="fr-caption flex items-center justify-between gap-3 text-fr-muted">
            <span class="truncate">{{ $offer->partner->name }} · {{ $offer->partner->type->label() }}</span>

            @if ($offer->partner->showsRating() || $distance !== null)
                <span class="shrink-0 whitespace-nowrap">
                    @if ($offer->partner->showsRating())
                        <span data-test="partner-rating">★ {{ $offer->partner->ratingLabel() }}</span>
                    @endif
                    @if ($offer->partner->showsRating() && $distance !== null) · @endif
                    @if ($distance !== null)
                        {{ __(':km км', ['km' => number_format((float) $distance, 1, ',', '')]) }}
                    @endif
                </span>
            @endif
        </div>

        <h2 class="fr-card-title mt-1 line-clamp-2 text-fr-ink">{{ $offer->title }}</h2>

        <div class="mt-auto flex items-end justify-between gap-3 pt-4">
            <span class="fr-text flex items-center gap-2 text-fr-ink-2">
                <flux:icon name="clock" variant="outline" class="size-5 shrink-0" />
                {{ $offer->pickupWindowLabel() }}
            </span>

            <span class="shrink-0 text-end">
                <span class="fr-price block text-fr-price">{{ \App\Support\Money::format($offer->price) }}</span>
                <span class="fr-caption">
                    <span class="text-fr-muted line-through">{{ \App\Support\Money::format($offer->original_price) }}</span>
                    <span class="text-fr-muted">·</span>
                    <span class="text-fr-discount-ink">−{{ $offer->discountPercent() }}%</span>
                </span>
            </span>
        </div>
    </div>
</a>

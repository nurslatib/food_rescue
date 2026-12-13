{{-- Картинка офера: фото товара (object-cover) или иконка типа заведения на фоне его цвета.
     $variant: card — лента (srcset, lazy), page — страница предложения (полное фото). --}}
@props(['offer', 'variant' => 'card'])

@php($colors = $offer->partner->type->defaultImageColors())

@if ($offer->hasPhoto())
    @if ($variant === 'card')
        <img
            src="{{ $offer->thumbUrl() }}"
            srcset="{{ $offer->thumbUrl() }} 400w, {{ $offer->imageUrl() }} 1200w"
            sizes="(min-width: 1024px) 384px, (min-width: 768px) 50vw, 100vw"
            width="400"
            height="200"
            alt="{{ $offer->imageAlt() }}"
            loading="lazy"
            decoding="async"
            {{ $attributes->class('object-cover') }}
            data-test="offer-thumb"
        >
    @else
        <img
            src="{{ $offer->imageUrl() }}"
            width="1200"
            height="675"
            alt="{{ $offer->imageAlt() }}"
            {{ $attributes->class('object-cover') }}
            data-test="offer-image"
        >
    @endif
@elseif ($offer->kind === \App\Enums\OfferKind::SurpriseBox)
    {{-- Сюрприз-бокс: фото крафт-пакета со знаком типа заведения (public/images/boxes/{type}.webp, 1376×768). --}}
    <img
        src="{{ $offer->partner->type->boxImageUrl() }}"
        width="1376"
        height="768"
        alt=""
        @if ($variant === 'card') loading="lazy" @endif
        decoding="async"
        {{ $attributes->class('object-cover') }}
        data-test="{{ $variant === 'card' ? 'offer-thumb' : 'offer-image' }}"
    >
@else
    {{-- Фон блока и цвет линий SVG — из одного места, PartnerType::defaultImageColors(). --}}
    <div {{ $attributes->class('flex items-center justify-center') }} style="background-color: {{ $colors['bg'] }}">
        <img
            src="{{ $offer->partner->type->defaultImageUrl() }}"
            width="400"
            height="200"
            alt=""
            @if ($variant === 'card') loading="lazy" @endif
            decoding="async"
            class="h-full w-full object-contain"
            data-test="{{ $variant === 'card' ? 'offer-thumb' : 'offer-image' }}"
        >
    </div>
@endif

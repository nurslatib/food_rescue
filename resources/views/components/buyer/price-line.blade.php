{{-- Цена на странице предложения: новая (price), старая зачёркнутая и бейдж скидки. --}}
@props(['offer'])

<div {{ $attributes->class('flex flex-wrap items-center gap-x-3 gap-y-1') }}>
    <span class="fr-price-lg text-fr-price">{{ \App\Support\Money::format($offer->price) }}</span>
    <span class="fr-text text-fr-muted line-through">{{ \App\Support\Money::format($offer->original_price) }}</span>
    <span class="fr-badge rounded-full bg-fr-discount-bg px-3 py-1.5 text-fr-discount-ink">−{{ $offer->discountPercent() }}%</span>
</div>

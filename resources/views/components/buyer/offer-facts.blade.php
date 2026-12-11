{{-- Три строки страницы предложения: окно выдачи, адрес и расстояние, остаток.
     $layout: sheet — телефон (строки в рамке, «Маршрут» ссылкой), panel — компьютер (строки через разделитель). --}}
@props(['offer', 'pickupNote', 'distance' => null, 'routeUrl', 'layout' => 'panel'])

@php($distanceLabel = $distance !== null ? \App\Support\Distance::format($distance) : null)

<ul {{ $attributes->class([
    'divide-y',
    'divide-fr-line rounded-[20px] border border-fr-line' => $layout === 'sheet',
    'divide-fr-line border-y border-fr-line' => $layout === 'panel',
]) }}>
    <li @class(['flex items-center gap-4', 'p-4' => $layout === 'sheet', 'py-4' => $layout === 'panel'])>
        <x-buyer.icon-box icon="clock" />
        <div class="min-w-0">
            <p class="fr-text font-bold text-fr-ink">{{ $offer->pickupWindowLabel() }}</p>
            <p class="fr-caption text-fr-muted" data-test="pickup-note">{{ $pickupNote }}</p>
        </div>
    </li>

    <li @class(['flex items-center gap-4', 'p-4' => $layout === 'sheet', 'py-4' => $layout === 'panel'])>
        <x-buyer.icon-box icon="map-pin" />
        <div class="min-w-0">
            @if ($layout === 'sheet')
                <p class="fr-text font-bold text-fr-ink">{{ $offer->partner->address }}@if ($distanceLabel) · {{ $distanceLabel }}@endif</p>
                <a href="{{ $routeUrl }}" class="fr-focus fr-caption inline-flex min-h-11 items-center text-fr-brand-soft-ink" data-test="2gis-link">{{ __('Маршрут') }}</a>
            @elseif ($distanceLabel)
                <p class="fr-text font-bold text-fr-ink">{{ __(':distance от вас', ['distance' => $distanceLabel]) }}</p>
                <p class="fr-caption text-fr-muted">{{ $offer->partner->address }}</p>
            @else
                <p class="fr-text font-bold text-fr-ink">{{ $offer->partner->address }}</p>
                <p class="fr-caption text-fr-muted">{{ $offer->partner->district->label() }}</p>
            @endif
        </div>
    </li>

    <li @class(['flex items-center gap-4', 'p-4' => $layout === 'sheet', 'py-4' => $layout === 'panel'])>
        <x-buyer.icon-box icon="cube" :tone="$offer->isLowStock() ? 'urgent' : 'brand'" />
        <div class="min-w-0">
            <p class="fr-text font-bold text-fr-ink" data-test="quantity-available">{{ __('Осталось :left из :total', ['left' => $offer->quantity_available, 'total' => $offer->quantity_total]) }}</p>
            <p class="fr-caption text-fr-muted">{{ __('Не больше :max в одной брони', ['max' => config('foodrescue.reservation.max_quantity_per_reservation')]) }}</p>
        </div>
    </li>
</ul>

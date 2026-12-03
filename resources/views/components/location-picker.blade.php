{{-- Карта с перетаскиваемым маркером. Координаты пишет в $wire.lat и $wire.lng (см. resources/js/app.js). --}}
@props(['lat', 'lng'])

<div
    x-data="locationPicker({
        lat: @js($lat),
        lng: @js($lng),
        zoom: @js(config('foodrescue.map.default_zoom')),
        deniedMessage: @js(__('Не удалось получить координаты. Разрешите доступ к геолокации или передвиньте маркер вручную.')),
    })"
    {{ $attributes->class('space-y-2') }}
>
    {{-- wire:ignore: Livewire не должен перерисовывать карту, ею управляет Leaflet. --}}
    <div wire:ignore x-ref="map" class="z-0 h-64 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"></div>

    <flux:button type="button" size="sm" icon="map-pin" x-on:click="useMyLocation" x-bind:disabled="locating">
        {{ __('Я сейчас в заведении') }}
    </flux:button>

    <flux:text x-show="error" x-text="error" class="text-red-600! dark:text-red-400!" x-cloak></flux:text>
</div>

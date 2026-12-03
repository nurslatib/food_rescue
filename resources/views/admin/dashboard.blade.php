<x-layouts::app :title="__('Панель администратора')">
    <flux:heading size="xl" level="1">{{ __('Панель администратора') }}</flux:heading>

    {{-- Модерация, отчёт по комиссии и метрики появятся на этапе 5. --}}
    <flux:callout class="mt-6" icon="clock">
        <flux:callout.text>{{ __('Здесь будут модерация заведений, отчёты и метрики.') }}</flux:callout.text>
    </flux:callout>
</x-layouts::app>

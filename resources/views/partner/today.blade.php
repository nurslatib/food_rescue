<x-layouts::app :title="__('Сегодня')">
    <flux:heading size="xl" level="1">{{ __('Сегодня') }}</flux:heading>

    @if (auth()->user()->partner)
        <flux:subheading class="mt-2">{{ auth()->user()->partner->name }}</flux:subheading>
    @endif

    {{-- Оферы, остатки и брони появятся на этапе 2. --}}
    <flux:callout class="mt-6" icon="clock">
        <flux:callout.text>{{ __('Здесь будут ваши предложения и брони на сегодня.') }}</flux:callout.text>
    </flux:callout>
</x-layouts::app>

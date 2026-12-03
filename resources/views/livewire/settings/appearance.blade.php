<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Оформление') }}</flux:heading>

    <x-settings.layout :heading="__('Оформление')" :subheading="__('Светлая или тёмная тема')">
        <flux:radio.group x-data variant="segmented" x-model="$flux.appearance">
            <flux:radio value="light" icon="sun">{{ __('Светлая') }}</flux:radio>
            <flux:radio value="dark" icon="moon">{{ __('Тёмная') }}</flux:radio>
            <flux:radio value="system" icon="computer-desktop">{{ __('Как в системе') }}</flux:radio>
        </flux:radio.group>
    </x-settings.layout>
</section>

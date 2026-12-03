<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Профиль') }}</flux:heading>

    <x-settings.layout :heading="__('Профиль')" :subheading="__('Имя, email и язык интерфейса')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Имя')" type="text" required autofocus autocomplete="name" />

            <flux:input
                :value="$phone"
                :label="__('Телефон')"
                :description="__('Телефон — это логин, изменить его нельзя.')"
                readonly
                disabled
            />

            <flux:input
                wire:model="email"
                :label="__('Email')"
                :description="__('Необязательно. Нужен, чтобы восстановить пароль.')"
                type="email"
                autocomplete="email"
            />

            <flux:select wire:model="locale" :label="__('Язык')">
                @foreach ($this->locales() as $value => $label)
                    <flux:select.option :value="$value">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit" data-test="update-profile-button">{{ __('Сохранить') }}</flux:button>
            </div>
        </form>
    </x-settings.layout>
</section>

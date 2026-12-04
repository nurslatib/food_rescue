<div class="mx-auto max-w-xl">
    <flux:heading size="xl" level="1">{{ __('Подключить заведение') }}</flux:heading>
    <flux:subheading class="mt-2">
        {{ __('Расскажите о заведении. После проверки администратором вы сможете публиковать предложения.') }}
    </flux:subheading>

    <form wire:submit="submit" class="mt-6 space-y-6">
        <flux:input wire:model="name" :label="__('Название')" required autofocus />

        <flux:select wire:model="type" :label="__('Тип заведения')" :placeholder="__('Выберите тип')" required>
            @foreach (\App\Enums\PartnerType::options() as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="district" :label="__('Район')" :placeholder="__('Выберите район')" required>
            @foreach (\App\Enums\District::options() as $value => $label)
                <flux:select.option :value="$value">{{ $label }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:input wire:model="address" :label="__('Адрес')" :placeholder="__('ул. Киевская, 95')" required />

        <flux:field>
            <flux:label>{{ __('Точка на карте') }}</flux:label>
            <flux:description>{{ __('Перетащите маркер ко входу в заведение. По этой точке покупатели найдут вас.') }}</flux:description>

            <x-location-picker :lat="$lat" :lng="$lng" />

            <flux:error name="lat" />
        </flux:field>

        <flux:input wire:model="phone" :label="__('Телефон заведения')" type="tel" required />

        <flux:input
            wire:model="email"
            :label="__('Ваш email')"
            :description="__('Обязателен: по нему вы восстановите пароль от кабинета.')"
            type="email"
            autocomplete="email"
            required
        />

        <flux:textarea wire:model="description" :label="__('Описание')" :placeholder="__('Что обычно остаётся к вечеру')" rows="3" />

        <flux:button variant="primary" type="submit" class="w-full" data-test="submit-application">
            {{ __('Отправить заявку') }}
        </flux:button>
    </form>
</div>

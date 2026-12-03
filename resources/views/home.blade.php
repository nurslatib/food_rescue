<x-layouts::public :title="__('Предложения')">
    <flux:heading size="xl" level="1">{{ __('Еда со скидкой рядом с вами') }}</flux:heading>
    <flux:subheading class="mt-2">
        {{ __('Пекарни, кофейни и кафе Бишкека продают то, что осталось к концу дня, со скидкой от :percent%.', ['percent' => config('foodrescue.offer.min_discount_percent')]) }}
    </flux:subheading>

    {{-- Лента оферов появится на этапе 3. --}}
    <flux:callout class="mt-6" icon="clock">
        <flux:callout.text>{{ __('Лента предложений скоро появится.') }}</flux:callout.text>
    </flux:callout>
</x-layouts::public>

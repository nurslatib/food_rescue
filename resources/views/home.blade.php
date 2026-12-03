<x-layouts::public :title="__('Предложения')">
    <flux:heading size="xl" level="1">{{ __('Еда со скидкой рядом с вами') }}</flux:heading>
    <flux:subheading class="mt-2">
        {{ __('Пекарни, кофейни и кафе Бишкека продают то, что осталось к концу дня, со скидкой от :percent%.', ['percent' => config('foodrescue.offer.min_discount_percent')]) }}
    </flux:subheading>

    {{-- Лента оферов появится на этапе 3. --}}
    <flux:callout class="mt-6" icon="clock">
        <flux:callout.text>{{ __('Лента предложений скоро появится.') }}</flux:callout.text>
    </flux:callout>

    {{-- Гостю ссылка тоже видна: после входа он вернётся на заявку. --}}
    @if (auth()->guest() || auth()->user()->can('create', \App\Models\Partner::class))
        <flux:text class="mt-10">
            {{ __('У вас пекарня, кофейня или кафе?') }}
            <flux:link :href="route('partner.apply')" wire:navigate data-test="apply-link">{{ __('Подключить заведение') }}</flux:link>
        </flux:text>
    @endif
</x-layouts::public>

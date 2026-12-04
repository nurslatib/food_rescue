<div class="mx-auto max-w-xl">
    <flux:heading size="xl" level="1">{{ __('Новое предложение') }}</flux:heading>

    @if ($this->yesterdayOffers->isNotEmpty())
        <flux:card class="mt-6 space-y-3" data-test="yesterday-offers">
            <flux:heading>{{ __('Повторить вчерашний') }}</flux:heading>

            @foreach ($this->yesterdayOffers as $offer)
                <div wire:key="yesterday-{{ $offer->id }}" class="flex items-center justify-between gap-2">
                    <flux:text>
                        {{ $offer->title }} · {{ $offer->pickup_start->format('H:i') }}–{{ $offer->pickup_end->format('H:i') }} · {{ \App\Support\Money::format($offer->price) }}
                    </flux:text>
                    <flux:button size="sm" icon="arrow-path" wire:click="repeat({{ $offer->id }})" data-test="repeat-{{ $offer->id }}">
                        {{ __('Повторить') }}
                    </flux:button>
                </div>
            @endforeach
        </flux:card>
    @endif

    <form wire:submit="publish" class="mt-6 space-y-6">
        <flux:radio.group wire:model.live="kind" :label="__('Что продаёте')" variant="segmented">
            @foreach (\App\Enums\OfferKind::options() as $value => $label)
                <flux:radio :value="$value" :label="$label" />
            @endforeach
        </flux:radio.group>

        <flux:input wire:model="title" :label="__('Название')" required />

        <flux:textarea
            wire:model="description"
            :label="$kind === 'surprise_box' ? __('Примерный состав') : __('Описание')"
            :placeholder="$kind === 'surprise_box' ? __('Например: 2 самсы, лепёшка, 3 булочки') : __('Например: торт «Медовик», 1 кг')"
            rows="2"
        />

        <div class="grid grid-cols-2 gap-4">
            <flux:input wire:model.live.debounce.400ms="original_price" :label="__('Обычная цена, сом')" inputmode="decimal" required />
            <flux:input wire:model.live.debounce.400ms="price" :label="__('Цена со скидкой, сом')" inputmode="decimal" required />
        </div>

        @php($discount = $this->discountPercent())
        @if ($discount !== null)
            @php($minDiscount = config('foodrescue.offer.min_discount_percent'))
            <flux:text data-test="discount-hint" @class(['text-green-600! dark:text-green-400!' => $discount >= $minDiscount, 'text-red-600! dark:text-red-400!' => $discount < $minDiscount])>
                @if ($discount >= $minDiscount)
                    {{ __('Скидка :percent%', ['percent' => $discount]) }}
                @else
                    {{ __('Скидка :percent% — нужно не меньше :min%', ['percent' => $discount, 'min' => $minDiscount]) }}
                @endif
            </flux:text>
        @endif

        <flux:input wire:model="quantity_total" type="number" min="1" :max="config('foodrescue.offer.max_quantity')" :label="__('Сколько штук')" inputmode="numeric" required />

        <flux:fieldset>
            <flux:legend>{{ __('Когда забирать') }}</flux:legend>

            <div class="flex flex-wrap gap-2">
                <flux:button size="sm" type="button" wire:click="useWindow('soon')">{{ __('Через час, на 2 часа') }}</flux:button>
                @foreach ($this->windowPresets() as $preset)
                    <flux:button size="sm" type="button" wire:click="useWindow('{{ $preset }}')">{{ str_replace('-', '–', $preset) }}</flux:button>
                @endforeach
            </div>

            <div class="mt-4 grid grid-cols-3 gap-4">
                <flux:select wire:model="pickup_day" :label="__('День')">
                    <flux:select.option value="today">{{ __('Сегодня') }}</flux:select.option>
                    <flux:select.option value="tomorrow">{{ __('Завтра') }}</flux:select.option>
                </flux:select>
                <flux:input wire:model="pickup_from" type="time" :label="__('С')" required />
                <flux:input wire:model="pickup_to" type="time" :label="__('До')" required />
            </div>

            <flux:error name="pickup_end" class="mt-2" />
        </flux:fieldset>

        @if ($kind === 'item')
            <flux:input wire:model="best_before" type="date" :min="today()->toDateString()" :label="__('Годен до')" required />
        @endif

        <flux:button variant="primary" type="submit" class="w-full" data-test="publish-offer">
            {{ __('Опубликовать') }}
        </flux:button>
    </form>
</div>

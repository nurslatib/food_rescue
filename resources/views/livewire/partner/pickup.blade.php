<div class="mx-auto max-w-md">
    <flux:heading size="xl" level="1">{{ __('Выдача') }}</flux:heading>
    <flux:subheading class="mt-1">{{ __('Попросите покупателя показать код брони.') }}</flux:subheading>

    @if ($confirmedMessage !== '')
        <flux:callout class="mt-6" icon="check-circle" color="green" data-test="pickup-confirmed">
            <flux:callout.text>{{ $confirmedMessage }}</flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="find" class="mt-6 space-y-4">
        <flux:input
            wire:model="code"
            :label="__('Код выдачи')"
            inputmode="numeric"
            autocomplete="off"
            autofocus
            class:input="text-center font-mono text-2xl tracking-[0.3em]"
            :placeholder="str_repeat('0', config('foodrescue.reservation.pickup_code_length'))"
        />

        <flux:button variant="primary" type="submit" class="w-full">{{ __('Найти бронь') }}</flux:button>
    </form>

    @if ($this->found->isNotEmpty())
        <div class="mt-6 space-y-3">
            @if ($this->found->count() > 1)
                <flux:text>{{ __('С этим кодом несколько броней. Уточните у покупателя имя и заказ.') }}</flux:text>
            @endif

            @foreach ($this->found as $reservation)
                <flux:card wire:key="found-{{ $reservation->id }}" class="space-y-3">
                    <div>
                        <flux:heading size="lg">{{ $reservation->user->name }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ $reservation->offer->title }} × {{ $reservation->quantity }} ·
                            {{-- Дата нужна, когда код совпал у сегодняшней и завтрашней брони. --}}
                            @unless ($reservation->offer->pickup_start->isToday())
                                {{ $reservation->offer->pickup_start->translatedFormat('j F') }},
                            @endunless
                            {{ $reservation->offer->pickup_start->format('H:i') }}–{{ $reservation->offer->pickup_end->format('H:i') }}
                        </flux:text>
                    </div>

                    <flux:text>
                        {{ __('К оплате:') }} <span class="text-lg font-semibold">{{ \App\Support\Money::format($reservation->total_price) }}</span>
                    </flux:text>

                    <flux:button variant="primary" icon="check" class="w-full" wire:click="confirm({{ $reservation->id }})" data-test="confirm-{{ $reservation->id }}">
                        {{ __('Выдать') }}
                    </flux:button>
                </flux:card>
            @endforeach
        </div>
    @endif
</div>

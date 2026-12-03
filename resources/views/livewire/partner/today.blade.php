{{-- Обновляемся раз в 30 секунд, чтобы новые брони появлялись без перезагрузки. --}}
<div wire:poll.30s class="mx-auto max-w-3xl">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Сегодня') }}</flux:heading>
            <flux:subheading class="mt-1">{{ $this->partner->name }}</flux:subheading>
        </div>

        <div class="flex gap-2">
            <flux:button :href="route('partner.pickup')" icon="qr-code" wire:navigate>{{ __('Выдача') }}</flux:button>
            @can('create', \App\Models\Offer::class)
                <flux:button :href="route('partner.offers.create')" variant="primary" icon="plus" wire:navigate>{{ __('Новое предложение') }}</flux:button>
            @endcan
        </div>
    </div>

    <flux:error name="offer" class="mt-4" />

    @session('status')
        <flux:callout class="mt-6" icon="check-circle" color="green" data-test="status-message">
            <flux:callout.text>{{ $value }}</flux:callout.text>
        </flux:callout>
    @endsession

    @switch($this->partner->status)
        @case(\App\Enums\PartnerStatus::Pending)
            <flux:callout class="mt-6" icon="clock" color="amber" data-test="partner-pending">
                <flux:callout.heading>{{ __('Заявка на модерации') }}</flux:callout.heading>
                <flux:callout.text>{{ __('Администратор проверит заведение. После одобрения вы сможете публиковать предложения.') }}</flux:callout.text>
            </flux:callout>
            @break

        @case(\App\Enums\PartnerStatus::Suspended)
            <flux:callout class="mt-6" icon="exclamation-triangle" color="red" data-test="partner-suspended">
                <flux:callout.heading>{{ __('Заведение приостановлено') }}</flux:callout.heading>
                <flux:callout.text>{{ __('Ваши предложения скрыты от покупателей. Уже забронированные заказы можно выдать.') }}</flux:callout.text>
            </flux:callout>
            @break
    @endswitch

    <div class="mt-6 space-y-4">
        @forelse ($this->offers as $offer)
            <flux:card wire:key="offer-{{ $offer->id }}" class="space-y-4">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <flux:heading size="lg">{{ $offer->title }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ $offer->kind->label() }} ·
                            {{ $offer->pickup_start->format('H:i') }}–{{ $offer->pickup_end->format('H:i') }}
                            @unless ($offer->pickup_start->isToday())
                                ({{ $offer->pickup_start->translatedFormat('j F') }})
                            @endunless
                        </flux:text>
                    </div>

                    <flux:badge :color="$offer->status->color()">{{ $offer->status->label() }}</flux:badge>
                </div>

                <div class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
                    <span>
                        <span class="font-semibold">{{ \App\Support\Money::format($offer->price) }}</span>
                        <span class="text-zinc-500 line-through">{{ \App\Support\Money::format($offer->original_price) }}</span>
                    </span>
                    <span data-test="offer-quantity">
                        {{ __('Осталось :available из :total', ['available' => $offer->quantity_available, 'total' => $offer->quantity_total]) }}
                    </span>
                </div>

                @if ($offer->reservations->isNotEmpty())
                    <ul class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                        @foreach ($offer->reservations as $reservation)
                            <li wire:key="reservation-{{ $reservation->id }}" class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
                                <span>
                                    {{ $reservation->user->name }} · {{ $reservation->quantity }} {{ __('шт.') }} · {{ \App\Support\Money::format($reservation->total_price) }}
                                    @can('viewBuyerPhone', $reservation)
                                        <a href="tel:{{ $reservation->user->phone }}" class="ms-1 underline" data-test="buyer-phone">{{ \App\Support\Phone::format($reservation->user->phone) }}</a>
                                    @endcan
                                </span>
                                <flux:badge size="sm" :color="$reservation->status->color()">{{ $reservation->status->label() }}</flux:badge>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <flux:text>{{ __('Броней пока нет.') }}</flux:text>
                @endif

                @if ($offer->isCancellable())
                    <flux:button
                        size="sm"
                        variant="ghost"
                        icon="x-mark"
                        wire:click="cancel({{ $offer->id }})"
                        wire:confirm="{{ __('Снять предложение с продажи? Уже сделанные брони останутся в силе, их нужно будет выдать.') }}"
                        data-test="cancel-offer-{{ $offer->id }}"
                    >
                        {{ __('Снять с продажи') }}
                    </flux:button>
                @endif
            </flux:card>
        @empty
            <flux:callout icon="shopping-bag">
                <flux:callout.text>{{ __('На сегодня предложений нет.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</div>

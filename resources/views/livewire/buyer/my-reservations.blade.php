<div class="mx-auto max-w-xl">
    <flux:heading size="xl" level="1">{{ __('Мои брони') }}</flux:heading>

    @session('status')
        <flux:callout class="mt-6" icon="check-circle" color="green" data-test="status-message">
            <flux:callout.text>{{ $value }}</flux:callout.text>
        </flux:callout>
    @endsession

    <flux:error name="reservation" class="mt-4" />

    <div class="mt-6 space-y-4">
        @forelse ($this->active as $reservation)
            <flux:card wire:key="active-{{ $reservation->id }}" class="space-y-3" data-test="active-reservation">
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <flux:heading size="lg">{{ $reservation->offer->title }} × {{ $reservation->quantity }}</flux:heading>
                        <flux:text class="mt-1">{{ $reservation->offer->partner->name }}, {{ $reservation->offer->partner->address }}</flux:text>
                    </div>
                    <flux:badge :color="$reservation->status->color()">{{ $reservation->status->label() }}</flux:badge>
                </div>

                <div class="rounded-lg bg-zinc-100 py-4 text-center dark:bg-zinc-900">
                    <flux:text class="text-xs">{{ __('Код выдачи') }}</flux:text>
                    <div class="font-mono text-4xl font-semibold tracking-[0.3em]" data-test="pickup-code">{{ $reservation->pickup_code }}</div>
                </div>

                <flux:text>
                    {{ __('Забрать :date, :from–:to', [
                        'date' => $reservation->offer->pickup_start->translatedFormat('j F'),
                        'from' => $reservation->offer->pickup_start->format('H:i'),
                        'to' => $reservation->offer->pickup_end->format('H:i'),
                    ]) }}
                    · {{ __('К оплате на месте: :total', ['total' => \App\Support\Money::format($reservation->total_price)]) }}
                </flux:text>

                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" :href="route('offers.show', $reservation->offer_id)" wire:navigate>{{ __('Адрес и карта') }}</flux:button>

                    @if ($reservation->isCancellable())
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="x-mark"
                            wire:click="cancel({{ $reservation->id }})"
                            wire:confirm="{{ __('Отменить бронь?') }}"
                            data-test="cancel-reservation-{{ $reservation->id }}"
                        >
                            {{ __('Отменить') }}
                        </flux:button>
                    @else
                        <flux:text class="self-center text-xs">{{ __('Окно выдачи уже началось, отменить нельзя.') }}</flux:text>
                    @endif
                </div>
            </flux:card>
        @empty
            <flux:callout icon="shopping-bag">
                <flux:callout.text>
                    {{ __('Активных броней нет.') }}
                    <flux:link :href="route('home')" wire:navigate>{{ __('Посмотреть предложения') }}</flux:link>
                </flux:callout.text>
            </flux:callout>
        @endforelse
    </div>

    @if ($this->past->isNotEmpty())
        <flux:heading size="lg" class="mt-10">{{ __('История') }}</flux:heading>

        <ul class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($this->past as $reservation)
                <li wire:key="past-{{ $reservation->id }}" class="flex items-center justify-between gap-2 py-2 text-sm">
                    <span>
                        {{ $reservation->offer->partner->name }} · {{ $reservation->offer->title }} × {{ $reservation->quantity }}
                        <span class="text-zinc-500 dark:text-zinc-400">· {{ $reservation->reserved_at->translatedFormat('j F') }}</span>
                        @if ($reservation->cancelled_by === \App\Enums\CancelledBy::Partner)
                            <span class="block text-zinc-500 dark:text-zinc-400" data-test="cancelled-by-partner">
                                {{ __('Отменено заведением: :reason', ['reason' => $reservation->cancelReasonText()]) }}
                            </span>
                        @endif

                        @if ($reservation->dispute_resolved_at)
                            <span class="block text-zinc-500 dark:text-zinc-400" data-test="dispute-resolved-{{ $reservation->id }}">
                                {{ __('Спор разобран администратором :date: «:status».', ['date' => $reservation->dispute_resolved_at->translatedFormat('j F'), 'status' => $reservation->status->label()]) }}
                            </span>
                        @endif

                        @if ($reservation->status === \App\Enums\ReservationStatus::Disputed)
                            <span class="block text-zinc-500 dark:text-zinc-400" data-test="disputed-{{ $reservation->id }}">
                                {{ __('Спор открыт: «:reason». Разберёт администратор.', ['reason' => $reservation->dispute_reason->label()]) }}
                            </span>
                        @endif

                        @if ($reservation->review)
                            <span class="block text-zinc-500 dark:text-zinc-400" data-test="my-review-{{ $reservation->id }}">
                                {{ __('Ваша оценка: :rating из 5', ['rating' => $reservation->review->rating]) }}
                            </span>
                        @elseif ($reservation->canReview())
                            @can('review', $reservation)
                                <flux:button size="xs" icon="star" class="mt-1" wire:click="startReview({{ $reservation->id }})" data-test="review-{{ $reservation->id }}">
                                    {{ __('Оставить отзыв') }}
                                </flux:button>
                            @endcan
                        @endif

                        {{-- Спор по no-show: две кнопки, без комментария (правило 9). --}}
                        @if ($reservation->canDispute())
                            @can('dispute', $reservation)
                                <span class="mt-1 flex flex-wrap gap-2">
                                    @foreach (\App\Enums\DisputeReason::cases() as $reason)
                                        <flux:button
                                            size="xs"
                                            wire:click="dispute({{ $reservation->id }}, '{{ $reason->value }}')"
                                            wire:confirm="{{ __('Открыть спор: «:reason»?', ['reason' => $reason->label()]) }}"
                                            data-test="dispute-{{ $reservation->id }}-{{ $reason->value }}"
                                        >
                                            {{ $reason->label() }}
                                        </flux:button>
                                    @endforeach
                                </span>
                            @endcan
                        @endif
                    </span>
                    {{-- reserved в истории — срок выдачи прошёл, планировщик ещё не отметил no-show.
                         Подпись та же, что у no_show: для покупателя это одно и то же. --}}
                    @if ($reservation->status === \App\Enums\ReservationStatus::Reserved)
                        <flux:badge size="sm" :color="\App\Enums\ReservationStatus::NoShow->color()">{{ \App\Enums\ReservationStatus::NoShow->label() }}</flux:badge>
                    @else
                        <flux:badge size="sm" :color="$reservation->status->color()">{{ $reservation->status->label() }}</flux:badge>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Отзыв: оценку видят покупатели (средней), комментарий — только заведение и без вашего имени. --}}
    <flux:modal name="review" class="w-full max-w-md">
        <form wire:submit="submitReview" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Отзыв о заведении') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Комментарий увидит только заведение, без вашего имени.') }}</flux:text>
            </div>

            <flux:error name="rating" />

            <flux:radio.group wire:model="rating" :label="__('Оценка')" variant="segmented">
                @foreach (range(1, 5) as $value)
                    <flux:radio :value="$value" :label="$value.' ★'" />
                @endforeach
            </flux:radio.group>

            <flux:textarea wire:model="comment" :label="__('Комментарий')" rows="3" maxlength="1000" />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Не сейчас') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="primary" data-test="submit-review">{{ __('Отправить') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

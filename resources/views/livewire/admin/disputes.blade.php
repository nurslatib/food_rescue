<div class="mx-auto max-w-4xl">
    <flux:heading size="xl" level="1">{{ __('Споры') }}</flux:heading>
    <flux:subheading class="mt-1">
        {{ __('Покупатель открыл спор после отметки «Не получено». Выдано — бронь станет выданной с комиссией в месяце разбора; не получено — неявка остаётся; заведение не выдало — бронь отменяется по вине заведения, без комиссии.') }}
    </flux:subheading>

    <flux:error name="reservation" class="mt-4" />

    <div class="mt-6 space-y-4">
        @forelse ($this->disputes as $reservation)
            <flux:card wire:key="dispute-{{ $reservation->id }}" class="space-y-3" data-test="dispute-{{ $reservation->id }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div>
                        <flux:heading size="lg">{{ $reservation->offer->partner->name }} · {{ $reservation->offer->title }}</flux:heading>
                        <flux:text class="mt-1">
                            {{ $reservation->offer->pickup_start->translatedFormat('j F') }},
                            {{ $reservation->offer->pickup_start->format('H:i') }}–{{ $reservation->offer->pickup_end->format('H:i') }}
                            · × {{ $reservation->quantity }} · {{ \App\Support\Money::format($reservation->total_price) }}
                        </flux:text>
                    </div>
                    <flux:badge color="amber" size="sm">{{ $reservation->dispute_reason->label() }}</flux:badge>
                </div>

                <dl class="grid gap-1 text-sm sm:grid-cols-2">
                    <div><dt class="inline text-zinc-500">{{ __('Покупатель') }}:</dt> <dd class="inline">{{ $reservation->user->name }} · {{ \App\Support\Phone::format($reservation->user->phone) }}</dd></div>
                    <div><dt class="inline text-zinc-500">{{ __('Телефон заведения') }}:</dt> <dd class="inline">{{ \App\Support\Phone::format($reservation->offer->partner->phone) }}</dd></div>
                    <div><dt class="inline text-zinc-500">{{ __('Отмечено «Не получено»') }}:</dt> <dd class="inline">{{ $reservation->no_show_at->translatedFormat('j F, H:i') }}</dd></div>
                    <div><dt class="inline text-zinc-500">{{ __('Спор открыт') }}:</dt> <dd class="inline">{{ $reservation->disputed_at->translatedFormat('j F, H:i') }}</dd></div>
                </dl>

                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Enums\DisputeOutcome::cases() as $outcome)
                        <flux:button
                            size="sm"
                            :variant="$outcome === \App\Enums\DisputeOutcome::NotGiven ? 'danger' : 'outline'"
                            wire:click="resolve({{ $reservation->id }}, '{{ $outcome->value }}')"
                            wire:confirm="{{ __('Решение: «:outcome»?', ['outcome' => $outcome->label()]) }}"
                            data-test="resolve-{{ $reservation->id }}-{{ $outcome->value }}"
                        >
                            {{ $outcome->label() }}
                        </flux:button>
                    @endforeach
                </div>
            </flux:card>
        @empty
            <flux:callout icon="check-circle">
                <flux:callout.text>{{ __('Открытых споров нет.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</div>

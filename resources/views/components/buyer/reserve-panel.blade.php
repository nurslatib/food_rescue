{{-- Степпер и кнопка брони. Один компонент для телефона (закреплённая панель) и компьютера
     (боковая панель): меняется только раскладка, логика одна — OfferShow::reserve().
     Если бронировать нельзя — кнопка неактивна, под ней причина из ReserveOffer::blockReason(). --}}
@props(['reason', 'maxQuantity', 'totals', 'cancelNote'])

@php($user = auth()->user())

<div {{ $attributes }}>
    @error('reservation')
        <p class="fr-caption mb-3 rounded-xl bg-fr-urgent-bg px-4 py-3 text-fr-urgent-ink" role="alert">{{ $message }}</p>
    @enderror
    @error('quantity')
        <p class="fr-caption mb-3 rounded-xl bg-fr-urgent-bg px-4 py-3 text-fr-urgent-ink" role="alert">{{ $message }}</p>
    @enderror

    @if ($reason === \App\Enums\ReserveBlockReason::Guest)
        {{-- Гость: ссылка на вход. С JS reserve() запомнит эту страницу, и после входа покупатель вернётся сюда. --}}
        <a href="{{ route('login') }}" wire:click.prevent="reserve" class="fr-focus fr-text flex h-14 w-full items-center justify-center rounded-[14px] bg-fr-brand px-5 font-extrabold text-fr-on-brand hover:bg-fr-brand-hover" data-test="login-to-reserve">
            {{ __('Войти, чтобы забронировать') }}
        </a>
    @elseif ($reason)
        <button type="button" disabled class="fr-text flex h-14 w-full cursor-not-allowed items-center justify-center rounded-[14px] bg-fr-surface-2 px-5 font-extrabold text-fr-muted" data-test="reserve-disabled">
            {{ __('Забронировать') }}
        </button>
        <p class="fr-caption mt-3 text-center text-fr-ink-2" data-test="reserve-blocked">
            {{ $reason->message($user) }}
            @if ($reason === \App\Enums\ReserveBlockReason::AlreadyReserved || $reason === \App\Enums\ReserveBlockReason::ActiveLimit)
                <a href="{{ route('reservations.index') }}" wire:navigate class="fr-focus rounded text-fr-brand-soft-ink underline underline-offset-4">{{ __('Мои брони') }}</a>
            @endif
        </p>
    @else
        <form wire:submit="reserve" x-data="{ q: $wire.entangle('quantity'), max: @js($maxQuantity), totals: @js($totals) }" class="flex gap-3">
            <div class="flex h-14 shrink-0 items-center rounded-[14px] border border-fr-line">
                <button type="button" x-on:click="q = Math.max(1, q - 1)" x-bind:disabled="q <= 1" class="fr-focus flex size-11 items-center justify-center rounded-xl text-fr-ink disabled:text-fr-muted" aria-label="{{ __('Меньше') }}">
                    <flux:icon name="minus" variant="micro" />
                </button>
                <span class="fr-card-title w-6 text-center text-fr-ink" x-text="q" aria-live="polite">1</span>
                <button type="button" x-on:click="q = Math.min(max, q + 1)" x-bind:disabled="q >= max" class="fr-focus flex size-11 items-center justify-center rounded-xl text-fr-ink disabled:text-fr-muted" aria-label="{{ __('Больше') }}">
                    <flux:icon name="plus" variant="micro" />
                </button>
            </div>

            <button type="submit" class="fr-focus fr-text flex h-14 min-w-0 flex-1 items-center justify-center rounded-[14px] bg-fr-brand px-4 font-extrabold whitespace-nowrap text-fr-on-brand hover:bg-fr-brand-hover" data-test="reserve-button">
                {{ __('Забронировать') }} · <span class="ms-1" x-text="totals[q]">{{ $totals[1] }}</span>
            </button>
        </form>
        <p class="fr-caption mt-3 text-center text-fr-muted">{{ $cancelNote }}</p>
    @endif
</div>

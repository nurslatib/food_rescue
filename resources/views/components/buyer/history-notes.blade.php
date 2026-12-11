{{-- Подпись под строкой истории: причина отмены заведением, спор, отзыв.
     Один компонент для списка (телефон) и таблицы (md+). --}}
@props(['reservation'])

@if ($reservation->cancelled_by === \App\Enums\CancelledBy::Partner)
    <span data-test="cancelled-by-partner">{{ __('Отменено заведением: :reason', ['reason' => $reservation->cancelReasonText()]) }}</span>
@endif

@if ($reservation->dispute_resolved_at)
    <span class="block" data-test="dispute-resolved-{{ $reservation->id }}">
        {{ __('Спор разобран администратором :date: «:status».', ['date' => $reservation->dispute_resolved_at->translatedFormat('j F'), 'status' => $reservation->status->label()]) }}
    </span>
@endif

@if ($reservation->status === \App\Enums\ReservationStatus::Disputed)
    <span class="block" data-test="disputed-{{ $reservation->id }}">
        {{ __('Спор открыт: «:reason». Разберёт администратор.', ['reason' => $reservation->dispute_reason->label()]) }}
    </span>
@endif

@if ($reservation->review)
    {{-- Звёздочку читалка экрана произносит плохо — для неё полная фраза. --}}
    <span data-test="my-review-{{ $reservation->id }}" aria-label="{{ __('Ваша оценка: :rating из 5', ['rating' => $reservation->review->rating]) }}">
        {{ __('★ :rating — ваш отзыв', ['rating' => $reservation->review->rating]) }}
    </span>
@elseif ($reservation->canReview())
    @can('review', $reservation)
        <button type="button" wire:click="startReview({{ $reservation->id }})" class="fr-focus inline-flex min-h-11 items-center rounded font-bold text-fr-brand-soft-ink" data-test="review-{{ $reservation->id }}">
            {{ __('Оставить отзыв') }}
        </button>
    @endcan
@endif

{{-- Спор по no-show: две кнопки, без комментария (правило 9). --}}
@if ($reservation->canDispute())
    @can('dispute', $reservation)
        <span class="mt-2 flex flex-wrap gap-2">
            @foreach (\App\Enums\DisputeReason::cases() as $reason)
                <button
                    type="button"
                    wire:click="dispute({{ $reservation->id }}, '{{ $reason->value }}')"
                    wire:confirm="{{ __('Открыть спор: «:reason»?', ['reason' => $reason->label()]) }}"
                    class="fr-focus fr-caption inline-flex min-h-11 items-center rounded-xl border border-fr-line px-3 text-fr-ink hover:border-fr-muted"
                    data-test="dispute-{{ $reservation->id }}-{{ $reason->value }}"
                >{{ $reason->label() }}</button>
            @endforeach
        </span>
    @endcan
@endif

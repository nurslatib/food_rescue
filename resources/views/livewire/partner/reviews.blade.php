<div class="mx-auto max-w-3xl">
    <flux:heading size="xl" level="1">{{ __('Отзывы') }}</flux:heading>
    <flux:subheading class="mt-1">
        @if ($this->partner->rating_count > 0)
            {{ __('Средняя оценка :avg из 5, отзывов: :count.', ['avg' => $this->partner->ratingLabel(), 'count' => $this->partner->rating_count]) }}
        @endif
        {{ __('Покупатели видят среднюю оценку от :min отзывов. Комментарии видите только вы, имена покупателей скрыты.', ['min' => config('foodrescue.rating.min_reviews')]) }}
    </flux:subheading>

    <div class="mt-6 space-y-3">
        @forelse ($this->reviews as $review)
            <flux:card wire:key="review-{{ $review->id }}" class="space-y-1" data-test="review">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-semibold">{{ str_repeat('★', $review->rating) }}<span class="text-zinc-400">{{ str_repeat('★', 5 - $review->rating) }}</span></span>
                    <flux:text class="text-xs">{{ $review->reservation->offer->title }} · {{ $review->created_at->translatedFormat('j F') }}</flux:text>
                </div>
                @if ($review->comment)
                    <flux:text>{{ $review->comment }}</flux:text>
                @endif
            </flux:card>
        @empty
            <flux:callout icon="star">
                <flux:callout.text>{{ __('Отзывов пока нет.') }}</flux:callout.text>
            </flux:callout>
        @endforelse
    </div>
</div>

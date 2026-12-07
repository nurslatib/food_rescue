{{-- Рейтинг заведения для покупателей: только от rating.min_reviews отзывов, без комментариев. --}}
@props(['partner'])

@if ($partner->showsRating())
    <span {{ $attributes->class('whitespace-nowrap') }} data-test="partner-rating">★ {{ $partner->ratingLabel() }} ({{ $partner->rating_count }})</span>
@endif

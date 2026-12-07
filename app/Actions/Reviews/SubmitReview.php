<?php

namespace App\Actions\Reviews;

use App\Models\Partner;
use App\Models\Reservation;
use App\Models\Review;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Отзыв о заведении (правило 10): своя бронь в статусе picked_up, один раз
 * и не позже review.window_hours после выдачи. Право (своя бронь) проверяет
 * ReservationPolicy, оценку 1–5 и длину комментария — форма.
 */
class SubmitReview
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, int $rating, ?string $comment = null): Review
    {
        return DB::transaction(function () use ($reservation, $rating, $comment) {
            // Порядок блокировок: reservation → partner (см. CLAUDE.md).
            // Блокировка брони не даёт двум запросам оставить по ней два отзыва.
            $reservation = Reservation::with(['offer', 'review'])->lockForUpdate()->findOrFail($reservation->id);

            if (! $reservation->canReview()) {
                throw ValidationException::withMessages([
                    'rating' => __('Оставить отзыв по этой брони уже нельзя.'),
                ]);
            }

            $review = new Review(['rating' => $rating, 'comment' => filled($comment) ? trim($comment) : null]);
            $review->reservation_id = $reservation->id;
            $review->user_id = $reservation->user_id;
            $review->partner_id = $reservation->offer->partner_id;
            $review->save();

            $this->recalculateRating($review->partner_id);

            return $review;
        }, attempts: 3);
    }

    /**
     * Пересчёт рейтинга под блокировкой строки заведения. Без неё два отзыва,
     * оставленные одновременно, могли бы посчитать среднее каждый без чужого
     * отзыва, и последний записанный рейтинг потерял бы один из них.
     * Запрос AVG выполняется уже после блокировки, поэтому видит все
     * закоммиченные к этому моменту отзывы.
     */
    private function recalculateRating(int $partnerId): void
    {
        $partner = Partner::lockForUpdate()->findOrFail($partnerId);

        $stats = Review::query()
            ->where('partner_id', $partnerId)
            ->selectRaw('round(avg(rating), 2) as rating_avg, count(*) as rating_count')
            ->toBase()
            ->first();

        $partner->rating_avg = (string) $stats->rating_avg;
        $partner->rating_count = (int) $stats->rating_count;
        $partner->save();
    }
}

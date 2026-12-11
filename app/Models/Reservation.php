<?php

namespace App\Models;

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeReason;
use App\Enums\ReservationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Бронь покупателя. Цены — в тыйынах.
 *
 * @property int $id
 * @property int $offer_id
 * @property int $user_id
 * @property int $quantity
 * @property int $unit_price
 * @property int $total_price
 * @property int|null $commission_amount
 * @property string $pickup_code
 * @property ReservationStatus $status
 * @property CarbonImmutable $reserved_at
 * @property CarbonImmutable|null $picked_up_at
 * @property CarbonImmutable|null $cancelled_at
 * @property CancelledBy|null $cancelled_by
 * @property CancelReasonCode|null $cancel_reason_code
 * @property string|null $cancel_reason
 * @property CarbonImmutable|null $no_show_at
 * @property CarbonImmutable|null $disputed_at
 * @property DisputeReason|null $dispute_reason
 * @property CarbonImmutable|null $dispute_resolved_at
 * @property int|null $dispute_resolved_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
// Из формы приходит только количество. Цены, код и статусы заполняют Actions.
#[Fillable(['quantity'])]
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'quantity' => 'integer',
            'unit_price' => 'integer',
            'total_price' => 'integer',
            'commission_amount' => 'integer',
            'reserved_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancelled_by' => CancelledBy::class,
            'cancel_reason_code' => CancelReasonCode::class,
            'no_show_at' => 'datetime',
            'disputed_at' => 'datetime',
            'dispute_resolved_at' => 'datetime',
            'dispute_reason' => DisputeReason::class,
        ];
    }

    /**
     * Активные брони (правило 4): статус reserved и pickup_end + no_show_grace_minutes
     * ещё не прошло. То же правило для одной брони — isActive() ниже: меняете одно —
     * меняйте и другое (их согласованность проверяет тест). Статус — с именем таблицы,
     * чтобы скоуп работал и в запросах с join к offers.
     *
     * @param  Builder<Reservation>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('reservations.status', ReservationStatus::Reserved)
            ->whereHas('offer', fn (Builder $offer) => $offer->where(
                'pickup_end', '>', now()->subMinutes(config('foodrescue.reservation.no_show_grace_minutes')),
            ));
    }

    /**
     * Активна ли бронь: то же правило, что в скоупе active(). Бронь reserved
     * после этого срока активной не считается, даже если планировщик ещё
     * не отметил её no_show. Нужна загруженная связь offer.
     */
    public function isActive(): bool
    {
        return $this->status === ReservationStatus::Reserved
            && $this->offer->pickup_end
                ->addMinutes(config('foodrescue.reservation.no_show_grace_minutes'))
                ->isFuture();
    }

    /**
     * До какого момента покупатель может отменить бронь (правило 6): до начала окна
     * выдачи ИЛИ в первые cancel_grace_minutes после брони (вдруг ошибся), но не позже
     * конца окна: min(max(pickup_start, reserved_at + 10 мин), pickup_end).
     * Статическая версия — для брони, которой ещё нет (строка «Отменить можно до…»
     * на странице предложения): одно правило — одно место.
     */
    public static function cancelDeadline(Offer $offer, CarbonInterface $reservedAt): CarbonImmutable
    {
        $graceEnds = CarbonImmutable::instance($reservedAt)->addMinutes(config('foodrescue.reservation.cancel_grace_minutes'));

        return $offer->pickup_start->max($graceEnds)->min($offer->pickup_end);
    }

    /**
     * Срок отмены этой брони; null — бронь уже не reserved, отменять нечего.
     * Нужна загруженная связь offer.
     */
    public function cancellableUntil(): ?CarbonImmutable
    {
        if ($this->status !== ReservationStatus::Reserved) {
            return null;
        }

        return self::cancelDeadline($this->offer, $this->reserved_at);
    }

    /**
     * Можно ли отменить сейчас. Строгость границ та же, что была всегда:
     * начало и конец окна — строго «до», а «первые 10 минут после брони» —
     * включительно (ровно на 10-й минуте ещё можно).
     */
    public function isCancellable(): bool
    {
        $until = $this->cancellableUntil();

        if ($until === null) {
            return false;
        }

        $graceEnds = $this->reserved_at->addMinutes(config('foodrescue.reservation.cancel_grace_minutes'));

        return now()->lessThan($until)
            || (now()->equalTo($until) && $until->equalTo($graceEnds) && $until->lessThan($this->offer->pickup_end));
    }

    /**
     * Можно ли оспорить no-show (правило 9): не позже dispute.window_hours после отметки.
     */
    public function canDispute(): bool
    {
        // disputed_at === null: спор по брони открывается один раз. Если админ
        // вернул бронь в no_show, второй раз спорить нельзя.
        return $this->status === ReservationStatus::NoShow
            && $this->disputed_at === null
            && $this->no_show_at !== null
            && ! $this->no_show_at->addHours(config('foodrescue.dispute.window_hours'))->isPast();
    }

    /**
     * Можно ли оставить отзыв (правило 10): выданная бронь, отзыва ещё нет,
     * с выдачи прошло не больше review.window_hours. Нужна загруженная связь review.
     */
    public function canReview(): bool
    {
        return $this->status === ReservationStatus::PickedUp
            && $this->picked_up_at !== null
            && $this->review === null
            && ! $this->picked_up_at->addHours(config('foodrescue.review.window_hours'))->isPast();
    }

    /**
     * Причина отмены заведением для покупателя: подпись кода на его языке
     * или свой текст заведения для «Другое».
     */
    public function cancelReasonText(): ?string
    {
        return $this->cancel_reason_code === CancelReasonCode::Other
            ? $this->cancel_reason
            : $this->cancel_reason_code?->label();
    }

    /**
     * @return BelongsTo<Offer, $this>
     */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}

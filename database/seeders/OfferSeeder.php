<?php

namespace Database\Seeders;

use App\Actions\Reservations\ResolveDispute;
use App\Actions\Reviews\SubmitReview;
use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeOutcome;
use App\Enums\DisputeReason;
use App\Enums\OfferStatus;
use App\Enums\PartnerStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Оферы «на сегодня» во всех статусах и брони к ним.
 * Время считается от момента запуска сида, поэтому данные всегда свежие.
 */
class OfferSeeder extends Seeder
{
    public function run(): void
    {
        $aigul = User::where('phone', '+996555000001')->sole();
        $bakyt = User::where('phone', '+996555000002')->sole();
        $ermek = User::where('phone', '+996555000003')->sole();

        $tandyr = Partner::where('name', 'Тёплый тандыр')->sole();
        $coffee = Partner::where('name', 'Зерно и пар')->sole();
        $now = now();

        // У «Тёплого тандыра» оферы во всех статусах: удобно смотреть кабинет партнёра.
        $boxNow = $this->offer($tandyr, [
            'title' => 'Сюрприз-бокс с выпечкой',
            'description' => 'Примерно: 2 самсы, лепёшка, 3 булочки.',
            'original_price' => 60000,
            'price' => 30000,
            'quantity_total' => 6,
            // Окно выдачи уже идёт — фильтр «можно забрать сейчас».
            'pickup_start' => $now->subMinutes(30),
            'pickup_end' => $now->addHours(2),
        ]);
        $this->reserve($boxNow, $aigul, 2);
        $this->reserve($boxNow, $bakyt, 1);
        $this->reserve($boxNow, $bakyt, 1, ReservationStatus::Cancelled);

        $soldOut = $this->offer($tandyr, [
            'title' => 'Лепёшки из тандыра',
            'description' => 'Набор из 4 лепёшек.',
            'original_price' => 20000,
            'price' => 12000,
            'quantity_total' => 2,
            'pickup_start' => $now->addHour(),
            'pickup_end' => $now->addHours(3),
        ]);
        $this->reserve($soldOut, $aigul, 1);
        $this->reserve($soldOut, $bakyt, 1);

        $expired = $this->offer($tandyr, [
            'title' => 'Утренний сюрприз-бокс',
            'description' => 'Круассаны и булочки с утра.',
            'original_price' => 50000,
            'price' => 25000,
            'quantity_total' => 4,
            'pickup_start' => $now->subHours(4),
            'pickup_end' => $now->subHours(2),
        ], OfferStatus::Expired);
        $pickedUp = $this->reserve($expired, $aigul, 1, ReservationStatus::PickedUp);
        $this->reserve($expired, $ermek, 1, ReservationStatus::NoShow);

        $this->offer($tandyr, [
            'title' => 'Самса с тыквой',
            'description' => 'Отменили: всё раскупили днём.',
            'original_price' => 15000,
            'price' => 9000,
            'quantity_total' => 5,
            'pickup_start' => $now->addHours(2),
            'pickup_end' => $now->addHours(4),
        ], OfferStatus::Cancelled);

        // Вчерашний офер — для кнопки «Повторить вчерашний» в форме публикации.
        $yesterday = $this->offer($tandyr, [
            'title' => 'Вечерний сюрприз-бокс',
            'description' => 'Примерно: 3 самсы, 2 лепёшки, сладкая выпечка.',
            'original_price' => 70000,
            'price' => 35000,
            'quantity_total' => 5,
            'pickup_start' => $now->subDay()->setTime(19, 0),
            'pickup_end' => $now->subDay()->setTime(21, 0),
        ], OfferStatus::Expired);
        $bakytYesterday = $this->reserve($yesterday, $bakyt, 2, ReservationStatus::PickedUp);
        $aigulYesterday = $this->reserve($yesterday, $aigul, 1, ReservationStatus::PickedUp);

        // Три отзыва через тот же Action, что и в приложении: рейтинг пересчитается
        // сам и будет виден покупателям (он показывается от rating.min_reviews отзывов).
        $submitReview = app(SubmitReview::class);
        $submitReview->handle($pickedUp, 5, 'Всё свежее, спасибо!');
        $submitReview->handle($bakytYesterday, 4, 'Лепёшки ещё тёплые.');
        $submitReview->handle($aigulYesterday, 5);

        // Кофейня: конкретный товар с датой «годен до».
        $cheesecake = $this->offer($coffee, [
            'kind' => 'item',
            'title' => 'Чизкейк «Нью-Йорк», 2 куска',
            'description' => 'Годен до конца сегодняшнего дня.',
            'original_price' => 44000,
            'price' => 26000,
            'quantity_total' => 3,
            // Окно уже идёт и обрезано концом дня: срок годности — сегодня,
            // а сид могут запустить и поздно вечером.
            'pickup_start' => $now->subMinutes(15),
            'pickup_end' => min($now->addHours(3), $now->endOfDay()),
            'best_before' => $now->toDateString(),
        ]);
        // Бакыт (интерфейс на кыргызском) увидит причину отмены на своём языке.
        $this->cancelByPartner($this->reserve($cheesecake, $bakyt, 1), CancelReasonCode::SoldOut);

        $coffeeExpired = $this->offer($coffee, [
            'title' => 'Сюрприз-бокс к кофе',
            'description' => 'Печенье и маффины.',
            'original_price' => 30000,
            'price' => 15000,
            'quantity_total' => 3,
            'pickup_start' => $now->subHours(5),
            'pickup_end' => $now->subHours(3),
        ], OfferStatus::Expired);
        $this->reserve($coffeeExpired, $ermek, 1, ReservationStatus::NoShow);
        // Бакыт говорит, что забрал заказ, а код не ввели: спор ждёт админа.
        $this->reserve($coffeeExpired, $bakyt, 1, ReservationStatus::Disputed);

        // Споры прошлого вечера, разобранные админом всеми тремя способами (правило 9).
        $admin = User::where('phone', '+996700000001')->sole();
        $jyldyz = User::where('phone', '+996555000004')->sole();
        $croissants = $this->offer($coffee, [
            'title' => 'Вечерние круассаны',
            'description' => 'Круассаны и слойки.',
            'original_price' => 36000,
            'price' => 18000,
            'quantity_total' => 3,
            'pickup_start' => $now->subDay()->setTime(18, 0),
            'pickup_end' => $now->subDay()->setTime(20, 0),
        ], OfferStatus::Expired);
        $resolveDispute = app(ResolveDispute::class);
        // Айгуль забрала, код не ввели: выдано, комиссия в месяце разбора.
        $resolveDispute->handle($this->reserve($croissants, $aigul, 1, ReservationStatus::Disputed), DisputeOutcome::PickedUp, $admin);
        // Бакыт: заведение не выдало — отмена по вине заведения, причина not_given.
        $resolveDispute->handle($this->reserve($croissants, $bakyt, 1, ReservationStatus::Disputed, DisputeReason::NotGiven), DisputeOutcome::NotGiven, $admin);
        // Жылдыз спорила, но админ оставил неявку.
        $resolveDispute->handle($this->reserve($croissants, $jyldyz, 1, ReservationStatus::Disputed), DisputeOutcome::NoShow, $admin);

        // Ещё один no-show заблокированного покупателя — всего три за 30 дней.
        $otherExpired = $this->offer(Partner::where('name', 'Медовый слой')->sole(), [
            'title' => 'Пирожные дня',
            'description' => 'Ассорти из 4 пирожных.',
            'original_price' => 40000,
            'price' => 24000,
            'quantity_total' => 2,
            'pickup_start' => $now->subHours(6),
            'pickup_end' => $now->subHours(4),
        ], OfferStatus::Expired);
        $this->reserve($otherExpired, $ermek, 1, ReservationStatus::NoShow);

        // Остальным одобренным заведениям — по одному активному сюрприз-боксу.
        Partner::where('status', PartnerStatus::Active)
            ->whereDoesntHave('offers')
            ->each(function (Partner $partner) use ($now) {
                $this->offer($partner, [
                    'title' => 'Сюрприз-бокс',
                    'description' => 'То, что осталось к вечеру.',
                    'original_price' => 50000,
                    'price' => 25000,
                    'quantity_total' => 5,
                    'pickup_start' => $now->addHour(),
                    'pickup_end' => $now->addHours(3),
                ]);
            });

        // У приостановленного заведения тоже есть офер: покупатели не должны его видеть.
        $this->offer(Partner::where('name', 'Боорсок и чай')->sole(), [
            'title' => 'Боорсоки к чаю',
            'description' => 'Пакет боорсоков.',
            'original_price' => 20000,
            'price' => 10000,
            'quantity_total' => 4,
            'pickup_start' => $now->addHour(),
            'pickup_end' => $now->addHours(3),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function offer(Partner $partner, array $attributes, OfferStatus $status = OfferStatus::Active): Offer
    {
        return Offer::factory()->for($partner)->create([
            'kind' => 'surprise_box',
            'best_before' => null,
            ...$attributes,
            'quantity_available' => $attributes['quantity_total'],
            'status' => $status,
            'cancelled_at' => $status === OfferStatus::Cancelled ? now() : null,
        ]);
    }

    /**
     * Создаёт бронь и держит остаток офера согласованным: отменённые покупателем
     * брони место не занимают, остальные — занимают. При остатке 0 офер sold_out.
     */
    private function reserve(
        Offer $offer,
        User $user,
        int $quantity,
        ReservationStatus $status = ReservationStatus::Reserved,
        DisputeReason $disputeReason = DisputeReason::PickedUp,
    ): Reservation {
        $reservedAt = $offer->pickup_start->subHour();

        $factory = Reservation::factory()->for($offer)->for($user);
        $factory = match ($status) {
            ReservationStatus::Reserved => $factory,
            ReservationStatus::PickedUp => $factory->pickedUp(),
            ReservationStatus::Cancelled => $factory->cancelled(),
            ReservationStatus::NoShow => $factory->noShow(),
            ReservationStatus::Disputed => $factory->disputed($disputeReason),
        };

        $noShowAt = $offer->pickup_end->addMinutes(config('foodrescue.reservation.no_show_grace_minutes'));
        $isNoShow = in_array($status, [ReservationStatus::NoShow, ReservationStatus::Disputed], true);

        $reservation = $factory->create([
            'quantity' => $quantity,
            'reserved_at' => $reservedAt,
            'picked_up_at' => $status === ReservationStatus::PickedUp ? $offer->pickup_start->addMinutes(20) : null,
            'cancelled_at' => $status === ReservationStatus::Cancelled ? $reservedAt->addMinutes(10) : null,
            'no_show_at' => $isNoShow ? $noShowAt : null,
            'disputed_at' => $status === ReservationStatus::Disputed ? $noShowAt->addMinutes(30) : null,
        ]);

        if ($status !== ReservationStatus::Cancelled) {
            $offer->quantity_available -= $quantity;

            if ($offer->quantity_available === 0 && $offer->status === OfferStatus::Active) {
                $offer->status = OfferStatus::SoldOut;
            }

            $offer->save();
        }

        return $reservation;
    }

    /**
     * Отмена заведением: количество в офер не возвращается (правило 6),
     * поэтому бронь сначала создаётся обычной и занимает место.
     */
    private function cancelByPartner(Reservation $reservation, CancelReasonCode $code): void
    {
        $reservation->forceFill([
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => $reservation->reserved_at->addMinutes(15),
            'cancelled_by' => CancelledBy::Partner,
            'cancel_reason_code' => $code,
        ])->save();
    }
}

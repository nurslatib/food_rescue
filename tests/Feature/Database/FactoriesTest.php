<?php

use App\Enums\OfferStatus;
use App\Enums\PartnerStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;

test('фабрики создают пользователей всех ролей', function () {
    expect(User::factory()->create()->role)->toBe(UserRole::Buyer)
        ->and(User::factory()->admin()->create()->role)->toBe(UserRole::Admin);

    $staff = User::factory()->partner()->create();
    expect($staff->role)->toBe(UserRole::Partner)
        ->and($staff->partner)->toBeInstanceOf(Partner::class);

    $blocked = User::factory()->blocked()->create();
    expect($blocked->isBlocked())->toBeTrue();
});

test('фабрики создают заведения, оферы и брони в каждом статусе', function () {
    expect(Partner::factory()->pending()->create()->status)->toBe(PartnerStatus::Pending)
        ->and(Partner::factory()->suspended()->create()->status)->toBe(PartnerStatus::Suspended)
        ->and(Offer::factory()->item()->create()->best_before)->not->toBeNull()
        ->and(Offer::factory()->soldOut()->create()->status)->toBe(OfferStatus::SoldOut)
        ->and(Offer::factory()->expired()->create()->status)->toBe(OfferStatus::Expired)
        ->and(Offer::factory()->cancelled()->create()->status)->toBe(OfferStatus::Cancelled)
        ->and(Reservation::factory()->cancelled()->create()->status)->toBe(ReservationStatus::Cancelled)
        ->and(Reservation::factory()->noShow()->create()->status)->toBe(ReservationStatus::NoShow);

    $pickedUp = Reservation::factory()->pickedUp()->create(['unit_price' => 25000, 'quantity' => 2]);
    expect($pickedUp->total_price)->toBe(50000)
        ->and($pickedUp->commission_amount)->toBe(6000);

    $review = Review::factory()->create();
    expect($review->user_id)->toBe($review->reservation->user_id)
        ->and($review->partner_id)->toBe($review->reservation->offer->partner_id);
});

test('скидка офера в процентах округляется вниз', function () {
    $offer = Offer::factory()->make(['original_price' => 30000, 'price' => 20000]);

    expect($offer->discountPercent())->toBe(33);
});

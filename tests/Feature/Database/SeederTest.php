<?php

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\OfferStatus;
use App\Enums\PartnerStatus;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('db:seed проходит и создаёт демо-данные', function () {
    $this->seed();

    expect(Partner::count())->toBe(11)
        ->and(Partner::distinct()->count('district'))->toBe(4)
        ->and(Partner::where('status', PartnerStatus::Pending)->exists())->toBeTrue()
        ->and(Partner::where('status', PartnerStatus::Suspended)->exists())->toBeTrue()
        ->and(Partner::where('status', PartnerStatus::Rejected)->exists())->toBeTrue();

    foreach (UserRole::cases() as $role) {
        expect(User::where('role', $role)->exists())->toBeTrue();
    }

    foreach (OfferStatus::cases() as $status) {
        expect(Offer::where('status', $status)->exists())->toBeTrue();
    }

    foreach (ReservationStatus::cases() as $status) {
        expect(Reservation::where('status', $status)->exists())->toBeTrue();
    }
});

test('тестовые логины из README работают', function () {
    $this->seed();

    foreach (['+996700000001', '+996700000002', '+996700000003', '+996700000004', '+996555000001', '+996555000002', '+996555000003', '+996555000004'] as $phone) {
        expect(Hash::check('password', User::where('phone', $phone)->sole()->password))->toBeTrue();
    }

    $admin = User::where('phone', '+996700000001')->sole();
    $ermek = User::where('phone', '+996555000003')->sole();
    $jyldyz = User::where('phone', '+996555000004')->sole();

    expect($ermek->isBlocked())->toBeTrue()
        ->and($ermek->blocked_by)->toBe($admin->id)
        ->and($jyldyz->isBlocked())->toBeFalse()
        ->and($jyldyz->blocked_at)->not->toBeNull();
});

test('в сидах есть споры, разобранные каждым из трёх способов', function () {
    $this->seed();

    $resolved = Reservation::whereNotNull('dispute_resolved_at')->get();

    expect($resolved->pluck('status')->map->value->sort()->values()->all())->toBe(['cancelled', 'no_show', 'picked_up'])
        ->and($resolved->firstWhere('status', ReservationStatus::Cancelled)->cancel_reason_code)->toBe(CancelReasonCode::NotGiven)
        ->and($resolved->firstWhere('status', ReservationStatus::PickedUp)->commission_amount)->toBeGreaterThan(0);
});

test('в сидах есть отмена заведением, спор и рейтинг, видимый покупателям', function () {
    $this->seed();

    expect(Reservation::where('cancelled_by', CancelledBy::Partner)->exists())->toBeTrue()
        ->and(Partner::where('name', 'Тёплый тандыр')->sole()->showsRating())->toBeTrue();
});

test('остаток каждого офера равен общему количеству минус брони, кроме отменённых покупателем', function () {
    $this->seed();

    Offer::with('reservations')->each(function (Offer $offer) {
        // Отмена покупателем возвращает количество, отмена заведением — нет (правило 6).
        $taken = $offer->reservations
            ->reject(fn (Reservation $r) => $r->cancelled_by === CancelledBy::Buyer)
            ->sum('quantity');

        expect($offer->quantity_available)->toBe($offer->quantity_total - $taken);
    });
});

test('у товара с датой годности окно выдачи не выходит за конец дня', function () {
    $this->seed();

    Offer::whereNotNull('best_before')->each(function (Offer $offer) {
        expect($offer->pickup_end->lte($offer->best_before->endOfDay()))->toBeTrue()
            ->and($offer->pickup_end->gt($offer->pickup_start))->toBeTrue();
    });
});

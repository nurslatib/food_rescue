<?php

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('база не даёт сохранить отрицательный остаток', function () {
    $offer = Offer::factory()->create();

    $offer->quantity_available = -1;

    expect(fn () => $offer->save())->toThrow(QueryException::class);
});

test('остаток не может быть больше общего количества', function () {
    $offer = Offer::factory()->create(['quantity_total' => 3, 'quantity_available' => 3]);

    $offer->quantity_available = 4;

    expect(fn () => $offer->save())->toThrow(QueryException::class);
});

test('цена со скидкой должна быть меньше исходной', function () {
    expect(fn () => Offer::factory()->create(['original_price' => 10000, 'price' => 10000]))
        ->toThrow(QueryException::class);
});

test('код выдачи не повторяется в пределах одного офера', function () {
    $offer = Offer::factory()->create();
    Reservation::factory()->for($offer)->create(['pickup_code' => '123456']);

    expect(fn () => Reservation::factory()->for($offer)->create(['pickup_code' => '123456']))
        ->toThrow(QueryException::class);
});

test('один и тот же код допустим у разных оферов', function () {
    Reservation::factory()->create(['pickup_code' => '123456']);
    Reservation::factory()->create(['pickup_code' => '123456']);

    expect(Reservation::where('pickup_code', '123456')->count())->toBe(2);
});

test('в брони должно быть хотя бы одно место', function () {
    expect(fn () => Reservation::factory()->create(['quantity' => 0]))
        ->toThrow(QueryException::class);
});

test('рейтинг отзыва от 1 до 5', function (int $rating) {
    expect(fn () => Review::factory()->create(['rating' => $rating]))
        ->toThrow(QueryException::class);
})->with([0, 6]);

test('на одну бронь можно оставить только один отзыв', function () {
    $review = Review::factory()->create();

    expect(fn () => Review::factory()->create(['reservation_id' => $review->reservation_id]))
        ->toThrow(QueryException::class);
});

test('у пользователя с ролью partner обязательно есть заведение', function () {
    expect(fn () => User::factory()->create(['role' => UserRole::Partner, 'partner_id' => null]))
        ->toThrow(QueryException::class);
});

test('цена со скидкой больше нуля', function (int $price) {
    expect(fn () => Offer::factory()->create(['original_price' => 10000, 'price' => $price]))
        ->toThrow(QueryException::class);
})->with([0, -100]);

test('в офере хотя бы одна штука', function () {
    expect(fn () => Offer::factory()->create(['quantity_total' => 0, 'quantity_available' => 0]))
        ->toThrow(QueryException::class);
});

test('у ставки комиссии нет значения по умолчанию в базе: её задаёт код', function () {
    $attributes = Partner::factory()->raw();
    unset($attributes['commission_rate_bp']);

    expect(fn () => DB::table('partners')->insert($attributes))->toThrow(QueryException::class);
});

test('у отменённой брони известно, кто отменил, у неотменённой — нет', function () {
    $reservation = Reservation::factory()->create();

    expect(fn () => DB::table('reservations')->where('id', $reservation->id)
        ->update(['status' => ReservationStatus::Cancelled->value, 'cancelled_at' => now()]))
        ->toThrow(QueryException::class);

    expect(fn () => Reservation::factory()->create(['cancelled_by' => CancelledBy::Buyer]))
        ->toThrow(QueryException::class);
});

test('заведение отменяет только с кодом причины, «Другое» — только с текстом', function () {
    expect(fn () => Reservation::factory()->cancelled()->create(['cancelled_by' => CancelledBy::Partner]))
        ->toThrow(QueryException::class);

    expect(fn () => Reservation::factory()->cancelledByPartner(CancelReasonCode::Other)->create())
        ->toThrow(QueryException::class);
});

test('у брони в споре есть время и причина спора', function () {
    expect(fn () => DB::table('reservations')->where('id', Reservation::factory()->noShow()->create()->id)
        ->update(['status' => 'disputed']))
        ->toThrow(QueryException::class);
});

test('у заведения только известные статусы', function () {
    expect(fn () => DB::table('partners')->where('id', Partner::factory()->create()->id)->update(['status' => 'deleted']))
        ->toThrow(QueryException::class);
});

test('одобренное и приостановленное заведение всегда с меткой одобрения', function (string $status) {
    $partner = Partner::factory()->pending()->create();

    expect(fn () => DB::table('partners')->where('id', $partner->id)->update(['status' => $status, 'suspended_at' => now()]))
        ->toThrow(QueryException::class);
})->with(['active', 'suspended']);

test('приостановленное заведение всегда с меткой приостановки', function () {
    $partner = Partner::factory()->create();

    expect(fn () => DB::table('partners')->where('id', $partner->id)->update(['status' => 'suspended']))
        ->toThrow(QueryException::class);
});

test('«Заказ не выдан» бывает только исходом разобранного спора', function () {
    expect(fn () => Reservation::factory()->cancelledByPartner(CancelReasonCode::NotGiven)->create())
        ->toThrow(QueryException::class);
});

test('время и автор разбора спора записываются вместе', function () {
    $reservation = Reservation::factory()->noShow()->create(['disputed_at' => now(), 'dispute_reason' => 'picked_up']);

    expect(fn () => DB::table('reservations')->where('id', $reservation->id)->update(['dispute_resolved_at' => now()]))
        ->toThrow(QueryException::class);
});

test('открытый спор не может быть разобранным', function () {
    $reservation = Reservation::factory()->disputed()->create();

    expect(fn () => DB::table('reservations')->where('id', $reservation->id)->update([
        'dispute_resolved_at' => now(), 'dispute_resolved_by' => User::factory()->admin()->create()->id,
    ]))->toThrow(QueryException::class);
});

test('заблокированный пользователь всегда с меткой блокировки', function () {
    $user = User::factory()->create();

    expect(fn () => DB::table('users')->where('id', $user->id)->update(['blocked_until' => now()->addDay()]))
        ->toThrow(QueryException::class);
});

test('отклонённое заведение всегда с меткой отказа', function () {
    $partner = Partner::factory()->pending()->create();

    expect(fn () => DB::table('partners')->where('id', $partner->id)->update(['status' => 'rejected']))
        ->toThrow(QueryException::class);
});

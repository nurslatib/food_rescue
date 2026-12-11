<?php

use App\Actions\Reviews\SubmitReview;
use App\Livewire\Buyer\MyReservations;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\Review;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 10: отзывы и рейтинг.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00'));
    $this->partner = Partner::factory()->create();
    $this->buyer = User::factory()->create(['name' => 'Айгуль']);
    $this->actingAs($this->buyer);
});

function pickedUpAgo(Partner $partner, User $buyer, int $hours): Reservation
{
    return Reservation::factory()
        ->for(Offer::factory()->for($partner))
        ->for($buyer)
        ->pickedUp()
        ->create(['picked_up_at' => now()->subHours($hours)]);
}

test('покупатель оставляет отзыв, рейтинг заведения пересчитывается', function () {
    $reservation = pickedUpAgo($this->partner, $this->buyer, 1);

    Livewire::test(MyReservations::class)
        ->call('startReview', $reservation->id)
        ->set('rating', 4)
        ->set('comment', 'Свежая выпечка')
        ->call('submitReview')
        ->assertHasNoErrors();

    $review = Review::sole();

    expect($review->rating)->toBe(4)
        ->and($review->comment)->toBe('Свежая выпечка')
        ->and($review->user_id)->toBe($this->buyer->id)
        ->and($review->partner_id)->toBe($this->partner->id)
        ->and($this->partner->refresh()->rating_avg)->toBe('4.00')
        ->and($this->partner->rating_count)->toBe(1);
});

test('средняя оценка считается по всем отзывам заведения', function () {
    foreach ([5, 4, 4] as $rating) {
        app(SubmitReview::class)->handle(pickedUpAgo($this->partner, User::factory()->create(), 1), $rating);
    }

    expect($this->partner->refresh()->rating_avg)->toBe('4.33')
        ->and($this->partner->rating_count)->toBe(3);
});

test('окно отзыва — 48 часов после выдачи', function (int $hoursAgo, bool $allowed) {
    $reservation = pickedUpAgo($this->partner, $this->buyer, $hoursAgo);

    if ($allowed) {
        app(SubmitReview::class)->handle($reservation, 5);
    } else {
        expectValidationError(fn () => app(SubmitReview::class)->handle($reservation, 5), 'rating');
    }

    expect(Review::count())->toBe($allowed ? 1 : 0);
})->with([
    '47 часов' => [47, true],
    '49 часов' => [49, false],
]);

test('второй отзыв по той же брони оставить нельзя', function () {
    $reservation = pickedUpAgo($this->partner, $this->buyer, 1);
    app(SubmitReview::class)->handle($reservation, 5);

    expectValidationError(fn () => app(SubmitReview::class)->handle($reservation, 1), 'rating');

    expect(Review::count())->toBe(1)
        ->and($this->partner->refresh()->rating_count)->toBe(1);
});

test('отзыв только по выданной брони', function (string $state) {
    $reservation = Reservation::factory()->for($this->buyer)->{$state}()->create();

    expectValidationError(fn () => app(SubmitReview::class)->handle($reservation, 5), 'rating');
})->with(['cancelled', 'noShow', 'disputed']);

test('по активной брони отзыв оставить нельзя', function () {
    $reservation = Reservation::factory()->for($this->buyer)->create();

    expectValidationError(fn () => app(SubmitReview::class)->handle($reservation, 5), 'rating');
});

test('по чужой брони отзыв оставить нельзя: 403', function () {
    $foreign = pickedUpAgo($this->partner, User::factory()->create(), 1);

    Livewire::test(MyReservations::class)
        ->call('startReview', $foreign->id)
        ->assertForbidden();
});

test('оценка от 1 до 5, комментарий до 1000 символов', function () {
    $reservation = pickedUpAgo($this->partner, $this->buyer, 1);

    Livewire::test(MyReservations::class)
        ->call('startReview', $reservation->id)
        ->call('submitReview')
        ->assertHasErrors(['rating'])
        ->set('rating', 6)
        ->call('submitReview')
        ->assertHasErrors(['rating' => 'between'])
        ->set('rating', 5)
        ->set('comment', str_repeat('а', 1001))
        ->call('submitReview')
        ->assertHasErrors(['comment' => 'max']);

    expect(Review::count())->toBe(0);
});

test('в истории — кнопка отзыва, после отзыва — своя оценка', function () {
    $reservation = pickedUpAgo($this->partner, $this->buyer, 1);

    $this->get(route('reservations.index'))->assertSee('review-'.$reservation->id);

    app(SubmitReview::class)->handle($reservation, 4);

    $this->get(route('reservations.index'))
        ->assertDontSee('data-test="review-'.$reservation->id.'"', false)
        ->assertSee('Ваша оценка: 4 из 5');
});

test('рейтинг виден покупателям только от трёх отзывов, комментарии — никогда', function () {
    $offer = Offer::factory()->for($this->partner)->create();

    foreach ([5, 4] as $rating) {
        app(SubmitReview::class)->handle(pickedUpAgo($this->partner, User::factory()->create(), 1), $rating, 'Секретный комментарий');
    }

    $this->get(route('home'))->assertDontSee('partner-rating');
    $this->get(route('offers.show', $offer))->assertDontSee('partner-rating');

    app(SubmitReview::class)->handle(pickedUpAgo($this->partner, User::factory()->create(), 1), 3);

    // В карточке ленты — только оценка (по макету), число отзывов — на странице предложения.
    $this->get(route('home'))->assertSee('★ 4,0');
    $this->get(route('offers.show', $offer))
        ->assertSee('★ 4,0 (3 отзыва)')
        ->assertDontSee('Секретный комментарий');
});

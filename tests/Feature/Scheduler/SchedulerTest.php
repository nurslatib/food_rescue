<?php

use App\Actions\Offers\ExpireOffers;
use App\Actions\Reservations\MarkNoShows;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

// Правило 8: планировщик.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 22:00'));
    $this->grace = config('foodrescue.reservation.no_show_grace_minutes');
});

/**
 * Офер, окно которого закончилось $minutesAgo минут назад.
 */
function offerEndedAgo(int $minutesAgo, array $attributes = []): Offer
{
    return Offer::factory()->create([
        'pickup_start' => now()->subMinutes($minutesAgo)->subHours(2),
        'pickup_end' => now()->subMinutes($minutesAgo),
        ...$attributes,
    ]);
}

test('активный офер с прошедшим окном становится expired', function () {
    $ended = offerEndedAgo(1);
    $running = offerEndedAgo(-30);

    expect(app(ExpireOffers::class)->handle())->toBe(1)
        ->and($ended->refresh()->status)->toBe(OfferStatus::Expired)
        ->and($running->refresh()->status)->toBe(OfferStatus::Active);
});

test('распроданный и остановленный оферы своё состояние сохраняют', function () {
    $soldOut = offerEndedAgo(1, ['status' => OfferStatus::SoldOut, 'quantity_available' => 0]);
    $stopped = offerEndedAgo(1, ['status' => OfferStatus::Cancelled, 'cancelled_at' => now()->subHours(3)]);

    app(ExpireOffers::class)->handle();

    expect($soldOut->refresh()->status)->toBe(OfferStatus::SoldOut)
        ->and($stopped->refresh()->status)->toBe(OfferStatus::Cancelled);
});

test('бронь после окна и запаса становится no_show с временем отметки', function () {
    $reservation = Reservation::factory()->for(offerEndedAgo($this->grace + 1))->create();

    expect(app(MarkNoShows::class)->handle())->toBe(1);

    $reservation->refresh();

    expect($reservation->status)->toBe(ReservationStatus::NoShow)
        ->and($reservation->no_show_at->equalTo(now()))->toBeTrue()
        ->and($reservation->reserved_at)->not->toBeNull();
});

test('граница запаса: ровно grace минут — уже no_show, на минуту раньше — ещё нет', function () {
    $atGrace = Reservation::factory()->for(offerEndedAgo($this->grace))->create();
    $beforeGrace = Reservation::factory()->for(offerEndedAgo($this->grace - 1))->create();

    app(MarkNoShows::class)->handle();

    expect($atGrace->refresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($beforeGrace->refresh()->status)->toBe(ReservationStatus::Reserved)
        // Отметка планировщика согласована с правилом активной брони.
        ->and($beforeGrace->fresh('offer')->isActive())->toBeTrue();
});

test('выданные и отменённые брони планировщик не трогает', function (string $state) {
    $reservation = Reservation::factory()->for(offerEndedAgo($this->grace + 60))->{$state}()->create();
    $before = $reservation->fresh()->toArray();

    app(MarkNoShows::class)->handle();

    expect($reservation->fresh()->toArray())->toBe($before);
})->with(['pickedUp', 'cancelled']);

test('повторный запуск ничего не меняет', function () {
    $reservation = Reservation::factory()->for(offerEndedAgo($this->grace + 1))->create();
    offerEndedAgo(1);

    app(ExpireOffers::class)->handle();
    app(MarkNoShows::class)->handle();
    $noShowAt = $reservation->refresh()->no_show_at;

    $this->travel(5)->minutes();

    expect(app(ExpireOffers::class)->handle())->toBe(0)
        ->and(app(MarkNoShows::class)->handle())->toBe(0)
        ->and($reservation->refresh()->no_show_at->equalTo($noShowAt))->toBeTrue();
});

test('автоматической блокировки нет даже после трёх no-show', function () {
    $buyer = User::factory()->create();

    foreach (range(1, config('foodrescue.no_show.threshold')) as $i) {
        Reservation::factory()->for($buyer)->for(offerEndedAgo($this->grace + $i))->create();
    }

    expect(app(MarkNoShows::class)->handle())->toBe(config('foodrescue.no_show.threshold'))
        ->and($buyer->refresh()->blocked_until)->toBeNull()
        ->and($buyer->isBlocked())->toBeFalse();
});

test('задачи планировщика стоят в расписании с интервалом из конфига', function () {
    $events = collect(app(Schedule::class)->events())
        ->mapWithKeys(fn (Event $event) => [trim(str($event->command)->after('artisan')->replace(["'", '"'], '')) => $event]);

    foreach (['foodrescue:expire-offers', 'foodrescue:mark-no-shows'] as $command) {
        expect($events)->toHaveKey($command)
            ->and($events[$command]->expression)->toBe('*/'.config('foodrescue.scheduler.interval_minutes').' * * * *')
            ->and($events[$command]->withoutOverlapping)->toBeTrue();
    }
});

test('команды запускаются из консоли', function () {
    Reservation::factory()->for(offerEndedAgo($this->grace + 1))->create();

    $this->artisan('foodrescue:expire-offers')->expectsOutputToContain('Оферов истекло: 1')->assertSuccessful();
    $this->artisan('foodrescue:mark-no-shows')->expectsOutputToContain('Отмечено no-show: 1')->assertSuccessful();
});

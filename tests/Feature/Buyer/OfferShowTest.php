<?php

use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;

test('карточка офера открыта гостю', function () {
    $offer = Offer::factory()->create([
        'title' => 'Сюрприз-бокс',
        'description' => 'Примерно: 2 самсы',
        'original_price' => 40000,
        'price' => 20000,
    ]);

    $this->get(route('offers.show', $offer))
        ->assertOk()
        ->assertSee($offer->partner->name)
        ->assertSee($offer->partner->address)
        ->assertSee('Примерно: 2 самсы')
        ->assertSee("200\u{00A0}сом", false)
        ->assertSee('−50%')
        ->assertSee('pointMap');
});

test('офер неодобренного или приостановленного заведения — 404', function (string $state) {
    $offer = Offer::factory()->for(Partner::factory()->{$state}())->create();

    $this->get(route('offers.show', $offer))->assertNotFound();
})->with(['pending', 'suspended']);

test('распроданный офер открывается, но без кнопки брони', function () {
    $offer = Offer::factory()->soldOut()->create();

    $this->get(route('offers.show', $offer))
        ->assertOk()
        ->assertSee('Распродано')
        ->assertDontSee('data-test="reserve-button"', false);
});

test('заблокированный покупатель видит нейтральную плашку с контактом вместо кнопки', function () {
    config(['foodrescue.support.contact' => 'help@example.test']);
    $offer = Offer::factory()->create();

    // Блокирует админ вручную, поэтому причину текст не называет.
    $this->actingAs(User::factory()->blocked()->create())
        ->get(route('offers.show', $offer))
        ->assertSee('Бронирование недоступно')
        ->assertSee('Если это ошибка, свяжитесь с нами: help@example.test')
        ->assertDontSee('неполученных')
        ->assertDontSee('data-test="reserve-button"', false);
});

test('ссылка на маршрут в 2GIS — долгота, потом широта', function () {
    $offer = Offer::factory()->for(Partner::factory()->state(['lat' => 42.8768, 'lng' => 74.5973]))->create();

    $this->get(route('offers.show', $offer))
        ->assertSee('dgis://2gis.ru/routeSearch/rsType/pedestrian/to/74.597300,42.876800', false);
});

test('код выдачи на карточке не показывается даже владельцу брони', function () {
    $buyer = User::factory()->create();
    $reservation = Reservation::factory()->for($buyer)->create(['pickup_code' => '482913']);

    $this->actingAs($buyer)->get(route('offers.show', $reservation->offer))
        ->assertSee('У вас уже есть бронь')
        ->assertDontSee('482913');
});

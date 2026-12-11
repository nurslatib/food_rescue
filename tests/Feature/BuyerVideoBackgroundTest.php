<?php

use App\Models\Offer;
use App\Models\User;

// Видео-фон — только в layout'е покупателя. Ищем по имени файла: @js экранирует слэши в пути.
// Оба файла в разметке как данные для JS:
// какой из них грузить, браузер решает по ориентации экрана.

const PORTRAIT_VIDEO = 'buyer-bg-portrait.mp4';
const LANDSCAPE_VIDEO = 'buyer-bg-landscape.mp4';

test('лента покупателя содержит оба видео', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(PORTRAIT_VIDEO, escape: false)
        ->assertSee(LANDSCAPE_VIDEO, escape: false);
});

test('видео есть и на карточке предложения, и в «Моих бронях»', function () {
    $offer = Offer::factory()->create();

    $this->get(route('offers.show', $offer))->assertOk()->assertSee(PORTRAIT_VIDEO, escape: false);
    $this->actingAs(User::factory()->create())
        ->get(route('reservations.index'))->assertOk()->assertSee(PORTRAIT_VIDEO, escape: false);
});

test('в кабинете заведения и в заявке на подключение видео нет', function () {
    $this->actingAs(User::factory()->partner()->create())
        ->get(route('partner.today'))
        ->assertOk()
        ->assertDontSee(PORTRAIT_VIDEO, escape: false)
        ->assertDontSee(LANDSCAPE_VIDEO, escape: false);

    $this->actingAs(User::factory()->create())
        ->get(route('partner.apply'))
        ->assertOk()
        ->assertDontSee(PORTRAIT_VIDEO, escape: false);
});

test('в админке видео нет', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertDontSee(PORTRAIT_VIDEO, escape: false)
        ->assertDontSee(LANDSCAPE_VIDEO, escape: false);
});

<?php

use App\Models\Offer;
use App\Models\User;

// Видео-фон зависит от раздела, а не от роли: страницы покупателя и входа — с ним,
// кабинет заведения, админка и заявка заведения — без него.

const BUYER_BACKGROUND = 'data-test="buyer-background"';

test('видео-фон есть на страницах покупателя', function () {
    $offer = Offer::factory()->create();
    $buyer = User::factory()->create();

    $this->get(route('home'))->assertOk()->assertSee(BUYER_BACKGROUND, escape: false);
    $this->get(route('offers.show', $offer))->assertOk()->assertSee(BUYER_BACKGROUND, escape: false);
    $this->actingAs($buyer)->get(route('reservations.index'))->assertOk()->assertSee(BUYER_BACKGROUND, escape: false);
});

test('видео-фон есть на страницах входа', function (string $url) {
    $this->get($url)->assertOk()->assertSee(BUYER_BACKGROUND, escape: false);
})->with([
    'вход' => '/login',
    'регистрация' => '/register',
    'забыли пароль' => '/forgot-password',
    'сброс пароля' => '/reset-password/token?email=a@b.kg',
]);

test('сотрудник заведения на ленте тоже видит видео-фон', function () {
    $this->actingAs(User::factory()->partner()->create())
        ->get(route('home'))->assertOk()->assertSee(BUYER_BACKGROUND, escape: false);
});

test('в кабинете заведения, админке и заявке заведения видео-фона нет', function () {
    $this->actingAs(User::factory()->partner()->create())
        ->get(route('partner.today'))->assertOk()->assertDontSee(BUYER_BACKGROUND, escape: false);

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.dashboard'))->assertOk()->assertDontSee(BUYER_BACKGROUND, escape: false);

    $this->actingAs(User::factory()->create())
        ->get(route('partner.apply'))->assertOk()->assertDontSee(BUYER_BACKGROUND, escape: false);
});

test('разметка фона: без звука, по кругу, inline, под контентом и без перехвата кликов', function () {
    $html = $this->get(route('home'))->getContent();

    expect($html)->toContain('muted')
        ->toContain('loop')
        ->toContain('playsinline')
        ->toContain('autoplay')
        ->toContain('pointer-events-none')
        ->toContain('-z-10')
        ->toContain('prefers-reduced-motion')
        ->toContain('saveData')
        ->toContain('media/buyer-bg-portrait.jpg')
        ->toContain('media/buyer-bg-landscape.mp4');

    // src видео в разметке нет: файл выбирает скрипт, чтобы грузился только один.
    expect($html)->not->toMatch('/<video[^>]*\ssrc=/');
});

test('файлы фона на месте', function (string $file) {
    expect(public_path("media/{$file}"))->toBeFile();
})->with(['buyer-bg-portrait.mp4', 'buyer-bg-landscape.mp4', 'buyer-bg-portrait.jpg', 'buyer-bg-landscape.jpg']);

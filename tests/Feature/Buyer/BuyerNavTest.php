<?php

use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// Шапка и нижнее меню покупателя (App\View\Components\Buyer\Nav).

test('счётчик активных броней — один запрос на страницу, хотя его показывают шапка и нижнее меню', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->count(2)->create();

    DB::enableQueryLog();
    $html = $this->actingAs($buyer)->get(route('how-it-works'))->assertOk()->getContent();

    $counts = collect(DB::getQueryLog())
        ->filter(fn (array $query) => str_contains($query['query'], 'count(*)') && str_contains($query['query'], 'from "reservations"'));

    expect($counts)->toHaveCount(1)
        // Кружок с числом есть и в шапке, и в нижнем меню.
        ->and(substr_count($html, '>2</span>'))->toBe(2);
});

test('кружка нет, если активных броней нет', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('data-test="active-count"', escape: false);
});

test('активная ссылка помечена aria-current', function () {
    $html = $this->actingAs(User::factory()->create())->get(route('how-it-works'))->getContent();

    expect($html)->toMatch('/aria-current="page"\s+data-test="nav-how-it-works"/')
        ->not->toMatch('/aria-current="page"\s+data-test="nav-home"/');
});

test('у админа нет «Моих броней» в меню', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('home'))
        ->assertOk()
        ->assertDontSee('data-test="nav-reservations.index"', escape: false);
});

test('у переключателя языка текущий язык отмечен aria-pressed', function () {
    $html = $this->get(route('home'))->getContent();

    expect($html)->toMatch('/aria-pressed="true"[^>]*data-test="locale-ru"/')
        ->toMatch('/aria-pressed="false"[^>]*data-test="locale-ky"/');
});

test('страницы покупателя открываются, «Мои брони» — только после входа', function () {
    $offer = Offer::factory()->create();

    $this->get(route('home'))->assertOk();
    $this->get(route('offers.show', $offer))->assertOk();
    $this->get(route('how-it-works'))->assertOk()->assertSee('Покажите код и оплатите на месте');
    $this->get(route('reservations.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())->get(route('reservations.index'))->assertOk();
});

test('на странице предложения на телефоне нет нижнего меню — там своя панель брони', function () {
    $this->get(route('offers.show', Offer::factory()->create()))
        ->assertOk()
        ->assertDontSee('data-test="bottom-nav"', escape: false);

    $this->get(route('home'))->assertSee('data-test="bottom-nav"', escape: false);
});

test('Manrope подключается только у покупателя', function () {
    $this->get(route('home'))->assertSee('Manrope');

    $this->actingAs(User::factory()->partner()->create())
        ->get(route('partner.today'))
        ->assertOk()
        ->assertDontSee('Manrope');
});

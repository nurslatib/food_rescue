<?php

use App\Models\User;

test('гость попадает на страницу входа', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with(['partner.today', 'admin.dashboard', 'profile.edit']);

test('главная открыта для гостей', function () {
    $this->get(route('home'))->assertOk();
});

test('покупатель не попадает в кабинет партнёра и админку', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertForbidden();
})->with(['partner.today', 'admin.dashboard']);

test('партнёр видит свой кабинет, но не админку', function () {
    $partner = User::factory()->partner()->create();

    $this->actingAs($partner)->get(route('partner.today'))
        ->assertOk()
        ->assertSee($partner->partner->name);

    $this->actingAs($partner)->get(route('admin.dashboard'))->assertForbidden();
});

test('админ видит админку, но не кабинет партнёра', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('partner.today'))->assertForbidden();
});

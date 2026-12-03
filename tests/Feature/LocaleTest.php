<?php

use App\Enums\Locale;
use App\Models\User;

test('по умолчанию интерфейс на русском', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Вход в аккаунт');
});

test('пользователь с языком ky видит интерфейс на кыргызском', function () {
    $user = User::factory()->kyrgyz()->create();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee(trans('Профиль', locale: 'ky'))
        ->assertDontSee('Имя, email и язык интерфейса');
});

test('гость переключает язык, выбор хранится в сессии', function () {
    $this->post(route('locale.update', 'ky'))->assertRedirect();

    $this->get(route('login'))
        ->assertSessionHas('locale', 'ky')
        ->assertSee(trans('Вход в аккаунт', locale: 'ky'));
});

test('выбор языка сохраняется в профиле пользователя', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('locale.update', 'ky'));

    expect($user->refresh()->locale)->toBe(Locale::Ky);
});

test('неизвестный язык отклоняется', function () {
    $this->post('/locale/en')->assertNotFound();
});

test('ошибки валидации тоже переводятся', function () {
    $this->post(route('locale.update', 'ky'));

    $this->post(route('register.store'), ['name' => '', 'phone' => '', 'password' => ''])
        ->assertSessionHasErrors(['name' => trans('validation.required', ['attribute' => 'аты'], 'ky')]);
});

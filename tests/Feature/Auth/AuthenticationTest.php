<?php

use App\Models\User;

test('страница входа открывается', function () {
    $this->get(route('login'))->assertOk()->assertSee(__('Телефон'));
});

test('вход по телефону в разных форматах', function (string $typed) {
    $user = User::factory()->create(['phone' => '+996555123456']);

    $this->post(route('login.store'), [
        'phone' => $typed,
        'password' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('home'));

    $this->assertAuthenticatedAs($user);
})->with([
    '+996555123456',
    '0555 12-34-56',
    '555123456',
    '+996 (555) 12-34-56',
]);

test('с неверным паролем войти нельзя', function () {
    User::factory()->create(['phone' => '+996555123456']);

    $this->post(route('login.store'), [
        'phone' => '0555123456',
        'password' => 'wrong-password',
    ])->assertSessionHasErrors(['phone' => __('auth.failed')]);

    $this->assertGuest();
});

test('с незарегистрированным номером войти нельзя', function () {
    $this->post(route('login.store'), [
        'phone' => '0700000000',
        'password' => 'password',
    ])->assertSessionHasErrors('phone');

    $this->assertGuest();
});

test('после нескольких неудачных попыток вход временно блокируется', function () {
    User::factory()->create(['phone' => '+996555123456']);
    $limit = config('foodrescue.rate_limits.login');

    foreach (range(1, $limit) as $attempt) {
        $this->post(route('login.store'), ['phone' => '0555123456', 'password' => 'wrong']);
    }

    // Даже верный пароль не пускает, пока не истечёт минута.
    // Номер введён в другом формате: лимит считается по нормализованному телефону.
    $this->post(route('login.store'), ['phone' => '+996 555 123 456', 'password' => 'password'])
        ->assertTooManyRequests();

    $this->assertGuest();
});

test('после входа каждая роль попадает на свою главную страницу', function (string $state, string $route) {
    $user = User::factory()->{$state}()->create(['phone' => '+996555123456']);

    $this->post(route('login.store'), ['phone' => '0555123456', 'password' => 'password'])
        ->assertRedirect(route($route));

    $this->assertAuthenticatedAs($user);
})->with([
    'покупатель' => ['withoutEmail', 'home'],
    'партнёр' => ['partner', 'partner.today'],
    'админ' => ['admin', 'admin.dashboard'],
]);

test('пользователь может выйти', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect(route('home'));

    $this->assertGuest();
});

<?php

use App\Enums\Locale;
use App\Enums\UserRole;
use App\Models\User;

test('страница регистрации открывается', function () {
    $this->get(route('register'))->assertOk();
});

test('регистрация создаёт покупателя с нормализованным телефоном', function () {
    $this->post(route('register.store'), [
        'name' => 'Айгуль',
        'phone' => '0555 12-34-56',
        'email' => '',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors()->assertRedirect(route('home'));

    $user = User::sole();

    expect($user->phone)->toBe('+996555123456')
        ->and($user->role)->toBe(UserRole::Buyer)
        ->and($user->email)->toBeNull()
        ->and($user->locale)->toBe(Locale::Ru);

    $this->assertAuthenticatedAs($user);
});

test('через форму нельзя зарегистрироваться админом или партнёром', function () {
    $this->post(route('register.store'), [
        'name' => 'Хакер',
        'phone' => '0555123456',
        'password' => 'password',
        'password_confirmation' => 'password',
        'role' => 'admin',
        'partner_id' => 1,
    ]);

    expect(User::sole()->role)->toBe(UserRole::Buyer)
        ->and(User::sole()->partner_id)->toBeNull();
});

test('один номер нельзя зарегистрировать дважды, даже в другом формате', function () {
    User::factory()->create(['phone' => '+996555123456']);

    $this->post(route('register.store'), [
        'name' => 'Второй',
        'phone' => '0555 123 456',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors(['phone' => __('Этот номер телефона уже зарегистрирован.')]);

    expect(User::count())->toBe(1);
});

test('нераспознанный номер отклоняется', function () {
    $this->post(route('register.store'), [
        'name' => 'Гость',
        'phone' => '12345',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('phone');

    $this->assertGuest();
});

test('регистрации с одного IP ограничены', function () {
    $limit = config('foodrescue.register_per_hour');

    // Неудачные попытки (без пароля) тоже считаются.
    for ($i = 0; $i < $limit; $i++) {
        $this->post(route('register.store'), ['name' => 'Бот', 'phone' => '0555'.str_pad((string) $i, 6, '0', STR_PAD_LEFT)]);
    }

    $this->post(route('register.store'), [
        'name' => 'Айгуль',
        'phone' => '0555123456',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertSessionHasErrors('phone');

    expect(session('errors')->first('phone'))->toStartWith('Слишком много попыток');

    expect(User::count())->toBe(0);
});

test('на форме регистрации предупреждаем, что без email пароль не восстановить', function () {
    $this->get(route('register'))->assertSee('Без email забытый пароль восстановить не получится');
});

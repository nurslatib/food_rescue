<?php

use App\Enums\Locale;
use App\Livewire\Settings\Profile;
use App\Models\User;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

test('страница профиля открывается и показывает телефон', function () {
    $user = User::factory()->create(['phone' => '+996555123456']);

    $this->actingAs($user)->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('+996 555 12-34-56');
});

test('можно изменить имя, email и язык', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('name', 'Новое имя')
        ->set('email', 'New@Example.com')
        ->set('locale', 'ky')
        ->call('updateProfileInformation')
        ->assertHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Новое имя')
        ->and($user->email)->toBe('new@example.com')
        ->and($user->locale)->toBe(Locale::Ky);
});

test('email можно удалить', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('email', '')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->refresh()->email)->toBeNull();
});

test('email должен быть уникальным', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $user = User::factory()->create();

    $this->actingAs($user);

    Livewire::test(Profile::class)
        ->set('email', 'TAKEN@example.com')
        ->call('updateProfileInformation')
        ->assertHasErrors(['email' => 'unique']);
});

test('телефон через профиль не меняется', function () {
    $user = User::factory()->create(['phone' => '+996555123456']);

    $this->actingAs($user);

    expect(fn () => Livewire::test(Profile::class)->set('phone', '+996700000000'))
        ->toThrow(CannotUpdateLockedPropertyException::class);

    expect($user->refresh()->phone)->toBe('+996555123456');
});

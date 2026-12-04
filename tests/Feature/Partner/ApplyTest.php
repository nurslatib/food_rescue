<?php

use App\Actions\Partners\SubmitPartnerApplication;
use App\Enums\District;
use App\Enums\PartnerStatus;
use App\Enums\PartnerType;
use App\Enums\UserRole;
use App\Livewire\Partner\Apply;
use App\Models\Partner;
use App\Models\User;
use Livewire\Livewire;

test('покупатель подаёт заявку и становится сотрудником заведения на модерации', function () {
    $buyer = User::factory()->create();
    $this->actingAs($buyer);

    Livewire::test(Apply::class)
        ->set('name', 'Новая пекарня')
        ->set('type', PartnerType::Bakery->value)
        ->set('district', District::Leninsky->value)
        ->set('address', 'ул. Тестовая, 1')
        ->set('phone', '0555 12-34-56')
        ->set('lat', 42.87)
        ->set('lng', 74.59)
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect(route('partner.today'));

    $partner = Partner::sole();
    $buyer->refresh();

    expect($partner->status)->toBe(PartnerStatus::Pending)
        ->and($partner->phone)->toBe('+996555123456')
        ->and($partner->commission_rate_bp)->toBe(config('foodrescue.commission.default_rate_bp'))
        ->and($partner->lat)->toBe(42.87)
        ->and($partner->description)->toBeNull()
        ->and($buyer->role)->toBe(UserRole::Partner)
        ->and($buyer->partner_id)->toBe($partner->id);
});

test('по умолчанию точка — центр Бишкека, телефон — телефон пользователя', function () {
    $this->actingAs(User::factory()->create(['phone' => '+996555000777']));

    Livewire::test(Apply::class)
        ->assertSet('lat', config('foodrescue.map.default_lat'))
        ->assertSet('lng', config('foodrescue.map.default_lng'))
        ->assertSet('phone', '+996 555 00-07-77');
});

test('обязательные поля проверяются', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(Apply::class)
        ->set('phone', '123')
        ->set('type', 'casino')
        ->call('submit')
        ->assertHasErrors(['name', 'type', 'district', 'address', 'phone']);

    expect(Partner::count())->toBe(0);
});

test('email обязателен в заявке и сохраняется в аккаунте сотрудника', function () {
    $buyer = User::factory()->create(['email' => null]);
    $this->actingAs($buyer);

    $component = Livewire::test(Apply::class)
        ->assertSet('email', '')
        ->set('name', 'Новая пекарня')
        ->set('type', PartnerType::Bakery->value)
        ->set('district', District::Leninsky->value)
        ->set('address', 'ул. Тестовая, 1')
        ->call('submit')
        ->assertHasErrors(['email' => 'required']);

    expect(Partner::count())->toBe(0);

    $component->set('email', ' Owner@Example.COM ')
        ->call('submit')
        ->assertHasNoErrors();

    expect($buyer->refresh()->email)->toBe('owner@example.com');
});

test('email в заявке подставляется из аккаунта и не может быть чужим', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $this->actingAs(User::factory()->create(['email' => 'me@example.com']));

    Livewire::test(Apply::class)
        ->assertSet('email', 'me@example.com')
        ->set('email', 'taken@example.com')
        ->call('submit')
        ->assertHasErrors(['email' => 'unique']);
});

test('вторую заявку подать нельзя', function () {
    $buyer = User::factory()->create();
    $this->actingAs($buyer)->get(route('partner.apply'))->assertOk();

    app(SubmitPartnerApplication::class)->handle($buyer, Partner::factory()->make()->only([
        'name', 'type', 'description', 'address', 'district', 'lat', 'lng', 'phone',
    ]), 'owner@example.com');

    $this->actingAs($buyer->refresh())->get(route('partner.apply'))->assertForbidden();
});

test('гость попадает на вход, админ и партнёр получают 403', function () {
    $this->get(route('partner.apply'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->admin()->create())->get(route('partner.apply'))->assertForbidden();
    $this->actingAs(User::factory()->partner()->create())->get(route('partner.apply'))->assertForbidden();
});

test('ссылка на заявку есть на главной у гостя и покупателя, но не у партнёра', function () {
    $this->get(route('home'))->assertSee(route('partner.apply'));
    $this->actingAs(User::factory()->create())->get(route('home'))->assertSee(route('partner.apply'));
    $this->actingAs(User::factory()->partner()->create())->get(route('home'))->assertDontSee(route('partner.apply'));
});

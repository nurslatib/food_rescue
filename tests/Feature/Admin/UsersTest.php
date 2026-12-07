<?php

use App\Actions\Reservations\ReserveOffer;
use App\Actions\Users\BlockUser;
use App\Actions\Users\ResetUserPasswordByAdmin;
use App\Actions\Users\UnblockUser;
use App\Livewire\Admin\Users;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
    $this->admin = User::factory()->admin()->create();
});

/**
 * $count броней покупателя в статусе no_show, отмеченных $daysAgo дней назад.
 */
function noShows(User $user, int $count, int $daysAgo = 1): void
{
    Reservation::factory()->count($count)->noShow()->for($user)->create([
        'no_show_at' => now()->subDays($daysAgo),
    ]);
}

test('в списке — покупатели с 3 и больше no-show за 30 дней', function () {
    $frequent = User::factory()->create(['name' => 'Частый']);
    noShows($frequent, 3);

    $two = User::factory()->create(['name' => 'Два раза']);
    noShows($two, 2);

    // Три неявки, но одна старше 30 дней.
    $old = User::factory()->create(['name' => 'Давний']);
    noShows($old, 2);
    noShows($old, 1, daysAgo: 31);

    // Три брони были no_show, но одну админ по спору признал выданной — она не считается.
    $resolved = User::factory()->create(['name' => 'Оспорил']);
    noShows($resolved, 2);
    Reservation::factory()->pickedUp()->for($resolved)->create(['no_show_at' => now()->subDay()]);

    Livewire::actingAs($this->admin)->test(Users::class)
        ->assertSee('Частый')
        ->assertDontSee('Два раза')
        ->assertDontSee('Давний')
        ->assertDontSee('Оспорил');
});

test('поиск по телефону без фильтра no-show', function () {
    User::factory()->create(['name' => 'Искомый', 'phone' => '+996700123456']);
    User::factory()->create(['name' => 'Другой', 'phone' => '+996555999888']);

    Livewire::actingAs($this->admin)->test(Users::class)
        ->set('frequentNoShows', false)
        ->set('phone', '0700 12-34')
        ->assertSee('Искомый')
        ->assertDontSee('Другой');
});

test('ручная блокировка на block_days дней с меткой и автором, бронировать нельзя', function () {
    $buyer = User::factory()->create();

    Livewire::actingAs($this->admin)->test(Users::class)
        ->call('block', $buyer->id)
        ->assertHasNoErrors();

    $buyer->refresh();

    expect($buyer->blocked_until->equalTo(now()->addDays(config('foodrescue.no_show.block_days'))))->toBeTrue()
        ->and($buyer->blocked_at->equalTo(now()))->toBeTrue()
        ->and($buyer->blocked_by)->toBe($this->admin->id);

    expectValidationError(fn () => app(ReserveOffer::class)->handle($buyer, Offer::factory()->create(), 1), 'reservation');
});

test('разблокировка снимает запрет, история блокировки остаётся', function () {
    $buyer = User::factory()->create();
    app(BlockUser::class)->handle($buyer, $this->admin);

    app(UnblockUser::class)->handle($buyer);
    $buyer->refresh();

    expect($buyer->isBlocked())->toBeFalse()
        ->and($buyer->blocked_at)->not->toBeNull()
        ->and($buyer->blocked_by)->toBe($this->admin->id)
        ->and(app(ReserveOffer::class)->handle($buyer, Offer::factory()->create(), 1)->exists)->toBeTrue();
});

test('сброс пароля: новый пароль работает, сеансы и «Запомнить меня» сброшены', function () {
    $buyer = User::factory()->create(['remember_token' => 'old-token']);
    DB::table('sessions')->insert([
        ['id' => 'buyer-session', 'user_id' => $buyer->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ['id' => 'admin-session', 'user_id' => $this->admin->id, 'payload' => '', 'last_activity' => now()->timestamp],
    ]);

    $component = Livewire::actingAs($this->admin)->test(Users::class)
        ->set('frequentNoShows', false)
        ->call('resetPassword', $buyer->id);

    $password = $component->get('temporaryPassword');
    $buyer->refresh();

    expect($password)->toMatch('/^[a-z2-9]{12}$/')
        ->and(Hash::check($password, $buyer->password))->toBeTrue()
        ->and($buyer->remember_token)->toBeNull()
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['admin-session']);

    // После закрытия окна пароль больше нигде не хранится.
    $component->call('closePassword')->assertSet('temporaryPassword', null);
});

test('админа нельзя заблокировать и нельзя сбросить ему пароль', function () {
    $other = User::factory()->admin()->create();

    expect($this->admin->can('block', $other))->toBeFalse()
        ->and($this->admin->can('resetPassword', $other))->toBeFalse();

    Livewire::actingAs($this->admin)->test(Users::class)->call('block', $other->id)->assertForbidden();
    Livewire::actingAs($this->admin)->test(Users::class)->call('resetPassword', $other->id)->assertForbidden();

    // Action защищён и без экрана.
    expectValidationError(fn () => app(BlockUser::class)->handle($other, $this->admin), 'user');
    expectValidationError(fn () => app(ResetUserPasswordByAdmin::class)->handle($other), 'user');

    expect($other->fresh()->blocked_until)->toBeNull();
});

test('управлять пользователями может только админ', function () {
    $staff = User::factory()->partner()->create();
    $buyer = User::factory()->create();

    foreach ([$staff, $buyer] as $user) {
        $this->actingAs($user)->get(route('admin.users'))->assertForbidden();
        expect($user->can('block', $buyer))->toBeFalse()
            ->and($user->can('resetPassword', $buyer))->toBeFalse();
    }
});

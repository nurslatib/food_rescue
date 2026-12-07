<?php

use App\Actions\Partners\SubmitPartnerApplication;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;

test('покупатель видит свой код выдачи и историю, но не чужие брони', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->create(['pickup_code' => '135790']);
    Reservation::factory()->for($buyer)->pickedUp()->create(['pickup_code' => '864200']);
    Reservation::factory()->create(['pickup_code' => '777111']);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertOk()
        ->assertSee('135790')
        ->assertSee('Получено')
        // Код уже выданной брони больше не нужен.
        ->assertDontSee('864200')
        ->assertDontSee('777111');
});

test('кнопки отмены нет, если окно выдачи началось и 10 минут после брони прошли', function () {
    $buyer = User::factory()->create();
    $reservation = Reservation::factory()->for($buyer)->create(['reserved_at' => now()->subMinutes(11)]);
    $reservation->offer->update(['pickup_start' => now()->subMinute()]);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertDontSee('cancel-reservation-'.$reservation->id)
        ->assertSee('отменить нельзя');
});

test('«Мои брони» для покупателей и сотрудников заведений, но не для админа', function () {
    $this->get(route('reservations.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('reservations.index'))->assertOk();
    $this->actingAs(User::factory()->partner()->create())->get(route('reservations.index'))->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get(route('reservations.index'))->assertForbidden();
});

test('покупатель после заявки на подключение по-прежнему видит свои брони и коды', function () {
    $buyer = User::factory()->create();
    $reservation = Reservation::factory()->for($buyer)->create();

    app(SubmitPartnerApplication::class)->handle($buyer, Partner::factory()->raw(), 'owner@example.com');

    $this->actingAs($buyer->fresh())->get(route('reservations.index'))
        ->assertOk()
        ->assertSee($reservation->pickup_code);
});

test('в шапке у покупателя есть ссылка «Мои брони»', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))
        ->assertSee(route('reservations.index'));
});

test('no-show в истории подписан «Не получено», а не «Не пришёл»', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->noShow()->create();

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertSee('Не получено')
        ->assertDontSee('Не пришёл');
});

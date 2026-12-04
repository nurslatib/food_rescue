<?php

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

test('кнопки отмены нет, если окно выдачи уже началось', function () {
    $buyer = User::factory()->create();
    $reservation = Reservation::factory()->for($buyer)->create();
    $reservation->offer->update(['pickup_start' => now()->subMinute()]);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertDontSee('cancel-reservation-'.$reservation->id)
        ->assertSee('отменить нельзя');
});

test('«Мои брони» только для покупателей', function () {
    $this->get(route('reservations.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->partner()->create())->get(route('reservations.index'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('reservations.index'))->assertForbidden();
});

test('в шапке у покупателя есть ссылка «Мои брони»', function () {
    $this->actingAs(User::factory()->create())->get(route('home'))
        ->assertSee(route('reservations.index'));
});

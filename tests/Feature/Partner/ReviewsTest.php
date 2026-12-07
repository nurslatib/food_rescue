<?php

use App\Actions\Reviews\SubmitReview;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;

// Комментарии к отзывам видит только заведение, без имени покупателя.

test('заведение видит свои отзывы с комментариями, но без имён покупателей', function () {
    $staff = User::factory()->partner()->create();
    $buyer = User::factory()->create(['name' => 'Айгуль Секретная']);
    $mine = Reservation::factory()
        ->for(Offer::factory()->for($staff->partner)->create(['title' => 'Вечерний бокс']))
        ->for($buyer)
        ->pickedUp()
        ->create();
    app(SubmitReview::class)->handle($mine, 4, 'Всё свежее');

    $foreign = Reservation::factory()->pickedUp()->create();
    app(SubmitReview::class)->handle($foreign, 1, 'Чужой отзыв');

    $this->actingAs($staff)->get(route('partner.reviews'))
        ->assertOk()
        ->assertSee('Всё свежее')
        ->assertSee('Вечерний бокс')
        ->assertDontSee('Айгуль Секретная')
        ->assertDontSee('Чужой отзыв');
});

test('экран отзывов только для партнёров', function () {
    $this->actingAs(User::factory()->create())->get(route('partner.reviews'))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('partner.reviews'))->assertForbidden();
});

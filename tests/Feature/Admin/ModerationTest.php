<?php

use App\Actions\Partners\ApprovePartner;
use App\Actions\Partners\RejectPartner;
use App\Actions\Partners\ResumePartner;
use App\Actions\Partners\SuspendPartner;
use App\Enums\PartnerStatus;
use App\Livewire\Admin\Partners;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 11: модерация заведений.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
    $this->admin = User::factory()->admin()->create();
});

test('админ видит заявку с email заявителя', function () {
    $partner = Partner::factory()->pending()->create(['name' => 'Новая пекарня']);
    User::factory()->partner($partner)->create(['email' => 'owner@example.test']);
    Partner::factory()->create(['name' => 'Уже одобренная']);

    $this->actingAs($this->admin)->get(route('admin.partners'))
        ->assertOk()
        ->assertSee('Новая пекарня')
        ->assertSee('owner@example.test')
        ->assertDontSee('Уже одобренная');
});

test('одобрение делает заведение и его оферы видимыми покупателям', function () {
    $partner = Partner::factory()->pending()->create();
    $offer = Offer::factory()->for($partner)->create();

    expect(Offer::visibleToBuyers()->pluck('id'))->not->toContain($offer->id);

    Livewire::actingAs($this->admin)->test(Partners::class)
        ->call('approve', $partner->id)
        ->assertHasNoErrors();

    $partner->refresh();

    expect($partner->status)->toBe(PartnerStatus::Active)
        ->and($partner->approved_at->equalTo(now()))->toBeTrue()
        ->and(Offer::visibleToBuyers()->pluck('id'))->toContain($offer->id);
});

test('отклонённая заявка не видна покупателям, сотрудник видит статус', function () {
    $partner = Partner::factory()->pending()->create();
    $staff = User::factory()->partner($partner)->create();

    Livewire::actingAs($this->admin)->test(Partners::class)->call('reject', $partner->id);

    expect($partner->refresh()->status)->toBe(PartnerStatus::Rejected)
        ->and($partner->rejected_at->equalTo(now()))->toBeTrue()
        ->and($partner->approved_at)->toBeNull()
        ->and($staff->can('create', Offer::class))->toBeFalse();

    $this->actingAs($staff)->get(route('partner.today'))->assertSee('Заявка отклонена');
});

test('отклонённую заявку можно одобрить, метка отказа остаётся', function () {
    $partner = Partner::factory()->rejected()->create();
    $rejectedAt = $partner->rejected_at;
    $staff = User::factory()->partner($partner)->create();

    Livewire::actingAs($this->admin)->test(Partners::class)
        ->set('status', 'rejected')
        ->call('approve', $partner->id)
        ->assertHasNoErrors();

    $partner->refresh();

    expect($partner->status)->toBe(PartnerStatus::Active)
        ->and($partner->approved_at->equalTo(now()))->toBeTrue()
        ->and($partner->rejected_at->equalTo($rejectedAt))->toBeTrue()
        ->and($staff->can('create', Offer::class))->toBeTrue();
});

test('приостановка скрывает оферы, брони остаются в силе, возобновление возвращает', function () {
    $partner = Partner::factory()->create();
    $offer = Offer::factory()->for($partner)->create();
    $reservation = Reservation::factory()->for($offer)->create();

    app(SuspendPartner::class)->handle($partner);

    expect($partner->refresh()->status)->toBe(PartnerStatus::Suspended)
        ->and($partner->suspended_at->equalTo(now()))->toBeTrue()
        ->and(Offer::visibleToBuyers()->pluck('id'))->not->toContain($offer->id)
        ->and($reservation->fresh()->isActive())->toBeTrue();

    $this->travel(1)->hours();
    app(ResumePartner::class)->handle($partner);

    $partner->refresh();

    // Метка последней приостановки остаётся для истории.
    expect($partner->status)->toBe(PartnerStatus::Active)
        ->and($partner->suspended_at)->not->toBeNull()
        ->and(Offer::visibleToBuyers()->pluck('id'))->toContain($offer->id);
});

test('переход из неподходящего статуса запрещён', function (string $action, string $state) {
    // active — состояние фабрики по умолчанию.
    $factory = Partner::factory();
    $partner = ($state === 'active' ? $factory : $factory->{$state}())->create();
    $status = $partner->status;

    expectValidationError(fn () => app($action)->handle($partner), 'partner');

    expect($partner->refresh()->status)->toBe($status);
})->with([
    'одобрить приостановленное' => [ApprovePartner::class, 'suspended'],
    'отклонить одобренное' => [RejectPartner::class, 'active'],
    // Приостановить можно только одобренное: заявку одобряют или отклоняют.
    'приостановить заявку' => [SuspendPartner::class, 'pending'],
    'приостановить отклонённую' => [SuspendPartner::class, 'rejected'],
    'возобновить активное' => [ResumePartner::class, 'active'],
    'возобновить заявку' => [ResumePartner::class, 'pending'],
]);

test('ошибка перехода видна на экране модерации', function () {
    $partner = Partner::factory()->create();

    Livewire::actingAs($this->admin)->test(Partners::class)
        ->call('approve', $partner->id)
        ->assertHasErrors(['partner']);
});

test('модерировать может только админ', function (string $role) {
    $user = $role === 'partner' ? User::factory()->partner()->create() : User::factory()->create();
    $partner = Partner::factory()->pending()->create();

    expect($user->can('moderate', Partner::class))->toBeFalse();

    $this->actingAs($user)->get(route('admin.partners'))->assertForbidden();

    Livewire::actingAs($user)->test(Partners::class)->assertForbidden();

    expect($partner->refresh()->status)->toBe(PartnerStatus::Pending);
})->with(['buyer', 'partner']);

test('вкладки переключают статус, неизвестный статус показывает заявки', function () {
    Partner::factory()->suspended()->create(['name' => 'Закрытое кафе']);
    Partner::factory()->pending()->create(['name' => 'Ждёт решения']);

    Livewire::actingAs($this->admin)->test(Partners::class)
        ->set('status', 'suspended')
        ->assertSee('Закрытое кафе')
        ->assertDontSee('Ждёт решения')
        ->set('status', 'nonsense')
        ->assertSee('Ждёт решения');
});

<?php

use App\Livewire\Partner\ProductForm;
use App\Livewire\Partner\Products;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->partner()->create();
    $this->actingAs($this->staff);
});

test('сотрудник создаёт товар; цена в сомах сохраняется в тыйынах', function () {
    Livewire::test(ProductForm::class)
        ->set('name', 'Самса с говядиной')
        ->set('description', 'Слоёная, из тандыра')
        ->set('default_original_price', '120,50')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('partner.products'));

    $product = Product::sole();

    expect($product->partner_id)->toBe($this->staff->partner_id)
        ->and($product->name)->toBe('Самса с говядиной')
        ->and($product->default_original_price)->toBe(12050)
        ->and($product->archived_at)->toBeNull();
});

test('обычную цену можно не указывать, а неправильную — нельзя', function () {
    Livewire::test(ProductForm::class)
        ->set('name', 'Лепёшка')
        ->set('default_original_price', 'дорого')
        ->call('save')
        ->assertHasErrors(['default_original_price']);

    Livewire::test(ProductForm::class)
        ->set('name', 'Лепёшка')
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::sole()->default_original_price)->toBeNull();
});

test('название обязательно и не длиннее 100 символов', function () {
    Livewire::test(ProductForm::class)->call('save')->assertHasErrors(['name' => 'required']);
    Livewire::test(ProductForm::class)->set('name', str_repeat('а', 101))->call('save')->assertHasErrors(['name' => 'max']);
});

test('сотрудник правит свой товар', function () {
    $product = Product::factory()->for($this->staff->partner)->create(['name' => 'Старое']);

    $this->get(route('partner.products.edit', $product))->assertOk();

    Livewire::test(ProductForm::class, ['product' => $product])
        ->assertSet('name', 'Старое')
        ->set('name', 'Новое')
        ->call('save')
        ->assertHasNoErrors();

    expect($product->fresh()->name)->toBe('Новое')
        ->and(Product::count())->toBe(1);
});

test('архив и возврат: товар не удаляется, вкладки показывают нужные товары', function () {
    $product = Product::factory()->for($this->staff->partner)->create(['name' => 'Чизкейк']);

    Livewire::test(Products::class)
        ->assertSee('Чизкейк')
        ->call('archive', $product->id)
        ->assertDontSee('Чизкейк')
        ->set('tab', 'archived')
        ->assertSee('Чизкейк');

    expect($product->fresh()->archived_at)->not->toBeNull();

    Livewire::test(Products::class)->call('restore', $product->id);

    expect($product->fresh()->archived_at)->toBeNull()
        ->and(Product::count())->toBe(1);
});

test('повторная архивация не сдвигает время архивации', function () {
    $product = Product::factory()->for($this->staff->partner)->archived()->create();
    $archivedAt = $product->archived_at;

    $this->travel(1)->hours();
    Livewire::test(Products::class)->call('archive', $product->id);

    expect($product->fresh()->archived_at->equalTo($archivedAt))->toBeTrue();
});

test('чужой товар — 403: правка, сохранение, архив, возврат', function () {
    $foreign = Product::factory()->create(['name' => 'Чужой']);

    $this->get(route('partner.products.edit', $foreign))->assertForbidden();
    Livewire::test(Products::class)->call('archive', $foreign->id)->assertForbidden();
    Livewire::test(Products::class)->call('restore', $foreign->id)->assertForbidden();

    expect($foreign->fresh()->archived_at)->toBeNull();
});

test('чужих товаров нет в списке', function () {
    Product::factory()->create(['name' => 'Чужой товар']);
    Product::factory()->for($this->staff->partner)->create(['name' => 'Свой товар']);

    $this->get(route('partner.products'))->assertOk()->assertSee('Свой товар')->assertDontSee('Чужой товар');
});

test('покупатель и админ не видят каталог', function (string $role) {
    $user = $role === 'admin' ? User::factory()->admin()->create() : User::factory()->create();
    $product = Product::factory()->create();

    $this->actingAs($user)->get(route('partner.products'))->assertForbidden();
    $this->actingAs($user)->get(route('partner.products.create'))->assertForbidden();
    $this->actingAs($user)->get(route('partner.products.edit', $product))->assertForbidden();
})->with(['buyer', 'admin']);

test('каталог можно вести и до одобрения заявки', function () {
    $pending = User::factory()->partner(Partner::factory()->pending()->create())->create();

    $this->actingAs($pending)->get(route('partner.products.create'))->assertOk();
});

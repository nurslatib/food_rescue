<?php

use App\Http\Controllers\LocaleController;
use App\Livewire\Buyer\MyReservations;
use App\Livewire\Feed;
use App\Livewire\OfferShow;
use App\Livewire\Partner\Apply;
use Illuminate\Support\Facades\Route;

// Лента и карточка офера открыты всем, включая гостей.
Route::livewire('/', Feed::class)->name('home');
Route::livewire('offers/{offer}', OfferShow::class)->name('offers.show');
Route::view('how-it-works', 'how-it-works')->name('how-it-works');

// Сотрудник заведения тоже бронирует как покупатель, поэтому и ему нужны «Мои брони».
Route::livewire('reservations', MyReservations::class)
    ->middleware(['auth', 'role:buyer,partner'])
    ->name('reservations.index');

Route::post('locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

// Заявку подаёт покупатель, поэтому маршрут вне группы role:partner.
Route::livewire('partner/apply', Apply::class)
    ->middleware(['auth', 'role:buyer'])
    ->name('partner.apply');

Route::middleware(['auth', 'role:partner'])
    ->prefix('partner')
    ->name('partner.')
    ->group(base_path('routes/partner.php'));

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(base_path('routes/admin.php'));

require __DIR__.'/settings.php';

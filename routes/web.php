<?php

use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

// Главная: лента оферов для покупателей и гостей (появится на этапе 3).
Route::view('/', 'home')->name('home');

Route::post('locale/{locale}', [LocaleController::class, 'update'])->name('locale.update');

Route::middleware(['auth', 'role:partner'])
    ->prefix('partner')
    ->name('partner.')
    ->group(base_path('routes/partner.php'));

Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(base_path('routes/admin.php'));

require __DIR__.'/settings.php';

<?php

use App\Http\Controllers\Admin\CommissionCsvController;
use App\Livewire\Admin\Commission;
use App\Livewire\Admin\Disputes;
use App\Livewire\Admin\Metrics;
use App\Livewire\Admin\Partners;
use App\Livewire\Admin\Users;
use Illuminate\Support\Facades\Route;

// Админка. Доступ: auth + role:admin (см. routes/web.php).

Route::livewire('/', Metrics::class)->name('dashboard');
Route::livewire('partners', Partners::class)->name('partners');
Route::livewire('disputes', Disputes::class)->name('disputes');
Route::livewire('users', Users::class)->name('users');
Route::livewire('commission', Commission::class)->name('commission');
Route::get('commission/{month}.csv', CommissionCsvController::class)
    ->where('month', '\d{4}-(0[1-9]|1[0-2])')
    ->name('commission.csv');

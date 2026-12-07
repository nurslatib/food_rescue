<?php

use App\Livewire\Partner\CreateOffer;
use App\Livewire\Partner\MonthlyReport;
use App\Livewire\Partner\Pickup;
use App\Livewire\Partner\Reviews;
use App\Livewire\Partner\Today;
use Illuminate\Support\Facades\Route;

// Кабинет заведения. Доступ: auth + role:partner (см. routes/web.php).

Route::livewire('/', Today::class)->name('today');
Route::livewire('offers/create', CreateOffer::class)->name('offers.create');
Route::livewire('pickup', Pickup::class)->name('pickup');
Route::livewire('reviews', Reviews::class)->name('reviews');
Route::livewire('report', MonthlyReport::class)->name('report');

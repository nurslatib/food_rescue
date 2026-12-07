<?php

use App\Livewire\Admin\Disputes;
use App\Livewire\Admin\Partners;
use Illuminate\Support\Facades\Route;

// Админка. Доступ: auth + role:admin (см. routes/web.php).

Route::view('/', 'admin.dashboard')->name('dashboard');
Route::livewire('partners', Partners::class)->name('partners');
Route::livewire('disputes', Disputes::class)->name('disputes');

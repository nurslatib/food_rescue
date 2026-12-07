<?php

use App\Livewire\Admin\Disputes;
use App\Livewire\Admin\Partners;
use App\Livewire\Admin\Users;
use Illuminate\Support\Facades\Route;

// Админка. Доступ: auth + role:admin (см. routes/web.php).

Route::view('/', 'admin.dashboard')->name('dashboard');
Route::livewire('partners', Partners::class)->name('partners');
Route::livewire('disputes', Disputes::class)->name('disputes');
Route::livewire('users', Users::class)->name('users');

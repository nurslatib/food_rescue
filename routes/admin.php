<?php

use Illuminate\Support\Facades\Route;

// Админка. Доступ: auth + role:admin (см. routes/web.php).

Route::view('/', 'admin.dashboard')->name('dashboard');

<?php

use Illuminate\Support\Facades\Route;

// Кабинет заведения. Доступ: auth + role:partner (см. routes/web.php).

Route::view('/', 'partner.today')->name('today');

<?php

use App\Actions\Offers\ExpireOffers;
use App\Actions\Reservations\MarkNoShows;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Планировщик (правило 8). Локально запускается командой `sail artisan schedule:work`.

Artisan::command('foodrescue:expire-offers', function (ExpireOffers $expireOffers) {
    $this->info('Оферов истекло: '.$expireOffers->handle());
})->purpose('Оферы с прошедшим окном выдачи → expired');

Artisan::command('foodrescue:mark-no-shows', function (MarkNoShows $markNoShows) {
    $this->info('Отмечено no-show: '.$markNoShows->handle());
})->purpose('Брони, не выданные за окно выдачи и запас, → no_show');

$everyMinutes = '*/'.config('foodrescue.scheduler.interval_minutes').' * * * *';

// withoutOverlapping: если прошлый запуск ещё идёт, новый пропускается.
Schedule::command('foodrescue:expire-offers')->cron($everyMinutes)->withoutOverlapping();
Schedule::command('foodrescue:mark-no-shows')->cron($everyMinutes)->withoutOverlapping();

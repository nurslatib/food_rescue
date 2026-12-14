<?php

use App\Actions\Demo\RefreshDemoOffers;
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

// Демо для показа: демо-предложения в ленте круглосуточно. Только local/testing или DEMO_MODE=true.
Artisan::command('demo:refresh', function (RefreshDemoOffers $refreshDemoOffers) {
    if (! app()->environment(['local', 'testing']) && ! config('foodrescue.demo_mode')) {
        $this->error('demo:refresh меняет окна выдачи демо-предложений и работает только в local/testing или при DEMO_MODE=true в .env.');

        return 1;
    }

    foreach ($refreshDemoOffers->handle() as $slug => $outcome) {
        $this->line("{$slug}: {$outcome}");
    }

    return 0;
})->purpose('Демо-предложения: окно от «30 минут назад» до 23:59 сегодня, остаток без активных броней');

Schedule::command('demo:refresh')->hourly()->withoutOverlapping()->when(fn () => (bool) config('foodrescue.demo_mode'));

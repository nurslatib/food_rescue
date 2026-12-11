<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Демо-данные для локальной разработки. Запуск: sail artisan migrate:fresh --seed --drop-views
     */
    public function run(): void
    {
        $this->call([
            PartnerSeeder::class,
            UserSeeder::class,
            CatalogSeeder::class,
            // Сначала активные предложения ленты: OfferSeeder добавляет к ним брони.
            DemoOffersSeeder::class,
            OfferSeeder::class,
        ]);
    }
}

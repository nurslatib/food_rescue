<?php

namespace Database\Seeders;

use App\Enums\Locale;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Тестовые пользователи. Пароль у всех — «password».
 * Список логинов продублирован в README.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::factory()->admin()->create([
            'name' => 'Админ',
            'phone' => '+996700000001',
            'email' => 'admin@foodrescue.test',
        ]);

        User::factory()->partner(Partner::where('name', 'Тёплый тандыр')->sole())->create([
            'name' => 'Нурлан (Тёплый тандыр)',
            'phone' => '+996700000002',
            'email' => null,
        ]);

        User::factory()->partner(Partner::where('name', 'Зерно и пар')->sole())->create([
            'name' => 'Айпери (Зерно и пар)',
            'phone' => '+996700000003',
            'email' => null,
        ]);

        User::factory()->create([
            'name' => 'Айгуль',
            'phone' => '+996555000001',
            'email' => 'aigul@foodrescue.test',
        ]);

        User::factory()->create([
            'name' => 'Бакыт',
            'phone' => '+996555000002',
            'email' => null,
            'locale' => Locale::Ky,
        ]);

        // Заблокирован за 3 no-show: сами no-show создаёт OfferSeeder.
        User::factory()->blocked()->create([
            'name' => 'Эрмек',
            'phone' => '+996555000003',
            'email' => null,
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Actions\Users\BlockUser;
use App\Actions\Users\UnblockUser;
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
        $admin = User::factory()->admin()->create([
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

        // Сотрудник заведения, чья заявка ждёт модерации: админ видит его email.
        User::factory()->partner(Partner::where('name', 'Свежий прилавок')->sole())->create([
            'name' => 'Марат (Свежий прилавок)',
            'phone' => '+996700000004',
            'email' => 'prilavok@foodrescue.test',
        ]);

        // Заблокирован админом вручную за 3 no-show: сами no-show создаёт OfferSeeder.
        $ermek = User::factory()->create([
            'name' => 'Эрмек',
            'phone' => '+996555000003',
            'email' => null,
        ]);
        app(BlockUser::class)->handle($ermek, $admin);

        // Был заблокирован и разблокирован: история блокировки остаётся.
        $jyldyz = User::factory()->create([
            'name' => 'Жылдыз',
            'phone' => '+996555000004',
            'email' => null,
        ]);
        app(BlockUser::class)->handle($jyldyz, $admin);
        app(UnblockUser::class)->handle($jyldyz);
    }
}

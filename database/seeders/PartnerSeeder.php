<?php

namespace Database\Seeders;

use App\Enums\District;
use App\Enums\PartnerStatus;
use App\Enums\PartnerType;
use App\Models\Partner;
use Illuminate\Database\Seeder;

/**
 * 10 вымышленных заведений. Названия придуманы, координаты — реальные точки
 * в черте Бишкека. Восемь заведений одобрены, одно ждёт модерации,
 * одно приостановлено.
 */
class PartnerSeeder extends Seeder
{
    public function run(): void
    {
        $partners = [
            ['Тёплый тандыр', PartnerType::Bakery, District::Pervomaysky, 'ул. Киевская, 95', 42.8768, 74.5973, PartnerStatus::Active],
            ['Медовый слой', PartnerType::Confectionery, District::Pervomaysky, 'пр. Эркиндик, 21', 42.8802, 74.6069, PartnerStatus::Active],
            ['Зерно и пар', PartnerType::Coffee, District::Leninsky, 'ул. Ахунбаева, 129', 42.8458, 74.5856, PartnerStatus::Active],
            ['Кафе на углу', PartnerType::Cafe, District::Leninsky, 'ул. Жибек Жолу, 300', 42.8862, 74.5745, PartnerStatus::Active],
            ['Булочная №7', PartnerType::Bakery, District::Oktyabrsky, 'ул. Токтоналиева, 4', 42.8368, 74.6252, PartnerStatus::Active],
            ['Кофе и облака', PartnerType::Coffee, District::Oktyabrsky, 'пр. Чуй, 2', 42.8726, 74.6302, PartnerStatus::Active],
            ['Сахарный дворик', PartnerType::Confectionery, District::Sverdlovsky, 'ул. Ибраимова, 115', 42.8851, 74.6158, PartnerStatus::Active],
            ['Казан у арыка', PartnerType::Restaurant, District::Sverdlovsky, 'ул. Курманжан Датка, 209', 42.8636, 74.6528, PartnerStatus::Active],
            ['Свежий прилавок', PartnerType::Grocery, District::Leninsky, 'ул. Фучика, 3', 42.8935, 74.5880, PartnerStatus::Pending],
            ['Боорсок и чай', PartnerType::Cafe, District::Oktyabrsky, 'мкр. Джал, 15', 42.8327, 74.5945, PartnerStatus::Suspended],
            ['Лепёшка у моста', PartnerType::Bakery, District::Sverdlovsky, 'ул. Жукеева-Пудовкина, 77', 42.8712, 74.6401, PartnerStatus::Rejected],
        ];

        foreach ($partners as [$name, $type, $district, $address, $lat, $lng, $status]) {
            Partner::factory()->create([
                'name' => $name,
                'type' => $type,
                'district' => $district,
                'address' => $address,
                'lat' => $lat,
                'lng' => $lng,
                'status' => $status,
                // Метки модерации согласованы со статусом (CHECK в базе).
                'approved_at' => in_array($status, [PartnerStatus::Active, PartnerStatus::Suspended], true) ? now()->subMonth() : null,
                'suspended_at' => $status === PartnerStatus::Suspended ? now()->subDays(2) : null,
                'rejected_at' => $status === PartnerStatus::Rejected ? now()->subDays(3) : null,
                'description' => 'Свежая выпечка и блюда дня. Остатки — со скидкой вечером.',
            ]);
        }
    }
}

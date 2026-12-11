<?php

namespace App\Models;

use App\Enums\District;
use App\Enums\PartnerStatus;
use App\Enums\PartnerType;
use Carbon\CarbonImmutable;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Заведение: пекарня, кофейня, кафе и т. п.
 *
 * @property int $id
 * @property string $name
 * @property PartnerType $type
 * @property string|null $description
 * @property string $address
 * @property District $district
 * @property float $lat
 * @property float $lng
 * @property string $phone
 * @property PartnerStatus $status
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $rejected_at
 * @property CarbonImmutable|null $suspended_at
 * @property int $commission_rate_bp
 * @property string $rating_avg
 * @property int $rating_count
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
// status, комиссия и рейтинг меняются только через Actions, поэтому их нет в Fillable.
#[Fillable(['name', 'type', 'description', 'address', 'district', 'lat', 'lng', 'phone'])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PartnerType::class,
            'district' => District::class,
            'status' => PartnerStatus::class,
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'suspended_at' => 'datetime',
            'lat' => 'float',
            'lng' => 'float',
            'commission_rate_bp' => 'integer',
            'rating_avg' => 'decimal:2',
            'rating_count' => 'integer',
        ];
    }

    /**
     * Сотрудники заведения.
     *
     * @return HasMany<User, $this>
     */
    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * Каталог товаров заведения.
     *
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Рейтинг показываем покупателям только от rating.min_reviews отзывов:
     * одна-две оценки ничего не говорят о заведении.
     */
    public function showsRating(): bool
    {
        return $this->rating_count >= config('foodrescue.rating.min_reviews');
    }

    /**
     * «4,7» — средняя оценка с одним знаком после запятой. float здесь только
     * для вывода оценки, к деньгам он отношения не имеет.
     */
    public function ratingLabel(): string
    {
        return number_format((float) $this->rating_avg, 1, ',', '');
    }

    /**
     * Маршрут в приложении 2GIS. Формат взят из справки 2GIS
     * (https://help.2gis.com/question/developers-launching-2gis-navigation-using-deeplink):
     * dgis://2gis.ru/routeSearch/rsType/<тип>/to/<долгота>,<широта>.
     * Работает только с установленным приложением, веб-варианта в справке нет,
     * поэтому ссылку показываем на телефонах.
     */
    public function twoGisRouteUrl(): string
    {
        return sprintf('dgis://2gis.ru/routeSearch/rsType/pedestrian/to/%F,%F', $this->lng, $this->lat);
    }

    /**
     * Точка заведения на openstreetmap.org (mlat/mlon ставят маркер) — для компьютера,
     * где приложения 2GIS нет. Это карта с отметкой, а не построенный маршрут.
     */
    public function osmUrl(): string
    {
        $lat = sprintf('%F', $this->lat);
        $lng = sprintf('%F', $this->lng);

        return "https://www.openstreetmap.org/?mlat={$lat}&mlon={$lng}#map=17/{$lat}/{$lng}";
    }

    public function isActive(): bool
    {
        return $this->status === PartnerStatus::Active;
    }
}

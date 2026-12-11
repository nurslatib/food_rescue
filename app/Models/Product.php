<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Товар из каталога заведения. Из него создаётся офер типа item: офер копирует
 * название, описание и фото (снимок), поэтому правка товара старые оферы не меняет.
 * Товары не удаляются, только архивируются.
 *
 * @property int $id
 * @property int $partner_id
 * @property string $name
 * @property string|null $description
 * @property string|null $image_path
 * @property string|null $thumb_path
 * @property int|null $default_original_price
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
// partner_id, пути к фото и archived_at выставляют Actions, а не форма.
#[Fillable(['name', 'description', 'default_original_price'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_original_price' => 'integer',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return HasMany<Offer, $this>
     */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * Товары не в архиве: только из них можно публиковать оферы.
     *
     * @param  Builder<Product>  $query
     */
    #[Scope]
    protected function notArchived(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function thumbUrl(): ?string
    {
        return $this->thumb_path !== null ? Storage::disk(config('foodrescue.media.disk'))->url($this->thumb_path) : null;
    }
}

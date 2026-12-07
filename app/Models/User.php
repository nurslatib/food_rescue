<?php

namespace App\Models;

use App\Enums\Locale;
use App\Enums\UserRole;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $phone
 * @property string|null $email
 * @property string $password
 * @property UserRole $role
 * @property int|null $partner_id
 * @property Locale $locale
 * @property CarbonImmutable|null $blocked_until
 * @property CarbonImmutable|null $blocked_at
 * @property int|null $blocked_by
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
// role, partner_id и поля блокировки не входят в Fillable: их нельзя подставить
// из формы. Их выставляют только Actions, сиды и фабрики.
#[Fillable(['name', 'phone', 'email', 'password', 'locale'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'role' => UserRole::class,
            'locale' => Locale::class,
            'blocked_until' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    /**
     * Заведение, в котором работает сотрудник (только для роли partner).
     *
     * @return BelongsTo<Partner, $this>
     */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function hasRole(UserRole $role): bool
    {
        return $this->role === $role;
    }

    public function isBlocked(): bool
    {
        return $this->blocked_until !== null && $this->blocked_until->isFuture();
    }

    /**
     * Текст для заблокированного покупателя. Нейтральный: блокирует админ
     * вручную, и причина не обязательно в неявках.
     */
    public function blockedNotice(): string
    {
        return __('Бронирование недоступно до :date. Если это ошибка, свяжитесь с нами: :contact', [
            'date' => $this->blocked_until?->translatedFormat('j F, H:i'),
            'contact' => config('foodrescue.support.contact'),
        ]);
    }

    /**
     * Имя маршрута главной страницы, куда пользователь попадает после входа.
     */
    public function homeRoute(): string
    {
        return match ($this->role) {
            UserRole::Buyer => 'home',
            UserRole::Partner => 'partner.today',
            UserRole::Admin => 'admin.dashboard',
        };
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}

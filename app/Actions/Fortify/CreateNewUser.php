<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Locale;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Регистрация всегда создаёт покупателя. Партнёров и админов
     * назначают отдельно, через форму регистрации роль не выбрать.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->ensureNotThrottled();

        $input['phone'] = Phone::normalize($input['phone'] ?? null) ?? ($input['phone'] ?? '');
        $input['email'] = filled($input['email'] ?? null) ? Str::lower($input['email']) : null;

        Validator::make($input, [
            'name' => $this->nameRules(),
            'phone' => $this->phoneRules(),
            'email' => $this->emailRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $user = new User([
            'name' => $input['name'],
            'phone' => $input['phone'],
            'email' => $input['email'],
            'password' => $input['password'],
            // Язык, на котором человек смотрел сайт при регистрации.
            'locale' => Locale::tryFrom(app()->getLocale()) ?? Locale::Ru,
        ]);
        $user->role = UserRole::Buyer;
        $user->save();

        return $user;
    }

    /**
     * У маршрута регистрации Fortify нет своего лимитера, а через этот метод
     * проходит каждая попытка регистрации. Считаем попытки по IP, и неудачные тоже.
     *
     * @throws ValidationException
     */
    private function ensureNotThrottled(): void
    {
        $key = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, config('foodrescue.register_per_hour'))) {
            throw ValidationException::withMessages([
                'phone' => __('Слишком много попыток. Повторите через :seconds с.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        RateLimiter::hit($key, 3600);
    }
}

<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\Locale;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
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
}

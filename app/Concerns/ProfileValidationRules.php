<?php

namespace App\Concerns;

use App\Enums\Locale;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Unique;

trait ProfileValidationRules
{
    /**
     * Правила для имени, email и языка. Телефон в профиле не меняется:
     * это логин, и смену номера мы пока не поддерживаем.
     *
     * @return array<string, array<int, Enum|Unique|ValidationRule|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => $this->emailRules($userId),
            'locale' => ['required', Rule::enum(Locale::class)],
        ];
    }

    /**
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Телефон проверяем уже после Phone::normalize(): если номер не удалось
     * распознать, в поле останется исходная строка и сработает regex.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function phoneRules(): array
    {
        return [
            'required',
            'string',
            'regex:/^\+996\d{9}$/',
            Rule::unique(User::class),
        ];
    }

    /**
     * Email необязателен: он нужен только для сброса пароля.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null): array
    {
        return [
            'nullable',
            'string',
            'email',
            'max:255',
            $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId),
        ];
    }
}

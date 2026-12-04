<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Ограничение частоты для действий Livewire. Middleware throttle здесь не помогает:
 * действия компонента приходят запросами на общий адрес /livewire/update,
 * а не на маршрут страницы. Поэтому считаем попытки прямо в компоненте.
 */
trait RateLimitsActions
{
    /**
     * Считает попытку пользователя. Если лимит из config/foodrescue.php
     * (rate_limits.<limit>, попыток в минуту) исчерпан — ошибка в поле $errorField.
     * Считаются все попытки, и удачные тоже: так проще и надёжнее против перебора.
     *
     * @throws ValidationException
     */
    protected function rateLimit(string $limit, string $errorField): void
    {
        $key = $limit.':'.Auth::id();

        if (RateLimiter::tooManyAttempts($key, config("foodrescue.rate_limits.{$limit}"))) {
            throw ValidationException::withMessages([
                $errorField => __('Слишком много попыток. Повторите через :seconds с.', ['seconds' => RateLimiter::availableIn($key)]),
            ]);
        }

        RateLimiter::hit($key, 60);
    }
}

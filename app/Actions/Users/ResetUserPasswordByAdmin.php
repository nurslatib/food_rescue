<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ручной сброс пароля: SMS в MVP нет, а email у покупателя необязателен.
 * Админ называет временный пароль пользователю (по телефону, лично), пользователь
 * меняет его в настройках. Право сбрасывать проверяет UserPolicy::resetPassword.
 */
class ResetUserPasswordByAdmin
{
    /**
     * @return string временный пароль; в базе хранится только его хеш, второй раз его не показать
     *
     * @throws ValidationException
     */
    public function handle(User $user): string
    {
        // Пароль админа так не сбрасывают: иначе один админ мог бы войти под другим.
        if ($user->hasRole(UserRole::Admin)) {
            throw ValidationException::withMessages([
                'user' => __('Пароль администратора так сбросить нельзя.'),
            ]);
        }

        $password = self::temporaryPassword();

        DB::transaction(function () use ($user, $password) {
            $user->password = $password;
            // Тот, кто знал старый пароль, не должен остаться в системе:
            // удаляем сессии и токен «Запомнить меня».
            $user->remember_token = null;
            $user->save();

            DB::table(config('session.table'))->where('user_id', $user->id)->delete();
        });

        return $password;
    }

    /**
     * 12 символов из строчных букв и цифр без похожих друг на друга (0/o, 1/l/i):
     * пароль диктуют по телефону. 31 вариант на символ, 12 символов — около 59 бит,
     * для временного пароля при лимите попыток входа этого достаточно.
     */
    private static function temporaryPassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $password = '';

        for ($i = 0; $i < 12; $i++) {
            $password .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $password;
    }
}

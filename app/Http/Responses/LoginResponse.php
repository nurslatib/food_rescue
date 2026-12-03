<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

/**
 * После входа ведём пользователя на главную страницу его роли:
 * покупателя — к ленте, партнёра — в «Сегодня», админа — в панель.
 */
class LoginResponse implements LoginResponseContract
{
    public function toResponse($request): Response
    {
        return redirect()->intended(route($request->user()->homeRoute()));
    }
}

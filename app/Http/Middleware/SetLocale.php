<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Выбирает язык интерфейса: сначала из профиля пользователя,
 * для гостя — из сессии, иначе язык по умолчанию (ru).
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        // У гостя user() — null; «??» это выдерживает и берёт язык из сессии.
        $locale = $request->user()->locale
            ?? Locale::tryFrom((string) $request->session()->get('locale'));

        if ($locale !== null) {
            app()->setLocale($locale->value);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пускает дальше, только если роль пользователя в списке.
 * Использование в маршрутах: ->middleware('role:partner') или 'role:partner,admin'.
 * Стоит после 'auth', поэтому гостя сюда не доходит.
 */
class EnsureUserHasRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $allowed = array_map(fn (string $role) => UserRole::from($role), $roles);

        abort_unless(in_array($request->user()?->role, $allowed, true), 403);

        return $next($request);
    }
}

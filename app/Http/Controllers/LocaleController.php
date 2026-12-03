<?php

namespace App\Http\Controllers;

use App\Enums\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /**
     * Переключатель языка. Гостю запоминаем выбор в сессии,
     * пользователю — ещё и в профиле, чтобы язык сохранялся между устройствами.
     */
    public function update(Request $request, Locale $locale): RedirectResponse
    {
        $request->session()->put('locale', $locale->value);

        $request->user()?->update(['locale' => $locale]);

        return redirect()->back();
    }
}

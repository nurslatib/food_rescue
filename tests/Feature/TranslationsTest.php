<?php

use Symfony\Component\Finder\Finder;

// Основной язык — русский, строки интерфейса пишутся по-русски прямо в __().
// Кыргызский перевод лежит в lang/ky.json. Тест находит в коде все строки
// вида __('...') и проверяет, что у каждой есть перевод: иначе на ky
// пользователь увидел бы русский текст.

/**
 * Все строковые литералы из вызовов __() в app/ и resources/views.
 *
 * @return array<string, string> строка => файл, где она встретилась впервые
 */
function translatableStrings(): array
{
    $files = Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php');
    $strings = [];

    foreach ($files as $file) {
        // Литерал в одинарных или двойных кавычках сразу после «__(».
        preg_match_all(
            '/__\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/u',
            $file->getContents(),
            $matches,
            PREG_SET_ORDER,
        );

        foreach ($matches as $match) {
            $string = ($match[1] ?? '') !== '' ? stripslashes($match[1]) : stripslashes($match[2] ?? '');

            if ($string !== '') {
                $strings[$string] ??= $file->getRelativePathname();
            }
        }
    }

    return $strings;
}

test('у каждой строки интерфейса есть перевод в lang/ky.json', function () {
    $ky = json_decode(file_get_contents(lang_path('ky.json')), true, flags: JSON_THROW_ON_ERROR);

    $missing = collect(translatableStrings())
        // Ключи вида validation.required переводятся файлами lang/ky/*.php.
        ->reject(fn (string $file, string $key) => trans($key, locale: 'ky') !== $key)
        ->reject(fn (string $file, string $key) => array_key_exists($key, $ky))
        ->map(fn (string $file, string $key) => "{$key}  ({$file})")
        ->values()
        ->all();

    expect($missing)->toBe([], "Нет перевода в lang/ky.json:\n".implode("\n", $missing));
});

test('тест находит строки в коде', function () {
    // Защита от регулярки, которая молча перестала что-либо находить.
    expect(translatableStrings())->toHaveKey('Мои брони')
        ->and(count(translatableStrings()))->toBeGreaterThan(100);
});

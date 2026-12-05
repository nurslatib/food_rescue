<?php

use Symfony\Component\Finder\Finder;

// Основной язык — русский, строки интерфейса пишутся по-русски прямо в __().
// Кыргызский перевод лежит в lang/ky.json. Тест находит в коде все строки
// вида __('...') и #[Title('...')] (заголовок страницы переводит
// partials/head.blade.php) и проверяет, что у каждой есть перевод: иначе на ky
// пользователь увидел бы русский текст.

/**
 * Строковые литералы из __() и #[Title()] в одном куске кода.
 *
 * @return list<string>
 */
function extractTranslatable(string $code): array
{
    // Литерал в одинарных или двойных кавычках сразу после «__(» или «#[Title(».
    preg_match_all(
        '/(?:__|#\[Title)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\]|\\\\.)*)")/u',
        $code,
        $matches,
        PREG_SET_ORDER,
    );

    return collect($matches)
        ->map(fn (array $match) => ($match[1] ?? '') !== '' ? stripslashes($match[1]) : stripslashes($match[2] ?? ''))
        ->filter(fn (string $string) => $string !== '')
        ->values()
        ->all();
}

/**
 * Все такие строки в app/ и resources/views.
 *
 * @return array<string, string> строка => файл, где она встретилась впервые
 */
function translatableStrings(): array
{
    $files = Finder::create()->files()->in([app_path(), resource_path('views')])->name('*.php');
    $strings = [];

    foreach ($files as $file) {
        foreach (extractTranslatable($file->getContents()) as $string) {
            $strings[$string] ??= $file->getRelativePathname();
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

test('тест находит строки в __() и #[Title()]', function () {
    $code = <<<'PHP'
        #[Title('Заголовок страницы')]
        {{ __('Строка в шаблоне') }} __("Двойные кавычки") __('Апостроф \' внутри') __($variable)
        PHP;

    expect(extractTranslatable($code))->toBe([
        'Заголовок страницы', 'Строка в шаблоне', 'Двойные кавычки', "Апостроф ' внутри",
    ]);

    // Защита от регулярки, которая молча перестала что-либо находить в проекте.
    expect(translatableStrings())->toHaveKey('Мои брони')
        ->and(count(translatableStrings()))->toBeGreaterThan(100);
});

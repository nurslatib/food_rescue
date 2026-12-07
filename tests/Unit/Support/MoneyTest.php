<?php

use App\Support\Money;

test('целые сомы выводятся без копеек', function () {
    expect(Money::format(15000))->toBe("150\u{00A0}сом");
});

test('тыйыны выводятся через запятую с двумя знаками', function () {
    expect(Money::format(15050))->toBe("150,50\u{00A0}сом")
        ->and(Money::format(15005))->toBe("150,05\u{00A0}сом")
        ->and(Money::format(5))->toBe("0,05\u{00A0}сом");
});

test('тысячи отделяются неразрывным пробелом', function () {
    expect(Money::format(125000))->toBe("1\u{00A0}250\u{00A0}сом")
        ->and(Money::format(123456789))->toBe("1\u{00A0}234\u{00A0}567,89\u{00A0}сом");
});

test('ноль', function () {
    expect(Money::format(0))->toBe("0\u{00A0}сом");
});

test('parse переводит сомы из формы в тыйыны', function (string $input, int $expected) {
    expect(Money::parse($input))->toBe($expected);
})->with([
    ['150', 15000],
    ['150,5', 15050],
    ['150.50', 15050],
    ['0,29', 29],
    ['1 250', 125000],
    [" 1\u{00A0}250,75 ", 125075],
]);

test('parse возвращает null для мусора', function (?string $input) {
    expect(Money::parse($input))->toBeNull();
})->with([null, '', 'abc', '-5', '1,234', '12,3,4', '1e3']);

test('toInput и parse — взаимно обратные', function (int $tyiyn) {
    expect(Money::parse(Money::toInput($tyiyn)))->toBe($tyiyn);
})->with([0, 5, 15000, 15050, 125075]);

test('сумма для CSV — всегда два знака после запятой и без пробелов', function (int $tyiyn, string $expected) {
    expect(Money::forCsv($tyiyn))->toBe($expected);
})->with([
    [123450, '1234,50'],
    [100000, '1000,00'],
    [5, '0,05'],
    [0, '0,00'],
]);

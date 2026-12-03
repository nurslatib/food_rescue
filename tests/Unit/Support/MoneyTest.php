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

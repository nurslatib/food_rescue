<?php

use App\Support\Distance;

test('меньше километра — в метрах, с точностью до 10 м', function (float $km, string $expected) {
    expect(Distance::format($km))->toBe($expected);
})->with([
    [0.348, "350\u{00A0}м"],
    [0.0, "10\u{00A0}м"],
    [0.994, "990\u{00A0}м"],
]);

test('от километра — в км, до 10 км с одним знаком', function (float $km, string $expected) {
    expect(Distance::format($km))->toBe($expected);
})->with([
    [1.0, "1\u{00A0}км"],
    [1.24, "1,2\u{00A0}км"],
    [9.96, "10\u{00A0}км"],
    [12.6, "13\u{00A0}км"],
]);

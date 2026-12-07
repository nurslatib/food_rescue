<?php

use App\Support\Percent;

test('доля в процентах с одним знаком', function () {
    expect(Percent::of(1, 8))->toBe("12,5\u{00A0}%")
        ->and(Percent::of(3, 3))->toBe("100,0\u{00A0}%")
        ->and(Percent::of(0, 5))->toBe("0,0\u{00A0}%");
});

test('если делить не на что — прочерк, а не 0 %', function () {
    expect(Percent::of(0, 0))->toBe('—');
});

test('ставка комиссии из базисных пунктов', function () {
    expect(Percent::fromBasisPoints(1200))->toBe('12')
        ->and(Percent::fromBasisPoints(1250))->toBe('12,5')
        ->and(Percent::fromBasisPoints(1275))->toBe('12,75');
});

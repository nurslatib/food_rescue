<?php

use App\Support\Phone;

test('разные форматы ввода приводятся к +996XXXXXXXXX', function (string $input) {
    expect(Phone::normalize($input))->toBe('+996555123456');
})->with([
    '0555 12-34-56',
    '0555123456',
    '555123456',
    '+996 555 123 456',
    '996555123456',
    '+996 (555) 12-34-56',
]);

test('неправильный номер даёт null', function (?string $input) {
    expect(Phone::normalize($input))->toBeNull();
})->with([
    null,
    '',
    '12345',
    '+7 999 123 45 67',
    '0055123456',
    '+996 555 123 4567',
]);

test('номер форматируется для чтения', function () {
    expect(Phone::format('+996555123456'))->toBe('+996 555 12-34-56');
});

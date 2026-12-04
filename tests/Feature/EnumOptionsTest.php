<?php

use App\Enums\District;
use App\Enums\OfferKind;
use App\Enums\PartnerType;

test('options() у enum отдаёт значение => подпись для каждого варианта', function (string $enum) {
    $options = $enum::options();

    expect(array_keys($options))->toBe(array_column($enum::cases(), 'value'));

    foreach ($enum::cases() as $case) {
        expect($options[$case->value])->toBe($case->label());
    }
})->with([PartnerType::class, District::class, OfferKind::class]);

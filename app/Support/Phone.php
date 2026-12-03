<?php

namespace App\Support;

/**
 * Телефоны храним в одном формате: +996XXXXXXXXX (код страны и 9 цифр).
 * Люди вводят номер по-разному, поэтому всё приводим к этому виду
 * и при регистрации, и при входе.
 */
class Phone
{
    /**
     * «0555 12-34-56», «555123456», «+996 555 123 456» → «+996555123456».
     * Если это не кыргызский мобильный номер, возвращает null.
     */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        $local = match (true) {
            strlen($digits) === 12 && str_starts_with($digits, '996') => substr($digits, 3),
            strlen($digits) === 10 && str_starts_with($digits, '0') => substr($digits, 1),
            strlen($digits) === 9 => $digits,
            default => null,
        };

        // Номер оператора не начинается с нуля.
        if ($local === null || str_starts_with($local, '0')) {
            return null;
        }

        return '+996'.$local;
    }

    /**
     * «+996555123456» → «+996 555 12-34-56», чтобы номер было удобно читать.
     */
    public static function format(string $phone): string
    {
        if (! preg_match('/^\+996(\d{3})(\d{2})(\d{2})(\d{2})$/', $phone, $m)) {
            return $phone;
        }

        return "+996 {$m[1]} {$m[2]}-{$m[3]}-{$m[4]}";
    }
}

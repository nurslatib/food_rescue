<?php

namespace App\Enums;

/**
 * Кто отменил бронь.
 */
enum CancelledBy: string
{
    case Buyer = 'buyer';
    case Partner = 'partner';
    case Admin = 'admin';
}

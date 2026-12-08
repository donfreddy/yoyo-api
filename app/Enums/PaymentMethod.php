<?php

namespace App\Enums;

/** How the rider settles the ride. */
enum PaymentMethod: string
{
    use HasEnumHelpers;

    case Cash = 'cash';
    case Card = 'card';
    case Wallet = 'wallet';
    case Online = 'online';
}

<?php

namespace App\Enums;

/** What a payment record is for. */
enum PaymentPurpose: string
{
    use HasEnumHelpers;

    case Ride = 'ride';
    case WalletTopup = 'wallet_topup';
    case Tip = 'tip';
}

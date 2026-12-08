<?php

namespace App\Enums;

/** Business reason for a wallet movement (used for reporting). */
enum TransactionSource: string
{
    use HasEnumHelpers;

    case RidePayment = 'ride_payment';
    case RideEarning = 'ride_earning';
    case Commission = 'commission';
    case TopUp = 'top_up';
    case Withdrawal = 'withdrawal';
    case Refund = 'refund';
    case ReferralBonus = 'referral_bonus';
    case Incentive = 'incentive';
    case Tip = 'tip';
    case AdminAdjustment = 'admin_adjustment';
    case CancellationFee = 'cancellation_fee';
    case Promo = 'promo';
    case NoShowPenalty = 'no_show_penalty';
    case NoShowRefund = 'no_show_refund';
}

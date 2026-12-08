<?php

namespace App\Services\Wallet;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\TransactionSource;
use App\Models\Payment;
use App\Models\Ride;

/**
 * Moves the money of a finished ride between the rider, the driver and the platform.
 *  - Cash: the driver keeps the whole fare, so the platform's share (fare − driver earning) is debited from
 *    the driver's wallet (or credited back when a platform-funded promo made it negative).
 *  - Wallet: the rider pays from the wallet and the driver is credited their earning.
 *  - Card / online: the driver is credited once the rider's payment is confirmed (see creditDriverEarning).
 * Every entry is idempotent per ride, so a retried settlement never moves money twice.
 */
class RideSettlementService
{
    /** Every movement goes through the wallet ledger, one entry per ride and source, so retries are harmless. */
    public function __construct(private readonly WalletService $wallet) {}

    /** Settles a completed ride by payment method: cash and wallet now, card and online later when the gateway confirms payment. */
    public function settleCompleted(Ride $ride): void
    {
        match ($ride->payment_method) {
            PaymentMethod::Cash => $this->settleCash($ride),
            PaymentMethod::Wallet => $this->payFromWallet($ride, allowNegative: true),
            PaymentMethod::Card, PaymentMethod::Online => null, // paid by the rider through a gateway afterwards
        };
    }

    /** Charges the rider's fee to their wallet (it may become dues) and compensates the driver who came. */
    public function settleCancellationFee(Ride $ride): void
    {
        $fee = (float) $ride->cancellation_fee;
        if ($fee <= 0) {
            return;
        }

        $this->wallet->debit($ride->rider, $fee, TransactionSource::CancellationFee, $ride, $this->label($ride), once: true, allowNegative: true);
        $this->recordPayment($ride, $fee, PaymentMethod::Wallet);
        $ride->forceFill(['payment_status' => PaymentStatus::Paid])->save();

        $driverShare = round($fee - $this->commissionOn($ride, $fee), 2);
        if ($ride->driver && $driverShare > 0) {
            $this->wallet->credit($ride->driver->user, $driverShare, TransactionSource::CancellationFee, $ride, $this->label($ride), once: true);
        }
    }

    /** Credits the driver once the platform has actually received the fare (wallet or gateway). */
    public function creditDriverEarning(Ride $ride): void
    {
        $earning = (float) $ride->driver_earning;
        if ($ride->driver && $earning > 0) {
            $this->wallet->credit($ride->driver->user, $earning, TransactionSource::RideEarning, $ride, $this->label($ride), once: true);
        }
    }

    /** Debits the platform's share from the driver's wallet (it may go negative), or credits the driver when a promo made it negative. */
    private function settleCash(Ride $ride): void
    {
        $platformShare = round((float) $ride->total_fare - (float) $ride->driver_earning, 2);
        $driver = $ride->driver->user;

        if ($platformShare > 0) {
            $this->wallet->debit($driver, $platformShare, TransactionSource::Commission, $ride, $this->label($ride), once: true, allowNegative: true);
        } elseif ($platformShare < 0) {
            $this->wallet->credit($driver, -$platformShare, TransactionSource::Promo, $ride, $this->label($ride), once: true);
        }
    }

    /**
     * Pays a finished ride from the rider's wallet. At completion an overdraft is allowed (it becomes dues);
     * a rider choosing the wallet afterwards must have the balance.
     */
    public function payFromWallet(Ride $ride, bool $allowNegative = false): void
    {
        $this->wallet->debit($ride->rider, (float) $ride->total_fare, TransactionSource::RidePayment, $ride, $this->label($ride), once: true, allowNegative: $allowNegative);
        $this->recordPayment($ride, (float) $ride->total_fare, PaymentMethod::Wallet);
        $ride->forceFill(['payment_status' => PaymentStatus::Paid])->save();

        $this->creditDriverEarning($ride);
    }

    /** The ride's paid payment row for this method, created on the first call and reused on retries. */
    private function recordPayment(Ride $ride, float $amount, PaymentMethod $method): Payment
    {
        return $ride->payments()->firstOrCreate(
            ['purpose' => PaymentPurpose::Ride, 'method' => $method, 'status' => PaymentStatus::Paid],
            ['user_id' => $ride->rider_id, 'amount' => $amount, 'currency' => $ride->currency, 'paid_at' => now()],
        );
    }

    /** The fare plan's commission rule applied to a fee; the driver keeps the rest. */
    private function commissionOn(Ride $ride, float $amount): float
    {
        $plan = $ride->farePlan();

        return $plan ? $plan->commissionFor($amount) : 0.0;
    }

    /** Ledger description naming the ride by its booking number, in the current language. */
    private function label(Ride $ride): string
    {
        return __('Ride :number', ['number' => $ride->booking_number]);
    }
}

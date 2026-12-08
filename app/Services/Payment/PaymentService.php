<?php

namespace App\Services\Payment;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RideStatus;
use App\Enums\TransactionSource;
use App\Events\RidePaid;
use App\Exceptions\ApiException;
use App\Models\ActivityLog;
use App\Models\Admin;
use App\Models\Payment;
use App\Models\Ride;
use App\Models\User;
use App\Notifications\PaymentReceived;
use App\Notifications\PaymentRefunded;
use App\Notifications\TipReceived;
use App\Services\Wallet\RideSettlementService;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gateway payments (wallet top-ups, card / online rides, tips): hosted checkout → the provider's page → the app
 * returns or a webhook arrives → confirm() asks the gateway for the outcome → markPaid() moves the money exactly once.
 */
class PaymentService
{
    private const OPEN_STATUSES = [PaymentStatus::Pending, PaymentStatus::Processing];

    private const REFUNDABLE_STATUSES = [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded];

    /** Most query values kept from a gateway's return, and the longest value. */
    public const RETURN_QUERY_KEYS = 10;

    public const RETURN_QUERY_LENGTH = 100;

    /** Takes the gateway registry, the payment method rules and the wallet and ride settlement services that move the money. */
    public function __construct(
        private readonly PaymentGateways $gateways,
        private readonly PaymentMethods $methods,
        private readonly WalletService $wallet,
        private readonly RideSettlementService $settlement,
    ) {}

    /**
     * Opens a hosted checkout page for a wallet top-up; the wallet is credited only once the gateway confirms the payment.
     * Throws ApiException (422) when top-ups are off for the user, below wallet.min_topup, over wallet.max_balance or the gateway is unavailable.
     */
    public function topUp(User $user, float $amount, string $gateway): Payment
    {
        if (! $this->methods->canTopUp($user)) {
            throw new ApiException(__('The wallet is not available.'), 422, 'wallet_disabled');
        }

        $minimum = (float) setting('wallet.min_topup');
        if ($amount < $minimum) {
            throw new ApiException(__('The minimum top-up is :amount.', ['amount' => money($minimum)]), 422, 'below_minimum_topup');
        }

        $maximum = (float) setting('wallet.max_balance');
        if ((float) $user->wallet_balance + $amount > $maximum) {
            throw new ApiException(__('Your wallet can hold up to :amount.', ['amount' => money($maximum)]), 422, 'above_max_balance');
        }

        return $this->startCheckout($user, PaymentPurpose::WalletTopup, PaymentMethod::Online, $amount, $gateway);
    }

    /** Card / online rides are paid after completion; the rider picks the gateway on the payment screen. */
    public function payRide(Ride $ride, User $rider, string $gateway): Payment
    {
        $this->assertAwaitingOnlinePayment($ride);
        $method = $gateway === 'stripe' && $ride->payment_method === PaymentMethod::Card ? PaymentMethod::Card : PaymentMethod::Online;

        return $this->startCheckout($rider, PaymentPurpose::Ride, $method, (float) $ride->total_fare, $gateway, $ride);
    }

    /** Wallet tips are settled at once; other methods return a pending payment with a checkout page. */
    public function tip(Ride $ride, User $rider, float $amount, PaymentMethod $method, ?string $gateway): Payment
    {
        if (! setting('features.tips')) {
            throw new ApiException(__('Tips are not available.'), 422, 'tips_disabled');
        }
        if ($ride->status !== RideStatus::Completed || ! $ride->driver_id) {
            throw new ApiException(__('You can tip once the ride is completed.'), 409, 'ride_not_completed');
        }
        if ($amount <= 0 || $amount > (float) setting('payment.max_tip')) {
            throw new ApiException(__('A tip can be up to :amount.', ['amount' => money(setting('payment.max_tip'))]), 422, 'invalid_tip_amount');
        }

        if ($method === PaymentMethod::Wallet) {
            return DB::transaction(function () use ($ride, $rider, $amount) {
                $payment = $this->createPayment($rider, PaymentPurpose::Tip, PaymentMethod::Wallet, $amount, null, $ride);
                $this->wallet->debit($rider, $amount, TransactionSource::Tip, $payment, __('Tip for ride :number', ['number' => $ride->booking_number]));

                return $this->markPaid($payment, GatewayResult::paid(null));
            });
        }

        if (! $this->methods->isAvailable($method) || $gateway === null) {
            throw new ApiException(__('This payment method is not available.'), 422, 'payment_method_unavailable');
        }

        return $this->startCheckout($rider, PaymentPurpose::Tip, $method, $amount, $gateway, $ride);
    }

    /**
     * Card rides: charge the rider's default saved card as soon as the trip ends. If it is declined
     * or needs 3-D Secure, the ride stays unpaid and the rider pays on the hosted page instead.
     */
    public function chargeSavedCard(Ride $ride): ?Payment
    {
        $stripe = $this->gateways->card();
        $card = $ride->rider->savedCards()->where('gateway', 'stripe')->orderByDesc('is_default')->latest('id')->first();

        if (! $stripe || ! $card || $ride->payment_method !== PaymentMethod::Card || $ride->payment_status !== PaymentStatus::Pending) {
            return null;
        }

        $payment = $this->createPayment($ride->rider, PaymentPurpose::Ride, PaymentMethod::Card, (float) $ride->total_fare, 'stripe', $ride);

        return $this->apply($payment, $stripe->chargeSavedCard($payment, $card));
    }

    /**
     * Keeps the query a gateway added to the return URL (e.g. bKash's status=success|failure|cancel) on a pending payment, for
     * gateways that need it to finish. The apps send it with confirm, as their web view stops at the return URL.
     */
    public function recordReturn(Payment $payment, array $query): void
    {
        $query = collect($query)->filter(fn ($value, $key) => is_string($key) && is_string($value))
            ->take(self::RETURN_QUERY_KEYS)->map(fn (string $value) => mb_substr($value, 0, self::RETURN_QUERY_LENGTH));
        if ($query->isNotEmpty() && $payment->status === PaymentStatus::Pending) {
            $payment->update(['gateway_response' => array_merge($payment->gateway_response ?? [], ['return_query' => $query->all()])]);
        }
    }

    /** Asks the gateway for an open payment's outcome (the app calls this after the hosted page closes). */
    public function confirm(Payment $payment): Payment
    {
        if (! in_array($payment->status, self::OPEN_STATUSES, true) || ! $payment->gateway) {
            return $payment;
        }

        $gateway = $this->gateways->all()[$payment->gateway] ?? null;

        try {
            return $gateway ? $this->apply($payment, $gateway->status($payment)) : $payment;
        } catch (Throwable $e) {
            // The provider may be briefly unreachable; the webhook or the next confirm settles it.
            Log::warning("Payment {$payment->uuid}: status check failed", ['error' => $e->getMessage()]);

            return $payment;
        }
    }

    /** @throws InvalidWebhookException */
    public function handleWebhook(string $gateway, Request $request): void
    {
        $provider = $this->gateways->all()[$gateway] ?? null;
        $uuid = $provider?->webhookPaymentUuid($request);
        $payment = $uuid ? Payment::where('uuid', $uuid)->where('gateway', $gateway)->first() : null;

        if ($payment) {
            $this->confirm($payment);
        }
    }

    /**
     * Refunds all or part of a paid payment through its gateway, or as wallet credit for wallet and cash; a top-up is taken back from the wallet first.
     * Throws ApiException when it is not paid (409), the amount is over what is left or the provider declines (422); logs and notifies the payer.
     */
    public function refund(Payment $payment, float $amount, Admin $admin, ?string $reason = null): Payment
    {
        $payment = DB::transaction(function () use ($payment, $amount, $admin, $reason) {
            // Checked on the locked row, so a double-submitted refund can't pay out twice.
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! in_array($payment->status, self::REFUNDABLE_STATUSES, true)) {
                throw new ApiException(__('Only paid payments can be refunded.'), 409, 'not_refundable');
            }
            if ($amount <= 0 || $amount > $payment->refundableAmount()) {
                throw new ApiException(__('You can refund up to :amount.', ['amount' => money($payment->refundableAmount())]), 422, 'invalid_refund_amount');
            }

            $gateway = $payment->gateway ? ($this->gateways->all()[$payment->gateway] ?? null) : null;

            if ($payment->purpose === PaymentPurpose::WalletTopup) {
                // The money is still in the wallet: take it back before returning it to the card.
                $this->wallet->debit($payment->user, $amount, TransactionSource::Refund, $payment, __('Top-up refunded'));
            }

            if ($gateway && $payment->method !== PaymentMethod::Wallet) {
                $result = $gateway->refund($payment, $amount);
                if (! $result->isPaid()) {
                    throw new ApiException($result->failureReason ?? __('The refund was declined.'), 422, 'refund_declined');
                }
            } else {
                // Wallet and cash payments are refunded as wallet credit.
                $this->wallet->credit($payment->user, $amount, TransactionSource::Refund, $payment, __('Refund'));
            }

            $refunded = round((float) $payment->refunded_amount + $amount, 2);
            $payment->update([
                'refunded_amount' => $refunded,
                'status' => $refunded >= (float) $payment->amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
                'refunded_at' => now(),
            ]);

            // The ride shows it too (tips are refunded on their own and leave the fare's status alone).
            if ($payment->purpose === PaymentPurpose::Ride) {
                $payment->ride?->update(['payment_status' => $payment->status]);
            }

            ActivityLog::record('refunded', 'Refunded '.money($amount)." of payment {$payment->uuid}", $payment, ['amount' => $amount, 'reason' => $reason], $admin);

            return $payment;
        });

        $payment->user?->notify(new PaymentRefunded($payment, $amount));

        return $payment;
    }

    /**
     * Before completion any available method can be chosen; after a card / online ride ends unpaid,
     * the rider can still settle it from the wallet.
     */
    public function changeRideMethod(Ride $ride, PaymentMethod $method): Ride
    {
        if (! $this->methods->isAvailable($method)) {
            throw new ApiException(__('This payment method is not available.'), 422, 'payment_method_unavailable');
        }

        if ($ride->status === RideStatus::Completed) {
            $this->assertAwaitingOnlinePayment($ride);
            if ($method !== PaymentMethod::Wallet) {
                throw new ApiException(__('This ride can now only be paid online or from your wallet.'), 409, 'payment_method_locked');
            }

            DB::transaction(function () use ($ride) {
                $ride = $ride->fresh();
                $ride->forceFill(['payment_method' => PaymentMethod::Wallet])->save(); // receipts and reports show how it was paid
                $this->settlement->payFromWallet($ride);
                RidePaid::dispatch($ride);
            });

            return $ride->fresh();
        }

        if ($ride->status->isFinal()) {
            throw new ApiException(__('This ride is closed.'), 409, 'payment_method_locked');
        }
        if ($method === PaymentMethod::Wallet && (float) $ride->rider->wallet_balance < (float) $ride->estimated_fare) {
            throw new ApiException(__('Your wallet balance is too low for this ride.'), 422, 'insufficient_balance', data: ['balance' => (float) $ride->rider->wallet_balance, 'required' => (float) $ride->estimated_fare]);
        }

        $ride->update(['payment_method' => $method]);

        return $ride;
    }

    /**
     * Creates a pending payment and the gateway's hosted page, and stores the page's reference and URL on the payment.
     * Throws ApiException (422) for an unavailable gateway; if the page cannot be opened the payment is marked failed and the error rethrown.
     */
    private function startCheckout(User $payer, PaymentPurpose $purpose, PaymentMethod $method, float $amount, string $gatewayName, ?Ride $ride = null): Payment
    {
        $gateway = $this->gateways->get($gatewayName);
        $payment = $this->createPayment($payer, $purpose, $method, $amount, $gateway->name(), $ride);

        try {
            $session = $gateway->checkout($payment, route('payments.return', $payment->uuid), $payer);
        } catch (Throwable $e) {
            $payment->update(['status' => PaymentStatus::Failed, 'failure_reason' => __('The payment page could not be opened.')]);

            throw $e;
        }

        $payment->update([
            'gateway_transaction_id' => $session->reference,
            'gateway_response' => ['checkout_reference' => $session->reference, 'checkout_url' => $session->url],
        ]);

        return $payment;
    }

    /** A new pending payment in the store currency, with the amount rounded to two decimal places. */
    private function createPayment(User $payer, PaymentPurpose $purpose, PaymentMethod $method, float $amount, ?string $gateway, ?Ride $ride): Payment
    {
        return Payment::create([
            'user_id' => $payer->id,
            'ride_id' => $ride?->id,
            'purpose' => $purpose,
            'method' => $method,
            'gateway' => $gateway,
            'amount' => round($amount, 2),
            'currency' => setting('currency.code'),
            'status' => PaymentStatus::Pending,
        ]);
    }

    /** Settles a paid result, records a failed one with its reason, and leaves the payment open on a pending one. */
    private function apply(Payment $payment, GatewayResult $result): Payment
    {
        return match ($result->status) {
            PaymentStatus::Paid => $this->markPaid($payment, $result),
            PaymentStatus::Failed => $this->markFailed($payment, $result),
            default => $payment,
        };
    }

    /** Idempotent: a webhook and the rider's return can race; only the first one moves money. */
    private function markPaid(Payment $payment, GatewayResult $result): Payment
    {
        [$payment, $settled] = DB::transaction(function () use ($payment, $result) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            // A replayed webhook after a refund must not mark it paid (and credit it) again.
            if ($payment->status->isSettled()) {
                return [$payment, false];
            }

            $payment->forceFill([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'failure_reason' => null,
                'gateway_transaction_id' => $result->transactionId ?? $payment->gateway_transaction_id,
                'gateway_response' => array_merge($payment->gateway_response ?? [], ['result' => $result->raw ?: null]),
            ])->save();

            match ($payment->purpose) {
                PaymentPurpose::WalletTopup => $this->wallet->credit($payment->user, (float) $payment->amount, TransactionSource::TopUp, $payment, __('Wallet top-up'), once: true),
                PaymentPurpose::Ride => $this->settleRidePayment($payment),
                PaymentPurpose::Tip => $this->settleTip($payment),
            };

            return [$payment, true];
        });

        if ($settled) {
            $payment->user->notify(new PaymentReceived($payment));
            if ($payment->purpose === PaymentPurpose::Tip && $payment->ride?->driver) {
                $payment->ride->driver->user->notify(new TipReceived($payment));
            }
        }

        return $payment;
    }

    /** Marks the payment failed with the provider's reason; no money moves. */
    private function markFailed(Payment $payment, GatewayResult $result): Payment
    {
        $payment->update(['status' => PaymentStatus::Failed, 'failure_reason' => $result->failureReason]);

        return $payment;
    }

    /** Marks the ride paid, credits the driver's earning and fires RidePaid; paying an already settled ride again goes to the payer's wallet. */
    private function settleRidePayment(Payment $payment): void
    {
        $ride = Ride::whereKey($payment->ride_id)->lockForUpdate()->firstOrFail();

        if ($ride->payment_status->isSettled()) {
            // Paid twice (e.g. two checkout pages): keep the money for the rider as wallet credit.
            $this->wallet->credit($payment->user, (float) $payment->amount, TransactionSource::Refund, $payment, __('Duplicate payment for ride :number', ['number' => $ride->booking_number]), once: true);

            return;
        }

        $ride->forceFill(['payment_status' => PaymentStatus::Paid])->save();
        $this->settlement->creditDriverEarning($ride);
        RidePaid::dispatch($ride);
    }

    /** Adds the tip to the ride's tip total and credits it to the driver's wallet, once per payment. */
    private function settleTip(Payment $payment): void
    {
        $ride = Ride::whereKey($payment->ride_id)->lockForUpdate()->firstOrFail();
        $ride->forceFill(['tip_amount' => round((float) $ride->tip_amount + (float) $payment->amount, 2)])->save();

        if ($ride->driver) {
            $this->wallet->credit($ride->driver->user, (float) $payment->amount, TransactionSource::Tip, $payment, __('Tip for ride :number', ['number' => $ride->booking_number]), once: true);
        }
    }

    /** Throws ApiException (409) unless the ride is completed, paid by card or online, and not yet settled. */
    private function assertAwaitingOnlinePayment(Ride $ride): void
    {
        $online = in_array($ride->payment_method, [PaymentMethod::Card, PaymentMethod::Online], true);

        if ($ride->status !== RideStatus::Completed || ! $online || $ride->payment_status->isSettled()) {
            throw new ApiException(__('This ride has nothing to pay online.'), 409, 'nothing_to_pay');
        }
    }
}

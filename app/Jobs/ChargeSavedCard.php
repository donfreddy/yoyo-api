<?php

namespace App\Jobs;

use App\Models\Ride;
use App\Services\Payment\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Charges a card ride to the rider's saved card right after the trip, outside the driver's request. */
class ChargeSavedCard implements ShouldQueue
{
    use Queueable;

    /** The completed card ride to charge. */
    public function __construct(public readonly Ride $ride) {}

    /** Charges the default saved Stripe card for the reloaded ride; skips paid rides and riders without a card, a decline leaves it unpaid. */
    public function handle(PaymentService $payments): void
    {
        $payments->chargeSavedCard($this->ride->fresh());
    }
}
